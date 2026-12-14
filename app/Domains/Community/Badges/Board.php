<?php

declare(strict_types=1);

namespace App\Domains\Community\Badges;

use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Team;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Live leaderboards for today, this week, this month and this quarter, at three levels:
 *  - team: the team's own members, by the referrals each sent (seen only inside the team);
 *  - network: the teams in one network;
 *  - platform: teams across every network (teams can opt out on their Team page).
 *
 * A referral counts once the receiving team accepts it, so sending junk to climb the board doesn't work; ties go to
 * the most closed. Restricted (Tier B) industries never rank on referral counts, so their referrals are left out of
 * the platform board and their network board ranks service instead (Leaderboards). Each row shows how far it moved
 * against where it finished the previous period (last week, last month...).
 */
final class Board
{
    public const PERIODS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'quarter' => 'This quarter', 'all' => 'All time'];

    public const SCOPES = ['team' => 'My team', 'network' => 'My network', 'platform' => 'All networks'];

    /**
     * The period so far, and the whole previous period (for the arrows: where each stood last week), in the viewer's
     * time zone (UTC bounds).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    public static function range(string $period, string $tz, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        if ($period === 'all') {
            $from = CarbonImmutable::parse('2000-01-01 00:00:00', $tz)->utc();

            return [$from, $now->utc(), $from, $from]; // no earlier period to move against
        }
        $from = match ($period) {
            'today' => $now->startOfDay(),
            'week' => $now->startOfWeek(CarbonImmutable::MONDAY),
            'quarter' => $now->firstOfQuarter()->startOfDay(),
            default => $now->startOfMonth(),
        };
        $prevFrom = match ($period) {
            'today' => $from->subDay(),
            'week' => $from->subWeek(),
            'quarter' => $from->subMonthsNoOverflow(3),
            default => $from->subMonthNoOverflow(),
        };
        $prevEnd = match ($period) {
            'today' => $prevFrom->endOfDay(),
            'week' => $prevFrom->endOfWeek(CarbonImmutable::SUNDAY),
            'quarter' => $prevFrom->lastOfQuarter()->endOfDay(),
            default => $prevFrom->endOfMonth(),
        };

        return [$from->utc(), $now->utc(), $prevFrom->utc(), $prevEnd->utc()];
    }

    /**
     * Teams ranked by accepted referrals sent (in one network, or across all of them).
     *
     * @return list<array{rank: int, id: int, name: string, slug: string, where: string, sent: int, closed: int, move: ?int}>
     */
    public static function teams(?Group $group, string $period, string $tz, int $limit = 25, ?CarbonImmutable $now = null): array
    {
        [$from, $to, $pf, $pt] = self::range($period, $tz, $now);
        $now = self::counts('sender_team_id', $group, $from, $to);
        $before = self::ranks(self::counts('sender_team_id', $group, $pf, $pt));
        $teams = Team::query()->whereIn('id', $now->keys())->get(['id', 'name', 'slug'])->keyBy('id');
        $where = DB::table('seats')->whereIn('primary_team_id', $now->keys())->when($group !== null, fn ($q) => $q->where('group_id', $group?->id))
            ->orderBy('id')->get(['primary_team_id', 'territory_name'])->groupBy('primary_team_id');
        $out = [];
        foreach (self::ranks($now) as $id => $rank) {
            $t = $teams->get($id);
            $c = $now->get($id);
            if (count($out) >= $limit || $t === null || $c === null) {
                continue;
            }
            $cities = $where->get($id, collect())->pluck('territory_name');
            $out[] = ['rank' => $rank, 'id' => (int) $id, 'name' => (string) $t->name, 'slug' => (string) $t->slug,
                'where' => $cities->take(2)->implode(', ').($cities->count() > 2 ? ' +'.($cities->count() - 2) : ''),
                'sent' => $c['sent'], 'closed' => $c['closed'], 'move' => isset($before[$id]) ? $before[$id] - $rank : null];
        }

        return $out;
    }

    /**
     * A team's members ranked by the accepted referrals each sent (everyone listed, at zero too, so nobody is invisible).
     *
     * @return list<array{rank: int, id: int, name: string, role: string, sent: int, closed: int, move: ?int}>
     */
    public static function members(Team $team, string $period, string $tz, ?CarbonImmutable $now = null): array
    {
        [$from, $to, $pf, $pt] = self::range($period, $tz, $now);
        $members = DB::table('team_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.team_id', $team->id)
            ->get(['u.id', 'u.first_name', 'u.last_name', 'm.role'])->keyBy('id');
        $scope = fn ($q) => $q->where('sender_team_id', $team->id);
        $pad = fn (Collection $c) => $members->keys()->mapWithKeys(fn ($id) => [$id => $c->get($id, ['sent' => 0, 'closed' => 0])]);
        $now = $pad(self::counts('sender_user_id', null, $from, $to, $scope));
        $before = self::ranks($pad(self::counts('sender_user_id', null, $pf, $pt, $scope)));
        $out = [];
        foreach (self::ranks($now) as $id => $rank) {
            $m = $members->get($id);
            $c = $now->get($id);
            if ($m === null || $c === null) {
                continue;
            }
            $out[] = ['rank' => $rank, 'id' => (int) $id, 'name' => trim($m->first_name.' '.$m->last_name), 'role' => (string) (Team::ROLES[$m->role] ?? $m->role),
                'sent' => (int) $c['sent'], 'closed' => (int) $c['closed'], 'move' => isset($before[$id]) ? $before[$id] - $rank : null];
        }

        return $out;
    }

    /**
     * Rows of a sending board, typed for standing() (service-only rows carry no counts and are dropped).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{rank: int, id: int, sent: int}>
     */
    public static function asBoard(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if (isset($r['rank'], $r['id'], $r['sent']) && is_numeric($r['rank']) && is_numeric($r['id']) && is_numeric($r['sent'])) {
                $out[] = ['rank' => (int) $r['rank'], 'id' => (int) $r['id'], 'sent' => (int) $r['sent']];
            }
        }

        return $out;
    }

    /**
     * Where one team stands, even outside the top rows, and how many more referrals pass the one above.
     *
     * @param  list<array{rank: int, id: int, sent: int}>  $rows  the full board
     * @return array{rank: ?int, of: int, sent: int, toNext: ?int}
     */
    public static function standing(array $rows, int $id): array
    {
        foreach ($rows as $i => $r) {
            if ($r['id'] === $id) {
                $above = null;
                for ($j = $i - 1; $j >= 0; $j--) {
                    if ($rows[$j]['sent'] > $r['sent']) {
                        $above = $rows[$j]['sent'] - $r['sent'] + 1;
                        break;
                    }
                }

                return ['rank' => $r['rank'], 'of' => count($rows), 'sent' => $r['sent'], 'toNext' => $above];
            }
        }

        return ['rank' => null, 'of' => count($rows), 'sent' => 0, 'toNext' => null];
    }

    /**
     * The dashboard card, for this week: the member's place in their team (top 3 shown), and the team's place in its
     * network and across the platform.
     *
     * @return array<string, mixed>
     */
    public static function card(\App\Domains\Identity\Models\User $user, Team $team, string $tz): array
    {
        $members = self::members($team, 'week', $tz);
        $group = Group::query()->with('industry')->whereIn('id', DB::table('seats')->where('primary_team_id', $team->id)->select('group_id'))->orderBy('name')->get()
            ->first(fn (Group $g) => ! Leaderboards::serviceOnly($g));
        $network = $group !== null ? self::teams($group, 'week', $tz, 1000) : [];
        $platform = self::teams(null, 'week', $tz, 1000);

        return [
            'members' => count($members) > 1 ? ['top' => array_slice($members, 0, 3), 'me' => self::standing($members, $user->id)] : null,
            'network' => $group !== null ? ['name' => $group->name, 'slug' => $group->slug, 'top' => array_slice($network, 0, 3), 'me' => self::standing($network, $team->id)] : null,
            'platform' => self::standing($platform, $team->id),
        ];
    }

    /**
     * Accepted referrals sent, and how many of those closed, per sender (team or member).
     *
     * @return Collection<int, array{sent: int, closed: int}>
     */
    private static function counts(string $by, ?Group $group, CarbonImmutable $from, CarbonImmutable $to, ?Closure $scope = null): Collection
    {
        $q = DB::table('referrals as r')->whereNotNull('r.accepted_at')->whereBetween('r.created_at', [$from, $to])->whereNotNull("r.{$by}")
            ->when($group !== null, fn ($q) => $q->where('r.group_id', $group?->id))
            ->when($scope !== null, fn ($q) => $q->where(fn ($w) => $scope !== null ? $scope($w) : $w));
        if ($group === null && $scope === null) {
            // Across the platform: no restricted industries, and only teams that show on the platform board.
            $q->join('groups as g', 'g.id', '=', 'r.group_id')->join('industries as i', 'i.id', '=', 'g.industry_id')->where('i.tier', '!=', 'B')
                ->join('teams as t', 't.id', '=', 'r.sender_team_id')->where('t.on_platform_board', true);
        }

        $col = $by === 'sender_user_id' ? 'r.sender_user_id' : 'r.sender_team_id';

        return $q->groupBy($col)->select([DB::raw($col === 'r.sender_user_id' ? 'r.sender_user_id as k' : 'r.sender_team_id as k'), DB::raw('count(*) as sent'),
            DB::raw("sum(case when r.close_status in ('confirmed', 'auto_confirmed') then 1 else 0 end) as closed")])
            ->get()->mapWithKeys(fn ($r) => [(int) $r->k => ['sent' => (int) $r->sent, 'closed' => (int) $r->closed]]);
    }

    /**
     * Competition ranking (1, 2, 2, 4): most sent, then most closed; equal on both share a rank.
     *
     * @param  Collection<int, array{sent: int, closed: int}>  $counts
     * @return array<int, int> id => rank
     */
    private static function ranks(Collection $counts): array
    {
        $sorted = $counts->sortBy([['sent', 'desc'], ['closed', 'desc']]);
        $ranks = [];
        $i = 0;
        $last = null;
        $rank = 0;
        foreach ($sorted as $id => $c) {
            $i++;
            if ($last === null || $last !== [$c['sent'], $c['closed']]) {
                $rank = $i;
                $last = [$c['sent'], $c['closed']];
            }
            $ranks[(int) $id] = $rank;
        }

        return $ranks;
    }
}
