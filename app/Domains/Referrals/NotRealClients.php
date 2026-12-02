<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Not a real client". Accepting a referral counts toward the receiver's closing rate, so receivers only accept leads
 * they can work. When an accepted client turns out not to be real (wrong number, never asked for help, a duplicate,
 * spam), the receiver marks it so, with what they tried: it then doesn't count against the receiver's scores and it
 * counts against the sender's track record. The sender can ask the group owner to review; the owner reinstates it (it
 * counts against the receiver after all) or upholds it. A sender with 3 in 90 days in a group is flagged for the group
 * owner to review (dismiss, or remove the team); a third flag in 12 months also goes to the super admins.
 */
final class NotRealClients
{
    public const REASONS = ['wrong_contact' => 'Wrong or dead phone and email', 'never_asked' => 'Never asked for help', 'duplicate' => 'Already a client or a duplicate', 'spam' => 'Fake or spam'];

    public const WITHIN_DAYS = 30;

    /** This many not-real clients sent in a group within the window flags the team for the owner to review. */
    public const LIMIT = 3;

    public const WINDOW_DAYS = 90;

    public function __construct(private readonly Notifier $notifier) {}

    public static function canMark(Referral $ref, User $user): bool
    {
        $team = Team::of($user);

        return $team !== null && $team->id === $ref->receiver_team_id && $ref->status === 'accepted' && $ref->invalid_at === null && $ref->closed_at === null
            && $ref->accepted_at !== null && $ref->accepted_at->gte(now()->subDays(self::WITHIN_DAYS)) && Visibility::canView($ref, $user);
    }

