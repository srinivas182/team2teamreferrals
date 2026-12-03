<?php

declare(strict_types=1);

namespace App\Domains\Referrals\Dashboard;

use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Performance\ServiceScore;
use Illuminate\Support\Facades\DB;

/**
 * Team performance in one network, for a date range: per team, referrals sent and received and how many of each
 * closed. Used by the group's Team performance page, its PDF and CSV, and a team's own place in the network.
 *
 * Counting rules (one place, so the page, the PDF and the CSV always agree):
 *  - a referral counts in the range by the day it was sent;
 *  - referrals marked "not a real client" and referrals the sender withdrew are not counted;
 *  - "sent" never includes leads from the public website (they have no sending team); "received" does;
 *  - closed = the close was confirmed (or auto-confirmed); finished = closed, lost, declined or expired;
 *  - closure rate = closed ÷ finished, so referrals still being worked don't lower it. Open ones are shown apart.
 *
 * Ranking: in open networks by referrals sent, then closed. In restricted (Tier B) networks a referral count is never
 * used to rank or reward (RESPA section 8), so the rank and the "top teams" use service quality only.
 */
final class TeamReport
{
    public const FILTERS = [
        'all' => 'All teams',
        'no_sent' => 'Sent no referrals',
        'no_received' => 'Received no referrals',
        'top_sent' => 'Most referrals sent',
        'top_received' => 'Most referrals received',
        'top_rate' => 'Highest closure rate',
    ];

    /**
     * @return list<array{id: int, team: string, slug: string, cities: int, states: list<string>, places: list<string>, active: bool,
     *     sent: int, sentClosed: int, sentOpen: int, sentRate: ?int, received: int, receivedClosed: int, receivedOpen: int, receivedRate: ?int, score: ?int}>
     */
    public static function rows(Group $g, Period $p): array
    {
        $seats = DB::table('seats')->where('group_id', $g->id)->whereNotNull('primary_team_id')
            ->get(['primary_team_id', 'territory_name', 'state_code', 'referral_paused_at', 'status']);
        $sent = self::counts($g, $p, 'sender_team_id');
        $received = self::counts($g, $p, 'receiver_team_id');
        $ids = array_values(array_unique(array_merge($seats->pluck('primary_team_id')->map(fn ($v) => (int) $v)->all(), array_keys($sent), array_keys($received))));
        if ($ids === []) {
            return [];
        }
        $restricted = $g->industry->tier !== Tier::Open;
        $out = [];
        foreach (Team::query()->whereIn('id', $ids)->get() as $t) {
            $mine = $seats->where('primary_team_id', $t->id);
            $s = $sent[$t->id] ?? ['n' => 0, 'won' => 0, 'done' => 0];
            $r = $received[$t->id] ?? ['n' => 0, 'won' => 0, 'done' => 0];
            $out[] = [
                'id' => (int) $t->id, 'team' => (string) $t->name, 'slug' => (string) $t->slug,
                'cities' => $mine->count(),
                'states' => array_values(array_unique(array_filter($mine->pluck('state_code')->map(fn ($v) => (string) $v)->all()))),
                'places' => array_values($mine->pluck('territory_name')->map(fn ($v) => (string) $v)->all()),
                // Inactive here: every city it holds in this network is paused (monthly minimum) or switched off (unpaid fee).
                'active' => $mine->isNotEmpty() && $mine->contains(fn ($x) => $x->referral_paused_at === null && $x->status !== 'inactive'),
                'sent' => $s['n'], 'sentClosed' => $s['won'], 'sentOpen' => $s['n'] - $s['done'], 'sentRate' => self::rate($s),
                'received' => $r['n'], 'receivedClosed' => $r['won'], 'receivedOpen' => $r['n'] - $r['done'], 'receivedRate' => self::rate($r),
                'score' => $restricted ? ServiceScore::for($t)['score'] : null,
            ];
        }
        usort($out, fn ($a, $b) => self::rankKey($b, $restricted) <=> self::rankKey($a, $restricted) ?: strcmp($a['team'], $b['team']));

        return $out;
    }

