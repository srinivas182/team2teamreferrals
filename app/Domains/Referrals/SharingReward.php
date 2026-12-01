<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The monthly platform fee and when it's waived. Each group sets the fee (default $49 a month), the free days a new
 * team gets, and the rule for sending: at least {min} qualified referral(s) in the last {window} days means no fee.
 * Billing (monthly, in arrears) checks this day by day, so a team only pays for the days it wasn't covered. While a
 * group has fewer teams than its small-group number, nobody in it pays. Teams are reminded every {reminder} days and
 * once more 7 days before a fee would start.
 *
 * Qualified: the other team accepted it and logged first contact with the client (so the client is real), and nobody
 * marked it "not a real client". A referral still waiting on the other team counts too, so a team isn't charged while
 * the other side decides. A team whose sent referrals in a group keep turning out not real (3 in 90 days) gets no
 * waiver in that group until that clears or the group owner lifts the pause; receivers' scores are protected.
 *
 * The waiver is something of value tied to referrals, so only Tier A industries can have it (Tier::allowsSharingReward);
 * the free days and the small-group rule don't depend on referrals and apply in every tier.
 */
final class SharingReward
{
    public const INVALID_LIMIT = 3;

    public const INVALID_WINDOW_DAYS = 90;

    public const LAST_CHANCE_DAYS = 7;

    /** A referral that's been waiting on the other team longer than this no longer counts while it waits. */
    public const WAITING_DAYS = 14;

    public const DEFAULTS = ['free_join' => true, 'fee' => 49, 'free_days' => 60, 'window_days' => 60, 'min_referrals' => 1, 'reminder_days' => 20, 'small_group_teams' => 5];

    /**
     * A group's fee settings, with defaults for anything not set (and the old monthly trial read as days).
     *
     * @return array{free_join: bool, fee: int, free_days: int, window_days: int, min_referrals: int, reminder_days: int, small_group_teams: int}
     */
    public static function settings(Group $group): array
    {
        $p = $group->pricing;
        $free = isset($p['free_days']) ? (int) $p['free_days'] : (isset($p['trial_months']) ? (int) $p['trial_months'] * 30 : self::DEFAULTS['free_days']);

        return ['free_join' => (bool) ($p['free_join'] ?? false), 'fee' => (int) ($p['seat_price'] ?? self::DEFAULTS['fee']), 'free_days' => $free,
            'window_days' => max(1, (int) ($p['window_days'] ?? self::DEFAULTS['window_days'])), 'min_referrals' => max(1, (int) ($p['min_referrals'] ?? self::DEFAULTS['min_referrals'])),
            'reminder_days' => max(1, (int) ($p['reminder_days'] ?? self::DEFAULTS['reminder_days'])), 'small_group_teams' => max(0, (int) ($p['small_group_teams'] ?? self::DEFAULTS['small_group_teams']))];
    }

    /** The exact rule teams see before they join (kept in step with feeRuleText in resources/js/lib/utils.ts). */
    public static function text(Group $group): string
    {
        $s = self::settings($group);
        $n = $s['min_referrals'] === 1 ? 'at least one referral' : "at least {$s['min_referrals']} referrals";

        return "No platform fee while you share: send {$n} in any {$s['window_days']} days that the other team accepts and contacts, and you pay nothing. Otherwise the platform fee is \${$s['fee']} a month, charged only for the days you weren’t covered.";
    }

    /** Whether sending referrals waives the fee in this group. */
    public static function on(Group $group): bool
    {
        return (bool) ($group->pricing['sharing_reward'] ?? false) && $group->industry->tier->allowsSharingReward();
    }

    /** Teams holding a seat in the group. */
    public static function teamsIn(Group $group): int
    {
        return (int) DB::table('seats')->where('group_id', $group->id)->whereNotNull('primary_team_id')->distinct()->count('primary_team_id');
    }

    /** While a group is still small, nobody in it pays the platform fee. */
    public static function smallGroup(Group $group): bool
    {
        $min = self::settings($group)['small_group_teams'];

        return $min > 0 && self::teamsIn($group) < $min;
    }

