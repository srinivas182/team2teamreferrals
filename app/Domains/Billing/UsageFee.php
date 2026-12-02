<?php

declare(strict_types=1);

namespace App\Domains\Billing;

use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Referral;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The Platform Usage Fee: a flat monthly software fee per city (seat), set per group (default $149).
 *
 *  - Joining is free and needs no card.
 *  - Nothing is charged until the team accepts its first lead in that city, and never during its free days (default 60).
 *  - From then on the fee is flat every month (billed monthly in arrears, by the day for a part month), whatever
 *    happens with referrals. Yearly, multi-city and founding prices still apply.
 *  - While a group has fewer teams than its small-group number, nobody in it pays.
 *
 * The fee is for using the software. It is never a share of a commission or a referral fee, nothing is charged on a
 * closing, and sending referrals earns no discount (RESPA section 8 and similar rules in other industries).
 */
final class UsageFee
{
    public const DEFAULTS = ['usage_fee' => true, 'fee' => 149, 'founding' => 149, 'free_days' => 60, 'small_group_teams' => 5];

    public function __construct(private readonly Notifier $notifier) {}

    /**
     * A group's fee settings, with defaults for anything not set (and an older monthly trial read as days).
     *
     * @return array{on: bool, fee: int, founding: int, free_days: int, small_group_teams: int}
     */
    public static function settings(Group $group): array
    {
        $p = $group->pricing;
        $free = isset($p['free_days']) ? (int) $p['free_days'] : (isset($p['trial_months']) ? (int) $p['trial_months'] * 30 : self::DEFAULTS['free_days']);

        return ['on' => (bool) ($p['usage_fee'] ?? self::DEFAULTS['usage_fee']), 'fee' => (int) ($p['seat_price'] ?? self::DEFAULTS['fee']),
            'founding' => (int) ($p['founding_price'] ?? self::DEFAULTS['founding']), 'free_days' => max(0, $free),
            'small_group_teams' => max(0, (int) ($p['small_group_teams'] ?? self::DEFAULTS['small_group_teams']))];
    }

    /** The rule teams see before they join (kept in step with feeRuleText in resources/js/lib/utils.ts). */
    public static function text(Group $group): string
    {
        $s = self::settings($group);
        if (! $s['on']) {
            return 'Free to use: this network has no Platform Usage Fee.';
        }

        return "Free to join, no card needed. Your first {$s['free_days']} days are free, and you pay nothing until you accept your first lead in your city. After that the Platform Usage Fee is \${$s['fee']} a month per city.";
    }

    /** Teams holding a seat in the group. */
    public static function teamsIn(Group $group): int
    {
        return (int) DB::table('seats')->where('group_id', $group->id)->whereNotNull('primary_team_id')->distinct()->count('primary_team_id');
    }

    /** While a group is still small, nobody in it pays. */
    public static function smallGroup(Group $group): bool
    {
        $min = self::settings($group)['small_group_teams'];

        return $min > 0 && self::teamsIn($group) < $min;
    }

    /** The seat's monthly fee in dollars (the founding price for founding seats). */
    public static function monthly(Seat $seat): int
    {
        $s = self::settings($seat->group);

        return $seat->founding ? min($s['fee'], $s['founding']) : $s['fee'];
    }

    /**
     * The team accepted a referral: if it's the first lead for a city it holds, the fee starts (after any free days
     * left) and the team is told, with a reminder to add a card. Later leads change nothing.
     */
    public function leadAccepted(Referral $ref): void
    {
        $seat = Seat::query()->with(['group.industry', 'primary.leader'])->find((int) $ref->seat_id);
        if ($seat === null || $seat->primary_team_id === null || (int) $seat->primary_team_id !== (int) $ref->receiver_team_id || $seat->fee_lead_at !== null || $seat->group->is_sandbox) {
            return;
        }
        $freeUntil = $seat->trial_ends_at !== null ? CarbonImmutable::parse($seat->trial_ends_at)->startOfDay() : null;
        $starts = $freeUntil !== null && $freeUntil->isFuture() ? $freeUntil : CarbonImmutable::today();
        $won = Seat::query()->whereKey($seat->id)->whereNull('fee_lead_at')->update(['fee_lead_at' => now(), 'fee_starts_on' => $starts->toDateString()]);
        $s = self::settings($seat->group);
        if ($won !== 1 || ! $s['on'] || self::smallGroup($seat->group)) {
            return;
        }
        $team = $seat->primary;
        $payer = BillingAccounts::payerFor($seat);
        if ($team === null || $payer === null) {
            return;
        }
        $price = '$'.self::monthly($seat);
        $hasCard = DB::table('billing_customers')->where(['owner_type' => $payer['type'], 'owner_id' => $payer['id']])->whereNotNull('payment_method_id')->exists();
        $card = $hasCard ? ' Your card on file is charged monthly.' : ' Please add a card on the Billing page before then.';
        $body = $starts->isToday()
            ? "Congratulations on your lead in {$seat->territory_name}. Your Platform Usage Fee of {$price} a month starts today.{$card}"
            : "Congratulations on your first lead in {$seat->territory_name}. Your free days run until ".$starts->subDay()->toFormattedDateString().", then the Platform Usage Fee of {$price} a month starts on ".$starts->toFormattedDateString().".{$card}";
        $recipients = BillingAccounts::contacts($payer['type'], $payer['id']);
        $recipients[] = $team->leader;
        foreach (collect($recipients)->unique('id') as $u) {
            $this->notifier->send($u, 'seat.payment', ['group' => $seat->group->name, 'headline' => "Your first lead in {$seat->territory_name}", 'body' => $body], url('/app/billing'), $seat->group->industry, $seat->group_id);
        }
    }

    /**
     * Where one seat stands today.
     *
     * reason: off (no fee in this network), small_group, no_lead (free until the first lead), starts (lead in, fee
     * starts on startsOn), annual, paying.
     *
     * @return array{group: string, fee: int, reason: string, freeUntil: ?string, startsOn: ?string, leadOn: ?string, smallGroupTeams: int, annual: bool}
     */
    public static function seatStatus(Seat $seat): array
    {
        $s = self::settings($seat->group);
        $free = $seat->trial_ends_at !== null && $seat->trial_ends_at->isFuture() ? CarbonImmutable::parse($seat->trial_ends_at)->startOfDay()->subDay() : null;
        $starts = $seat->fee_starts_on !== null ? CarbonImmutable::parse($seat->fee_starts_on) : null;
        $annual = $seat->billing_cycle === 'annual';
        $reason = match (true) {
            ! $s['on'] => 'off',
            self::smallGroup($seat->group) => 'small_group',
            $starts === null => 'no_lead',
            $starts->isFuture() => 'starts',
            $annual => 'annual',
            default => 'paying',
        };

        return ['group' => $seat->group->name, 'fee' => self::monthly($seat), 'reason' => $reason, 'freeUntil' => $free?->toFormattedDateString(),
            'startsOn' => $starts?->toFormattedDateString(), 'leadOn' => $seat->fee_lead_at?->toFormattedDateString(), 'smallGroupTeams' => $s['small_group_teams'], 'annual' => $annual];
    }

    /**
     * For the team's dashboard and billing page: where each of its cities stands.
     *
     * @return list<array<string, mixed>>
     */
    public static function progress(Team $team): array
    {
        return array_values(Seat::query()->with('group.industry')->where('primary_team_id', $team->id)->whereHas('group', fn ($q) => $q->where('is_sandbox', false))
            ->orderBy('id')->get()->map(fn ($seat) => ['seat' => (string) $seat->territory_name] + self::seatStatus($seat))->all());
    }
}
