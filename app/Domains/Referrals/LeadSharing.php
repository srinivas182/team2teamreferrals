<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How a team shares the referrals it is offered. One mode at a time, set by the leader:
 * - everyone: every member is told; the first to accept gets it. If nobody has in the members' time, the leader hears.
 * - turns: one member at a time, in order (round robin). Each has the members' time to accept, then it moves on.
 *   After everyone has had a turn it is open to the whole team and the leader hears.
 * - leader: only the leader (and assistants) are told; they accept or assign.
 *
 * Routing rules come first, in any mode: a referral for one of the team's cities, or of one type (an answer on the
 * referral form, e.g. buying or selling), goes to the chosen member first for the members' time. If they don't accept,
 * the fallback member gets it next (when set), then it is shared the team's usual way. Leaders and assistants can
 * always accept or assign.
 */
final class LeadSharing
{
    public const MODES = ['everyone', 'turns', 'leader'];

    public static function mode(Team $team): string
    {
        $m = (string) DB::table('teams')->where('id', $team->id)->value('lead_sharing');

        return in_array($m, self::MODES, true) ? $m : 'everyone';
    }

    /** Minutes members have before the leader is told, unless the team picks another time. */
    public const DEFAULT_MINUTES = 60;

    /** Minutes members have to accept: the team's setting, or 60; never more than the network's response time (at least 15). */
    public static function memberMinutes(Team $team, Group $group): int
    {
        $set = DB::table('teams')->where('id', $team->id)->value('member_accept_minutes');
        $network = (int) $group->rule('accept_hours') * 60;

        return min($network, max(15, $set !== null ? (int) $set : self::DEFAULT_MINUTES));
    }

    /**
     * Leader and members in a stable order (assistants run the office and aren't in the rotation).
     *
     * @return Collection<int, User>
     */
    public static function rotation(Team $team): Collection
    {
        $ids = DB::table('team_members')->where('team_id', $team->id)->where('role', '!=', 'assistant')->orderBy('id')->pluck('user_id')->map(fn ($id) => (int) $id);
        if (! $ids->contains($team->leader_id)) {
            $ids->prepend((int) $team->leader_id);
        }
        $users = User::query()->whereIn('id', $ids)->get()->keyBy('id');

        return $ids->map(fn (int $id) => $users->get($id))->filter()->values();
    }

    /**
     * The next person after $after in the rotation, skipping anyone in $skip.
     *
     * @param  list<int>  $skip
     */
    public static function next(Team $team, ?int $after, array $skip = []): ?User
    {
        $people = self::rotation($team);
        if ($people->isEmpty()) {
            return null;
        }
        $start = $after === null ? -1 : (int) $people->search(fn (User $u) => $u->id === $after);
        for ($i = 1; $i <= $people->count(); $i++) {
            $u = $people->get(($start + $i) % $people->count());
            if ($u !== null && ! in_array($u->id, $skip, true)) {
                return $u;
            }
        }

        return null;
    }

    /** Who may accept this waiting referral: leaders and assistants always; members as the team's mode allows. */
    public static function mayAccept(Referral $ref, Team $team, User $user): bool
    {
        if (Visibility::seesAll($team, $user)) {
            return true;
        }

        // Offered to one person (a routing rule, the fallback, or their turn): only them.
        if ($ref->offered_user_id !== null) {
            return $ref->offered_user_id === $user->id;
        }

        return self::mode($team) !== 'leader';
    }