    public function mark(Referral $ref, User $user, string $reason, string $note): void
    {
        abort_unless(self::canMark($ref, $user), 403, 'You can only mark a client you accepted in the last 30 days, before it’s closed.');
        $ref->forceFill(['invalid_at' => now(), 'invalid_reason' => $reason, 'invalid_note' => $note, 'invalid_by' => $user->id, 'stage' => 'lost', 'closed_at' => now()])->save();
        $this->event($ref, 'marked_not_real', (int) $ref->receiver_team_id, $user, ['reason' => $reason]);
        $ref->loadMissing(['sender.leader', 'receiver', 'group.industry']);
        $person = User::query()->find((int) $ref->sender_user_id);
        $receiverName = $ref->receiver !== null ? $ref->receiver->name : 'The receiving team';
        foreach (collect([$person, $ref->sender->leader])->filter()->unique('id') as $person) {
            $this->notifier->send($person, 'referral.message', ['headline' => "{$receiverName} couldn’t confirm {$ref->shortClientName()} as a client",
                'body' => 'Reason: '.self::REASONS[$reason].'. Their note: '.$note.' It counts against your team’s track record. If the client is real, you can ask the group owner to review it.'],
                url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
        }
        $this->checkQuality($ref);
    }

    /**
     * The "not a real client" marks that count against a team in one group: in the last 90 days, not waiting on the
     * owner's review, and after the owner last dismissed a flag (dismissing starts the count again). Oldest first.
     *
     * @return list<CarbonImmutable>
     */
    public static function invalidDates(int $teamId, int $groupId): array
    {
        $since = now()->subDays(self::WINDOW_DAYS);
        $dismissed = DB::table('quality_reviews')->where(['team_id' => $teamId, 'group_id' => $groupId, 'resolution' => 'dismissed'])->max('resolved_at');
        if ($dismissed !== null && CarbonImmutable::parse((string) $dismissed)->gt($since)) {
            $since = CarbonImmutable::parse((string) $dismissed);
        }

        return array_values(DB::table('referrals')->where(['sender_team_id' => $teamId, 'group_id' => $groupId])->whereNotNull('invalid_at')->whereNull('invalid_disputed_at')
            ->where('invalid_at', '>', $since)->orderBy('invalid_at')->pluck('invalid_at')->map(fn ($d) => CarbonImmutable::parse((string) $d))->all());
    }

    public static function invalidSent(int $teamId, int $groupId): int
    {
        return count(self::invalidDates($teamId, $groupId));
    }

    /** Flags this team had in the group over the last 12 months (for escalating repeat cases). */
    public static function flagsThisYear(int $teamId, int $groupId): int
    {
        return DB::table('quality_reviews')->where(['team_id' => $teamId, 'group_id' => $groupId])->where('flagged_at', '>=', now()->subYear())->count();
    }

    /**
     * For the team's Performance page: per network it holds a seat in, its referrals marked not a real client lately.
     *
     * @return list<array{group: string, notReal: int, flagged: bool}>
     */
    public static function summary(Team $team): array
    {
        return array_values(Group::query()->whereIn('id', DB::table('seats')->where('primary_team_id', $team->id)->distinct()->pluck('group_id'))->where('is_sandbox', false)
            ->orderBy('name')->get()->map(fn (Group $g) => ['group' => $g->name, 'notReal' => self::invalidSent($team->id, $g->id),
                'flagged' => DB::table('quality_reviews')->where(['team_id' => $team->id, 'group_id' => $g->id])->whereNull('resolution')->exists()])->all());
    }

    /**
     * Teams flagged in a group and waiting for the owner to look.
     *
     * @return list<array{team: string, teamId: int, count: int, flagged: string, flags: int}>
     */
    public static function flaggedIn(Group $group): array
    {
        return array_values(DB::table('quality_reviews as q')->join('teams as t', 't.id', '=', 'q.team_id')->where('q.group_id', $group->id)->whereNull('q.resolution')
            ->orderBy('q.flagged_at')->get(['q.team_id', 't.name', 'q.flagged_at'])->unique('team_id')
            ->map(fn ($r) => ['team' => (string) $r->name, 'teamId' => (int) $r->team_id, 'count' => self::invalidSent((int) $r->team_id, $group->id),
                'flagged' => CarbonImmutable::parse((string) $r->flagged_at)->toFormattedDateString(), 'flags' => self::flagsThisYear((int) $r->team_id, $group->id)])->all());
    }

    /**
     * After a referral's not-real count changes: a friendly heads-up at 2, and at 3 the group owners are asked to
     * review the team (a third flag in a year also goes to the super admins). Nothing here changes what the team
     * pays, its seat or the referrals it receives.
     */
    public function checkQuality(Referral $ref): void
    {
        $ref->loadMissing(['sender.leader', 'group.owners', 'group.industry']);
        $teamId = (int) $ref->sender_team_id;
        $group = $ref->group;
        $count = self::invalidSent($teamId, $group->id);
        $leader = $ref->sender->leader;
        if ($count === self::LIMIT - 1) {
            $this->notifier->send($leader, 'network.score', ['headline' => 'A quick check before you send your next referral',
                'body' => "Two clients you sent in {$group->name} recently couldn’t be reached or weren’t looking for help. Please check the client’s details and that they asked for help before you send. One more in the next ".self::WINDOW_DAYS.' days and the group owner will review your team.'],
                url('/app/performance'));

            return;
        }
        if ($count !== self::LIMIT || DB::table('quality_reviews')->where(['team_id' => $teamId, 'group_id' => $group->id])->whereNull('resolution')->exists()) {
            return; // not there yet, or already waiting for the owner
        }
        DB::table('quality_reviews')->insert(['team_id' => $teamId, 'group_id' => $group->id, 'flagged_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->notifier->send($leader, 'network.score', ['headline' => "The {$group->name} owner will review your referrals",
            'body' => self::LIMIT.' referrals your team sent in the last '.self::WINDOW_DAYS.' days were marked not a real client. Please only send clients who asked for help, with their correct details. If a call was wrong, you can ask the group owner to review it from the referral.'],
            url('/app/performance'));
        $flags = self::flagsThisYear($teamId, $group->id);
        $name = $ref->sender->name;
        $people = $group->owners;
        if ($flags >= 3) {
            $people = $people->merge(User::role('super_admin')->get())->unique('id');
        }
        foreach ($people as $person) {
            $this->notifier->send($person, 'network.score', ['headline' => "Please review {$name} in {$group->name}",
                'body' => self::LIMIT.' of their referrals in '.self::WINDOW_DAYS.' days were marked not a real client'.($flags > 1 ? " (flag {$flags} in 12 months)" : '').'. On the group’s Referrals page you can dismiss this or remove the team from the group.'],
                url("/app/group/{$group->slug}/referrals"));
        }
    }

    /** The owner looked and is happy: the flag closes and the team's count starts again. */
    public function dismiss(Group $group, Team $team, User $by, string $reason): void
    {
        $n = DB::table('quality_reviews')->where(['team_id' => $team->id, 'group_id' => $group->id])->whereNull('resolution')
            ->update(['resolution' => 'dismissed', 'resolved_at' => now(), 'resolved_by' => $by->id, 'reason' => $reason, 'updated_at' => now()]);
        abort_if($n === 0, 422, 'This team isn’t waiting for a review.');
        activity('groups')->causedBy($by)->performedOn($group)->event('quality-flag-dismissed')->withProperties(['team' => $team->id, 'reason' => $reason])->log("Dismissed {$team->name}’s referral quality flag");
    }

    /** The owner removes the team from the group: each seat it holds there is released and offered to the next team. */
    public function remove(Group $group, Team $team, User $by, string $reason): int
    {
        $seats = \App\Domains\Network\Seats\Models\Seat::query()->where(['group_id' => $group->id, 'primary_team_id' => $team->id])->get();
        foreach ($seats as $seat) {
            app(\App\Domains\Network\Seats\Seats::class)->release($seat, 'removed by the group owner: '.$reason, $by);
        }
        DB::table('quality_reviews')->where(['team_id' => $team->id, 'group_id' => $group->id])->whereNull('resolution')
            ->update(['resolution' => 'removed', 'resolved_at' => now(), 'resolved_by' => $by->id, 'reason' => $reason, 'updated_at' => now()]);
        activity('groups')->causedBy($by)->performedOn($group)->event('team-removed')->withProperties(['team' => $team->id, 'reason' => $reason, 'seats' => $seats->count()])->log("Removed {$team->name} from {$group->name}");

        return $seats->count();
    }

    /** The sender asks the group owner to review. Until decided, it doesn't count against them. */
    public function dispute(Referral $ref, User $user, string $why): void
    {
        $team = Team::of($user);
        abort_unless($team !== null && $team->id === $ref->sender_team_id && $ref->invalid_at !== null && $ref->invalid_disputed_at === null && Visibility::canView($ref, $user), 403);
        // One review per call: once the owner upholds it, it stands.
        abort_if(self::decided($ref), 422, 'The group owner already reviewed this call.');
        $ref->forceFill(['invalid_disputed_at' => now()])->save();
        $this->event($ref, 'not_real_disputed', $team->id, $user, ['why' => $why]);
        $ref->loadMissing(['group.owners', 'sender', 'group.industry']);
        foreach ($ref->group->owners as $owner) {
            $this->notifier->send($owner, 'network.score', ['headline' => "{$ref->sender->name} asks you to review a “not a real client” call",
                'body' => "On referral {$ref->ulid}: {$why}"], url("/app/group/{$ref->group->slug}/referrals"));
        }
    }

    /** The group owner (or staff) decides: reinstate (it was a real client) or uphold. */
    public function decide(Referral $ref, Group $group, User $by, bool $reinstate): void
    {
        abort_unless($ref->group_id === $group->id && $ref->invalid_at !== null && $ref->invalid_disputed_at !== null, 422, 'There’s nothing to review on this referral.');
        if ($reinstate) {
            $ref->forceFill(['invalid_at' => null, 'invalid_reason' => null, 'invalid_note' => null, 'invalid_by' => null, 'invalid_disputed_at' => null])->save();
        } else {
            $ref->forceFill(['invalid_disputed_at' => null])->save(); // upheld: counts against the sender again
        }
        $this->event($ref, $reinstate ? 'not_real_reinstated' : 'not_real_upheld', null, $by, []);
        if (! $reinstate) {
            $this->checkQuality($ref);
        }
    }

    /** Whether the group owner already upheld a "not a real client" call on this referral. */
    public static function decided(Referral $ref): bool
    {
        return DB::table('referral_events')->where('referral_id', $ref->id)->where('event', 'not_real_upheld')->exists();
    }

    /**
     * Disputed calls waiting for a decision in a group.
     *
     * @return list<array{id: string, date: string, sender: string, receiver: string, reason: string, note: string}>
     */
    public static function pending(Group $group): array
    {
        return array_values(DB::table('referrals as r')->join('teams as s', 's.id', '=', 'r.sender_team_id')->leftJoin('teams as t', 't.id', '=', 'r.receiver_team_id')
            ->where('r.group_id', $group->id)->whereNotNull('r.invalid_at')->whereNotNull('r.invalid_disputed_at')->orderBy('r.invalid_disputed_at')
            ->get(['r.ulid', 'r.invalid_at', 'r.invalid_reason', 'r.invalid_note', 's.name as sender', 't.name as receiver'])
            ->map(fn ($r) => ['id' => (string) $r->ulid, 'date' => substr((string) $r->invalid_at, 0, 10), 'sender' => (string) $r->sender, 'receiver' => (string) $r->receiver,
                'reason' => self::REASONS[$r->invalid_reason] ?? (string) $r->invalid_reason, 'note' => (string) $r->invalid_note])->all());
    }

    /** @param array<string, mixed> $data */
    private function event(Referral $ref, string $event, ?int $teamId, ?User $user, array $data): void
    {
        DB::table('referral_events')->insert(['referral_id' => $ref->id, 'team_id' => $teamId, 'actor_id' => $user?->id, 'event' => $event, 'meta' => json_encode($data), 'created_at' => now()]);
    }
}
