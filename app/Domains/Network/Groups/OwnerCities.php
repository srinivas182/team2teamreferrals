<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups;

use App\Domains\Network\Groups\Models\Group;
use Illuminate\Support\Facades\DB;

/**
 * The owner's city board: every city the network takes, and where each one stands (claimed, applied, invited or
 * open), so the owner can see the gaps and invite a pro to each open city. City-based networks only.
 */
final class OwnerCities
{
    /**
     * @return array{limited: bool, counts: array{total: int, claimed: int, applied: int, invited: int, open: int}, rows: list<array{id: int, city: string, state: string, status: string, team: ?string, invitee: ?string, invitedOn: ?string}>}|null
     */
    public static function board(Group $group): ?array
    {
        if ($group->industry->territory_unit !== 'city') {
            return null;
        }
        $limited = GroupCities::limited($group);
        $seats = DB::table('seats as s')->leftJoin('teams as t', 't.id', '=', 's.primary_team_id')
            ->where('s.group_id', $group->id)->where('s.territory_type', 'city')->get(['s.id', 's.territory_id', 's.primary_team_id', 't.name as team'])->keyBy('territory_id');
        $seatIds = $seats->pluck('id')->all();
        $invites = DB::table('seat_invites')->whereIn('seat_id', $seatIds)->where('status', 'pending')->where('expires_at', '>', now())->orderByDesc('id')->get(['seat_id', 'email', 'first_name', 'last_name', 'created_at'])->unique('seat_id')->keyBy('seat_id');
        $applied = DB::table('seat_applications')->whereIn('seat_id', $seatIds)->where('status', 'pending')->pluck('seat_id')->flip();
        // A limited network lists its cities; an open one lists the cities that have any activity.
        $cityIds = $limited ? DB::table('group_cities')->where('group_id', $group->id)->pluck('city_id')->all() : $seats->keys()->all();
        $rows = [];
        foreach (DB::table('cities as c')->join('states as st', 'st.id', '=', 'c.state_id')->whereIn('c.id', $cityIds)->orderBy('st.code')->orderBy('c.name')->get(['c.id', 'c.name', 'st.code']) as $c) {
            $seat = $seats->get($c->id);
            $invite = $seat !== null ? $invites->get($seat->id) : null;
            $status = match (true) {
                $seat !== null && $seat->primary_team_id !== null => 'claimed',
                $seat !== null && $applied->has($seat->id) => 'applied',
                $invite !== null => 'invited',
                default => 'open',
            };
            $rows[] = ['id' => (int) $c->id, 'city' => (string) $c->name, 'state' => (string) $c->code, 'status' => $status,
                'team' => $status === 'claimed' ? (string) $seat->team : null,
                'invitee' => $invite !== null ? (trim($invite->first_name.' '.$invite->last_name) ?: (string) $invite->email) : null,
                'invitedOn' => $invite !== null ? substr((string) $invite->created_at, 0, 10) : null];
        }
        $count = fn (string $s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));

        return ['limited' => $limited, 'counts' => ['total' => count($rows), 'claimed' => $count('claimed'), 'applied' => $count('applied'), 'invited' => $count('invited'), 'open' => $count('open')], 'rows' => $rows];
    }
}