    /** The member a routing rule sends this referral to first, if a rule matches and they're still in the team. */
    public static function routeFor(Referral $ref, Team $team): ?User
    {
        $members = DB::table('team_members')->where('team_id', $team->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        foreach (DB::table('team_routes')->where('team_id', $team->id)->orderBy('position')->orderBy('id')->get() as $rule) {
            $seats = array_values(array_map('intval', (array) json_decode((string) $rule->seat_ids, true)));
            $types = array_values(array_map('strval', (array) json_decode((string) $rule->types, true)));
            if (($seats === [] && $types === []) || ! in_array((int) $rule->user_id, $members, true)) {
                continue;
            }
            if ($seats !== [] && ! in_array((int) $ref->seat_id, $seats, true)) {
                continue;
            }
            if ($types !== [] && ! self::typeMatches((array) $ref->answers, $types)) {
                continue;
            }

            return User::query()->find((int) $rule->user_id);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $answers
     * @param  list<string>  $types  "field=option"
     */
    private static function typeMatches(array $answers, array $types): bool
    {
        foreach ($types as $t) {
            [$key, $value] = array_pad(explode('=', $t, 2), 2, '');
            $given = $answers[$key] ?? null;
            if ((is_array($given) && in_array($value, array_map('strval', $given), true)) || (is_scalar($given) && (string) $given === $value)) {
                return true;
            }
        }

        return false;
    }

    /** Who gets a referral nobody accepted on their offer, before it's shared the usual way. */
    public static function fallback(Team $team): ?User
    {
        $id = DB::table('teams')->where('id', $team->id)->value('fallback_user_id');
        if ($id === null || ! DB::table('team_members')->where(['team_id' => $team->id, 'user_id' => $id])->exists()) {
            return null;
        }

        return User::query()->find((int) $id);
    }

    /**
     * The choices for routing rules: the team's cities, and the one-choice questions on its networks' referral forms.
     *
     * @return array{areas: list<array{id: int, name: string}>, types: list<array{key: string, label: string, options: list<string>}>}
     */
    public static function options(Team $team): array
    {
        $seats = \App\Domains\Network\Seats\Models\Seat::query()->with('group.industry')->where('primary_team_id', $team->id)->get();
        $types = [];
        foreach ($seats->pluck('group')->unique('id') as $group) {
            foreach (app(\App\Domains\Network\Industries\Templates\IndustryTemplates::class)->resolve('form', $group->industry, $group->id)['body'] as $f) {
                if (in_array($f['type'] ?? '', ['choice', 'multi_choice'], true) && ! empty($f['options'])) {
                    $types[$f['key']] ??= ['key' => (string) $f['key'], 'label' => (string) $f['label'], 'options' => []];
                    $types[$f['key']]['options'] = array_values(array_unique([...$types[$f['key']]['options'], ...array_map('strval', (array) $f['options'])]));
                }
            }
        }

        return ['areas' => array_values($seats->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->territory_name.($seats->pluck('group_id')->unique()->count() > 1 ? ' ('.$s->group->name.')' : '')])->all()),
            'types' => array_values($types)];
    }

    /**
     * The team's rules and fallback, for the Team page.
     *
     * @return array{rules: list<array{member: string, seats: list<int>, types: list<string>}>, fallback: ?string}
     */
    public static function routing(Team $team): array
    {
        $rows = DB::table('team_routes')->where('team_id', $team->id)->orderBy('position')->orderBy('id')->get();
        $ulids = User::query()->whereIn('id', $rows->pluck('user_id'))->pluck('ulid', 'id');

        return [
            'rules' => array_values($rows
                ->map(fn ($r) => ['member' => (string) $ulids->get($r->user_id), 'seats' => array_values(array_map('intval', (array) json_decode((string) $r->seat_ids, true))),
                    'types' => array_values(array_map('strval', (array) json_decode((string) $r->types, true)))])->all()),
            'fallback' => ($fb = self::fallback($team)) !== null ? (string) $fb->ulid : null,
        ];
    }

    /**
     * The leader and assistants: told about every new referral when the leader assigns.
     *
     * @return Collection<int, User>
     */
    public static function leadersAndAssistants(Team $team): Collection
    {
        $ids = DB::table('team_members')->where('team_id', $team->id)->whereIn('role', ['leader', 'assistant'])->pluck('user_id')->push($team->leader_id)->unique();

        return User::query()->whereIn('id', $ids)->get();
    }
}