    /**
     * The days (Y-m-d, oldest first) a team sent qualified referrals in a group between two dates, plus ones still
     * waiting on the other team.
     *
     * @return list<string>
     */
    public static function qualifyingDates(int $teamId, int $groupId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $waitingSince = now()->subDays(self::WAITING_DAYS);

        return array_values(DB::table('referrals')->where(['sender_team_id' => $teamId, 'group_id' => $groupId])->whereNull('invalid_at')
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNotNull('accepted_at')->whereNotNull('first_contact_at'))
                ->orWhere(fn ($q) => $q->where('created_at', '>=', $waitingSince)->where(fn ($q) => $q->where('status', 'sent')->orWhere(fn ($q) => $q->whereNotNull('accepted_at')->whereNull('first_contact_at')))))
            ->orderBy('created_at')->pluck('created_at')->map(fn ($d) => CarbonImmutable::parse((string) $d)->toDateString())->all());
    }

    /**
     * Whether a day is covered by referrals: at least the minimum sent in the window ending that day.
     *
     * @param  list<string>  $dates
     */
    public static function coveredOn(array $dates, CarbonImmutable $day, int $window, int $min): bool
    {
        $from = $day->subDays($window - 1)->toDateString();
        $to = $day->toDateString();

        return count(array_filter($dates, fn ($d) => $d >= $from && $d <= $to)) >= $min;
    }

    /**
     * The last day referrals already sent keep a team covered in a group (null when they don't cover today).
     */
    public static function referralsCoverUntil(int $teamId, Group $group): ?CarbonImmutable
    {
        $s = self::settings($group);
        $dates = self::qualifyingDates($teamId, $group->id, CarbonImmutable::now()->subDays($s['window_days'] - 1), CarbonImmutable::now());
        if (count($dates) < $s['min_referrals']) {
            return null;
        }

        // The window only loses referrals from here on, so cover lasts until the min-th newest one drops out.
        return CarbonImmutable::parse($dates[count($dates) - $s['min_referrals']])->addDays($s['window_days'] - 1);
    }

    /**
     * Where one seat stands today: whether the team pays the platform fee, why not, and until when.
     *
     * @return array{group: string, on: bool, fee: int, feeFree: bool, reason: string, until: ?string, untilDate: ?string, sent: int, waiting: int, needed: int, windowDays: int, minReferrals: int, smallGroupTeams: int, annual: bool, paused: bool, pausedUntil: ?string, notReal: int}
     */
    public static function seatStatus(\App\Domains\Network\Seats\Models\Seat $seat): array
    {
        $group = $seat->group;
        $s = self::settings($group);
        $teamId = (int) $seat->primary_team_id;
        $today = CarbonImmutable::today();
        $free = $seat->trial_ends_at !== null && $seat->trial_ends_at->isFuture() ? CarbonImmutable::parse($seat->trial_ends_at)->startOfDay()->subDay() : null;
        $on = self::on($group);
        $notReal = $on ? self::invalidSent($teamId, $group->id) : 0;
        $paused = $notReal >= self::INVALID_LIMIT;
        $byReferrals = $on && ! $paused ? self::referralsCoverUntil($teamId, $group) : null;
        $dates = $on ? self::qualifyingDates($teamId, $group->id, $today->subDays($s['window_days'] - 1), $today) : [];
        $waiting = $on ? DB::table('referrals')->where(['sender_team_id' => $teamId, 'group_id' => $group->id])->whereNull('invalid_at')->where('created_at', '>=', now()->subDays(self::WAITING_DAYS))
            ->where(fn ($q) => $q->where('status', 'sent')->orWhere(fn ($q) => $q->whereNotNull('accepted_at')->whereNull('first_contact_at')))->count() : 0;
        $until = max($free, $byReferrals);
        $annual = $seat->billing_cycle === 'annual';
        [$feeFree, $reason] = match (true) {
            $s['free_join'] => [true, 'free'],
            self::smallGroup($group) => [true, 'small_group'],
            $annual => [false, 'annual'],
            $byReferrals !== null && ($free === null || $byReferrals->gte($free)) => [true, 'referrals'],
            $free !== null => [true, 'free_days'],
            $paused => [false, 'paused'],
            ! $on => [false, 'off'],
            default => [false, 'paying'],
        };
        $untilOut = in_array($reason, ['referrals', 'free_days'], true) ? $until : null;

        return ['group' => $group->name, 'on' => $on, 'fee' => $s['fee'], 'feeFree' => $feeFree, 'reason' => $reason, 'until' => $untilOut?->toFormattedDateString(), 'untilDate' => $untilOut?->toDateString(),
            'sent' => count($dates), 'waiting' => $waiting, 'needed' => max(0, $s['min_referrals'] - count($dates)), 'windowDays' => $s['window_days'], 'minReferrals' => $s['min_referrals'], 'smallGroupTeams' => $s['small_group_teams'],
            'annual' => $annual, 'paused' => $paused, 'pausedUntil' => $paused ? self::pausedUntil($teamId, $group->id)?->toFormattedDateString() : null, 'notReal' => $notReal];
    }

    /**
     * The "not a real client" marks that count against a team in one group: in the last 90 days, not waiting on the
     * owner's review, and after the owner last lifted a pause (lifting starts the count again). Oldest first.
     *
     * @return list<CarbonImmutable>
     */
    public static function invalidDates(int $teamId, int $groupId): array
    {
        $since = now()->subDays(self::INVALID_WINDOW_DAYS);
        $lifted = DB::table('sharing_reward_pauses')->where(['team_id' => $teamId, 'group_id' => $groupId, 'resolution' => 'lifted'])->max('resolved_at');
        if ($lifted !== null && CarbonImmutable::parse((string) $lifted)->gt($since)) {
            $since = CarbonImmutable::parse((string) $lifted);
        }

        return array_values(DB::table('referrals')->where(['sender_team_id' => $teamId, 'group_id' => $groupId])->whereNotNull('invalid_at')->whereNull('invalid_disputed_at')
            ->where('invalid_at', '>', $since)->orderBy('invalid_at')->pluck('invalid_at')->map(fn ($d) => CarbonImmutable::parse((string) $d))->all());
    }

    public static function invalidSent(int $teamId, int $groupId): int
    {
        return count(self::invalidDates($teamId, $groupId));
    }

    /** Too many not-real clients sent in this group lately: no reward here until it clears or the owner lifts it. */
    public static function paused(int $teamId, int $groupId): bool
    {
        return self::invalidSent($teamId, $groupId) >= self::INVALID_LIMIT;
    }

    /** When a pause ends by itself: the day enough of the marks are older than 90 days. Null when not paused. */
    public static function pausedUntil(int $teamId, int $groupId): ?CarbonImmutable
    {
        $dates = self::invalidDates($teamId, $groupId);
        if (count($dates) < self::INVALID_LIMIT) {
            return null;
        }

        return $dates[count($dates) - self::INVALID_LIMIT]->addDays(self::INVALID_WINDOW_DAYS)->startOfDay()->addDay();
    }

    /** Pauses this team had in the group over the last 12 months (for escalating repeat cases). */
    public static function pausesThisYear(int $teamId, int $groupId): int
    {
        return DB::table('sharing_reward_pauses')->where(['team_id' => $teamId, 'group_id' => $groupId])->where('paused_at', '>=', now()->subYear())->count();
    }

    /**
     * Teams whose reward is paused in a group right now, for the owner to lift, keep or remove.
     *
     * @return list<array{team: string, teamId: int, count: int, until: string, pauses: int, kept: bool}>
     */
    public static function pausedIn(Group $group): array
    {
        $out = [];
        foreach (DB::table('sharing_reward_pauses as p')->join('teams as t', 't.id', '=', 'p.team_id')->where('p.group_id', $group->id)->whereNull('p.resolution')
            ->orWhere(fn ($q) => $q->where('p.group_id', $group->id)->where('p.resolution', 'kept'))->orderBy('p.paused_at')->get(['p.team_id', 't.name', 'p.resolution']) as $row) {
            $teamId = (int) $row->team_id;
            if (isset($out[$teamId]) || ! self::paused($teamId, $group->id)) {
                continue;
            }
            $out[$teamId] = ['team' => (string) $row->name, 'teamId' => $teamId, 'count' => self::invalidSent($teamId, $group->id),
                'until' => (string) self::pausedUntil($teamId, $group->id)?->toFormattedDateString(), 'pauses' => self::pausesThisYear($teamId, $group->id), 'kept' => $row->resolution === 'kept'];
        }

        return array_values($out);
    }

    /**
     * For the team's dashboard: per seat, whether it pays the platform fee and what to do to keep it at $0.
     *
     * @return list<array<string, mixed>>
     */
    public static function progress(Team $team): array
    {
        return array_values(\App\Domains\Network\Seats\Models\Seat::query()->with('group.industry')->where('primary_team_id', $team->id)->whereHas('group', fn ($q) => $q->where('is_sandbox', false))
            ->orderBy('id')->get()->map(fn ($seat) => ['seat' => (string) $seat->territory_name] + self::seatStatus($seat))->all());
    }
}