    /**
     * Search, filter and sort the rows. Search matches the team name or any city it holds.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function filter(array $rows, string $filter, string $search = '', string $state = ''): array
    {
        $search = mb_strtolower(trim($search));
        $rows = array_values(array_filter($rows, function (array $r) use ($filter, $search, $state): bool {
            if ($search !== '' && ! str_contains(mb_strtolower((string) $r['team'].' '.implode(' ', (array) $r['places'])), $search)) {
                return false;
            }
            if ($state !== '' && ! in_array($state, (array) $r['states'], true)) {
                return false;
            }

            return match ($filter) {
                'no_sent' => $r['sent'] === 0,
                'no_received' => $r['received'] === 0,
                'top_rate' => $r['sentRate'] !== null || $r['receivedRate'] !== null,
                default => true,
            };
        }));
        $by = match ($filter) {
            'top_sent' => fn ($r) => [$r['sent'], $r['sentClosed']],
            'top_received' => fn ($r) => [$r['received'], $r['receivedClosed']],
            'top_rate' => fn ($r) => [max($r['sentRate'] ?? -1, $r['receivedRate'] ?? -1), $r['sentClosed'] + $r['receivedClosed']],
            default => null,
        };
        if ($by !== null) {
            usort($rows, fn ($a, $b) => $by($b) <=> $by($a) ?: strcmp((string) $a['team'], (string) $b['team']));
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{teams: int, active: int, sent: int, sentClosed: int, sentRate: ?int, received: int, receivedClosed: int, receivedRate: ?int, noSent: int, noReceived: int}
     */
    public static function summary(array $rows): array
    {
        $sum = fn (string $k) => (int) array_sum(array_column($rows, $k));
        $sent = ['won' => $sum('sentClosed'), 'done' => $sum('sent') - $sum('sentOpen')];
        $rec = ['won' => $sum('receivedClosed'), 'done' => $sum('received') - $sum('receivedOpen')];

        return ['teams' => count($rows), 'active' => count(array_filter($rows, fn ($r) => $r['active'])),
            'sent' => $sum('sent'), 'sentClosed' => $sent['won'], 'sentRate' => self::rate($sent),
            'received' => $sum('received'), 'receivedClosed' => $rec['won'], 'receivedRate' => self::rate($rec),
            'noSent' => count(array_filter($rows, fn ($r) => $r['sent'] === 0)), 'noReceived' => count(array_filter($rows, fn ($r) => $r['received'] === 0))];
    }

    /**
     * The top five by the network's ranking (activity, or service quality in restricted networks).
     *
     * @param  list<array<string, mixed>>  $rows  as returned by rows(), already in rank order
     * @return list<array<string, mixed>>
     */
    public static function top(array $rows, Group $g): array
    {
        if ($g->industry->tier !== Tier::Open) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['score'] !== null));
        } else {
            $rows = array_values(array_filter($rows, fn ($r) => $r['sent'] > 0 || $r['receivedClosed'] > 0));
        }

        return array_slice($rows, 0, 5);
    }

    /**
     * One team's place in the network: its row and rank among teams holding a city there.
     *
     * @return array{row: array<string, mixed>, rank: ?int, of: int}|null
     */
    public static function place(Group $g, Period $p, Team $team): ?array
    {
        $rows = self::rows($g, $p);
        $holders = array_values(array_filter($rows, fn ($r) => $r['cities'] > 0));
        foreach ($rows as $r) {
            if ($r['id'] === $team->id) {
                $i = array_search($team->id, array_column($holders, 'id'), true);
                $ranked = $g->industry->tier === Tier::Open ? $r['sent'] > 0 : $r['score'] !== null;

                return ['row' => $r, 'rank' => $i !== false && $ranked ? $i + 1 : null, 'of' => count($holders)];
            }
        }

        return null;
    }

    /** @param array{won: int, done: int} $c */
    private static function rate(array $c): ?int
    {
        return $c['done'] > 0 ? (int) round(100 * $c['won'] / $c['done']) : null;
    }

    /**
     * @param  array<string, mixed>  $r
     * @return list<int>
     */
    private static function rankKey(array $r, bool $restricted): array
    {
        return $restricted ? [(int) ($r['score'] ?? -1), (int) $r['cities']] : [(int) $r['sent'], (int) $r['sentClosed'], (int) $r['receivedClosed']];
    }

    /**
     * Per team: counted, closed and finished referrals on one side of the referral.
     *
     * @param  'sender_team_id'|'receiver_team_id'  $side
     * @return array<int, array{n: int, won: int, done: int}>
     */
    private static function counts(Group $g, Period $p, string $side): array
    {
        $tally = " count(*) as n, sum(case when close_status in ('confirmed','auto_confirmed') then 1 else 0 end) as won,"
            ." sum(case when close_status in ('confirmed','auto_confirmed') or (closed_at is not null and lost_reason is not null) or status in ('declined','expired') then 1 else 0 end) as done";
        $q = DB::table('referrals')->where('group_id', $g->id)->whereNotNull($side)
            ->whereBetween('created_at', [$p->from, $p->to])->whereNull('invalid_at')->where('status', '!=', 'withdrawn')->groupBy($side);
        if ($side === 'sender_team_id') {
            $q->where('source', '!=', 'consumer')->selectRaw('sender_team_id as team_id,'.$tally);
        } else {
            $q->selectRaw('receiver_team_id as team_id,'.$tally);
        }

        return $q->get()->mapWithKeys(fn ($x) => [(int) $x->team_id => ['n' => (int) $x->n, 'won' => (int) $x->won, 'done' => (int) $x->done]])->all();
    }
}
