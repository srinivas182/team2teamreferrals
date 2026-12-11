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
 *    A team with no accepted lead by the end of its free days gets an extension (default 30 days): a lead accepted
 *    during it starts the fee when it ends. After that it stays free until the first accepted lead.
 *  - From then on the fee is flat every month (billed on the 1st for the month ahead, by the day for a part month), whatever
 *    happens with referrals. Yearly, multi-city and founding prices still apply.
 *
 * A card is asked for when the first lead arrives. Once the fee has started, a city with no card on file gets the
 * group's card days (default 7, with a reminder every 2 days) and then stops getting new leads, which go to its
 * backup, until a card is added; after the group's release days without one, the city is released. Days without a
 * card aren't billed: billing starts from the day the card is added. The team itself is never locked for this.
 *
 * Two network settings:
 *  - `fee_start`: when the fee can start, `closed` (the city's first closed referral, the default everywhere, real
 *    estate included, as decided by the platform owner) or `accepted` (its first accepted lead). With `closed`, the
 *    fee starts on the 1st of the month after that closing (never during the free days) and is then the same flat
 *    amount every month, billed on the 1st, however many deals close. Licensed industries: the platform owner takes
 *    advice on this; nothing here is ever a share of a transaction.
 *  - `quiet_free`: a month in which the city received no accepted referral is free (on by default outside licensed
 *    industries; a licensed network can switch it on once its counsel agrees).
 *
 * The fee is for using the software. It is never a share of a commission or a referral fee, its amount never depends
 * on a closing, and sending referrals earns no discount (RESPA section 8 and similar rules in other industries).
 */
final class UsageFee
{
    public const DEFAULTS = ['usage_fee' => true, 'fee' => 149, 'founding' => 149, 'free_days' => 60, 'extension_days' => 30, 'fee_start' => 'closed', 'billing' => 'advance'];

    public const STARTS = ['accepted' => 'First accepted lead', 'closed' => 'First closed referral'];

    public const CARD_REMIND_EVERY = 2;

    public function __construct(private readonly Notifier $notifier) {}

    /** Whether the payer for this seat has a usable card on file. */
    public static function hasCard(Seat $seat): bool
    {
        $payer = BillingAccounts::payerFor($seat);

        return $payer !== null && DB::table('billing_customers')->where(['owner_type' => $payer['type'], 'owner_id' => $payer['id']])->whereNotNull('payment_method_id')->exists();
    }

    /** The fee is due on this seat (started, charged in its network) and there's no card to take it from. */
    public static function needsCard(Seat $seat): bool
    {
        return $seat->primary_team_id !== null && $seat->referral_paused_at === null && $seat->fee_starts_on !== null && ! $seat->fee_starts_on->isFuture() && self::settings($seat->group)['on']
            && app(\App\Domains\Platform\Payments\Stripe::class)->connected() && ! self::hasCard($seat);
    }

    /**
     * Daily: cities whose fee has started with no card. A reminder every 2 days while the card days run, then new
     * leads stop (they go to the backup) until a card is added, and after the release days the city is released.
     * Cities that have a card again start getting leads at once.
     */
    public function cardCheck(): void
    {
        foreach (Seat::query()->with(['group.industry', 'primary.leader'])->whereNotNull('primary_team_id')->whereNotNull('fee_starts_on')->whereDate('fee_starts_on', '<=', now()->toDateString())
            ->whereIn('status', ['trial', 'active'])->whereHas('group', fn ($q) => $q->where('is_sandbox', false))->get() as $seat) {
            if (! self::needsCard($seat)) {
                if ($seat->card_paused_at !== null) {
                    $this->resume($seat);
                }

                continue;
            }
            $starts = CarbonImmutable::parse((string) $seat->fee_starts_on);
            $days = (int) $starts->diffInDays(CarbonImmutable::today());
            $grace = (int) $seat->group->rule('card_grace_days');
            if ($seat->card_paused_at === null && $days < $grace) {
                if ($days % self::CARD_REMIND_EVERY === 0 && DB::table('billing_notices')->insertOrIgnore(['seat_id' => $seat->id, 'kind' => 'card_'.$starts->format('Ymd').'_'.$days, 'sent_at' => now()]) === 1) {
                    $left = $grace - $days;
                    $this->tell($seat, "Add a card to keep your {$seat->territory_name} leads coming", "Your Platform Usage Fee for {$seat->territory_name} has started. Please add a card on the Billing page within {$left} ".($left === 1 ? 'day' : 'days').'. Without one, new leads for this city go to another team until you do. The clients you already have stay yours.');
                }

                continue;
            }
            if ($seat->card_paused_at === null) {
                $seat->forceFill(['card_paused_at' => now()])->save();
                DB::table('seat_events')->insert(['seat_id' => $seat->id, 'team_id' => $seat->primary_team_id, 'event' => 'card_paused', 'meta' => null, 'actor_id' => null, 'created_at' => now()]);
                $release = (int) $seat->group->rule('release_days');
                $this->tell($seat, "New leads for {$seat->territory_name} are paused", "There’s no card on file, so new leads for {$seat->territory_name} now go to another team. Add a card on the Billing page and they start again at once. Your team and your current clients aren’t affected. Without a card within {$release} days, the city is offered to another team.");

                continue;
            }
            if ($seat->card_paused_at->lte(now()->subDays((int) $seat->group->rule('release_days')))) {
                app(\App\Domains\Network\Seats\Seats::class)->release($seat, 'no card on file', null);
            }
        }
    }

    /**
     * A payer added its first card: its paused cities get leads again at once, and their fee is billed from today
     * (days without a card were never billed: there was nothing to bill).
     */
    public function cardAdded(string $type, int $id): void
    {
        foreach (Seat::query()->with(['group.industry', 'primary.leader'])->whereNotNull('primary_team_id')->whereNotNull('fee_starts_on')->whereDate('fee_starts_on', '<', now()->toDateString())->get() as $seat) {
            $payer = BillingAccounts::payerFor($seat);
            if ($payer === null || $payer['type'] !== $type || $payer['id'] !== $id) {
                continue;
            }
            $seat->forceFill(['fee_starts_on' => now()->toDateString()])->save();
            if ($seat->card_paused_at !== null) {
                $this->resume($seat);
            }
        }
    }

    private function resume(Seat $seat): void
    {
        $seat->forceFill(['card_paused_at' => null])->save();
        DB::table('seat_events')->insert(['seat_id' => $seat->id, 'team_id' => $seat->primary_team_id, 'event' => 'card_resumed', 'meta' => null, 'actor_id' => null, 'created_at' => now()]);
        $this->tell($seat, "Leads for {$seat->territory_name} are back on", 'Thanks for adding a card. New leads for this city come to your team again.');
        app(\App\Domains\Network\Seats\SeatWaits::class)->open($seat);
    }

    private function tell(Seat $seat, string $headline, string $body): void
    {
        $payer = BillingAccounts::payerFor($seat);
        $recipients = $payer !== null ? BillingAccounts::contacts($payer['type'], $payer['id']) : [];
        if ($seat->primary !== null) {
            $recipients[] = $seat->primary->leader;
        }
        foreach (collect($recipients)->unique('id') as $u) {
            $this->notifier->send($u, 'seat.payment', ['group' => $seat->group->name, 'headline' => $headline, 'body' => $body], url('/app/billing'), $seat->group->industry, $seat->group_id);
        }
    }

    /**
     * A group's fee settings, with defaults for anything not set (and an older monthly trial read as days).
     *
     * @return array{on: bool, fee: int, founding: int, free_days: int, extension_days: int, start: string, quiet_free: bool, licensed: bool, advance: bool}
     */
    public static function settings(Group $group): array
    {
        $p = $group->pricing;
        $free = isset($p['free_days']) ? (int) $p['free_days'] : (isset($p['trial_months']) ? (int) $p['trial_months'] * 30 : self::DEFAULTS['free_days']);
        $licensed = self::licensed($group);

        return ['on' => (bool) ($p['usage_fee'] ?? self::DEFAULTS['usage_fee']), 'fee' => (int) ($p['seat_price'] ?? self::DEFAULTS['fee']),
            'founding' => (int) ($p['founding_price'] ?? self::DEFAULTS['founding']), 'free_days' => max(0, $free),
            'extension_days' => max(0, (int) ($p['extension_days'] ?? self::DEFAULTS['extension_days'])),
            'start' => ($p['fee_start'] ?? self::DEFAULTS['fee_start']) === 'accepted' ? 'accepted' : 'closed',
            'quiet_free' => (bool) ($p['quiet_free'] ?? ! $licensed), 'licensed' => $licensed,
            // Billed on the 1st for the month ahead (the default), or for the month just ended.
            'advance' => ($p['billing'] ?? self::DEFAULTS['billing']) !== 'arrears'];
    }

    /** Real estate (brokers approve teams), mortgage, insurance and other restricted industries. */
    public static function licensed(Group $group): bool
    {
        return (bool) $group->industry->needs_broker || $group->industry->tier !== \App\Domains\Network\Industries\Tier::Open;
    }

    /** The rule teams see before they join (kept in step with feeRuleText in resources/js/lib/utils.ts). */
    public static function text(Group $group): string
    {
        $s = self::settings($group);
        if (! $s['on']) {
            return 'Free to use: this network has no Platform Usage Fee.';
        }

        $closed = $s['start'] === 'closed';
        $ext = $s['extension_days'] > 0 ? ' No '.($closed ? 'closed referral' : 'lead')." in that time? You get {$s['extension_days']} more free days." : '';
        $quiet = $s['quiet_free'] ? ' Any month with no accepted referral in your city is free'.($s['advance'] ? ' (credited on your next invoice).' : '.') : '';
        $ahead = $s['advance'] ? ' for the month ahead' : '';

        // Wording: a flat subscription for the city that starts later, never a payment for a deal.
        return "Free to join, no card needed. Your first {$s['free_days']} days are free, and you pay nothing until ".($closed ? 'your first closed referral' : 'you accept your first lead')
            ." in your city.{$ext} After that the Platform Usage Fee is a flat \${$s['fee']} a month per city, billed on the 1st{$ahead}: the same however many deals you close, and never a share of any commission or referral fee.{$quiet}";
    }

    /** Teams holding a seat in the group. */
    public static function teamsIn(Group $group): int
    {
        return (int) DB::table('seats')->where('group_id', $group->id)->whereNotNull('primary_team_id')->distinct()->count('primary_team_id');
    }

    /** Daily: tell teams whose free days just ended with no accepted lead that they have the extension. */
    public function extensionCheck(): void
    {
        foreach (Seat::query()->with(['group.industry', 'primary.leader'])->whereNotNull('primary_team_id')->whereNull('fee_lead_at')->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now())->where('trial_ends_at', '>', now()->subDays(3))->whereHas('group', fn ($q) => $q->where('is_sandbox', false))->get() as $seat) {
            $s = self::settings($seat->group);
            $until = self::freeUntil($seat);
            if (! $s['on'] || $s['extension_days'] === 0 || $until === null || ! $until->isFuture()
                || DB::table('billing_notices')->insertOrIgnore(['seat_id' => $seat->id, 'kind' => 'extension_'.$until->format('Ymd'), 'sent_at' => now()]) !== 1) {
                continue;
            }
            $closed = $s['start'] === 'closed';
            $this->tell($seat, "{$s['extension_days']} more free days in {$seat->territory_name}", "Your free days in {$seat->territory_name} are over and you haven’t ".($closed ? 'closed a referral' : 'accepted a lead')
                ." there yet, so you have {$s['extension_days']} more free days, until ".$until->subDay()->toFormattedDateString().'. You still pay nothing until '.($closed ? 'you close your first referral' : 'you accept your first lead').'.');
        }
    }

    /**
     * The first day the fee could start for a seat with no accepted lead yet: the end of its free days or, once those
     * have passed with no lead, the end of its extension (a lead accepted after that starts the fee that day).
     */
    public static function freeUntil(Seat $seat): ?CarbonImmutable
    {
        if ($seat->trial_ends_at === null) {
            return null;
        }
        $trial = CarbonImmutable::parse($seat->trial_ends_at)->startOfDay();

        return $trial->isFuture() ? $trial : $trial->addDays(self::settings($seat->group)['extension_days']);
    }

    /** Whether the seat is in its extension: free days over, no accepted lead yet, extension still running. */
    public static function extended(Seat $seat): bool
    {
        return $seat->fee_lead_at === null && $seat->trial_ends_at !== null && ! $seat->trial_ends_at->isFuture() && (self::freeUntil($seat)?->isFuture() ?? false);
    }

    /** The seat's monthly fee in dollars (the founding price for founding seats). */
    public static function monthly(Seat $seat): int
    {
        $s = self::settings($seat->group);

        return $seat->founding ? min($s['fee'], $s['founding']) : $s['fee'];
    }

    /**
     * The team accepted a referral: if it's the first lead for a city it holds (and the fee starts on accepted leads
     * there), the fee starts (after any free days left) and the team is told, with a reminder to add a card. Later
     * leads change nothing.
     */
    public function leadAccepted(Referral $ref): void
    {
        $this->start($ref, 'accepted');
    }

    /** A referral's close was confirmed: in networks where the fee starts on the first closed referral, it starts now. */
    public function leadClosed(Referral $ref): void
    {
        $this->start($ref, 'closed');
    }

    /** Start the fee for the referral's city if this is the event that starts it there (and it hasn't started yet). */
    private function start(Referral $ref, string $event): void
    {
        $seat = Seat::query()->with(['group.industry', 'primary.leader'])->find((int) $ref->seat_id);
        if ($seat === null || $seat->primary_team_id === null || (int) $seat->primary_team_id !== (int) $ref->receiver_team_id || $seat->fee_lead_at !== null || $seat->group->is_sandbox
            || self::settings($seat->group)['start'] !== $event) {
            return;
        }
        $freeUntil = self::freeUntil($seat);
        $starts = $freeUntil !== null && $freeUntil->isFuture() ? $freeUntil : CarbonImmutable::today();
        // After a first closing the fee starts on the 1st of the next month (the rest of this month stays free).
        if ($event === 'closed') {
            $first = CarbonImmutable::today()->addMonthNoOverflow()->startOfMonth();
            $starts = $starts->greaterThan($first) ? $starts : $first;
        }
        $won = Seat::query()->whereKey($seat->id)->whereNull('fee_lead_at')->update(['fee_lead_at' => now(), 'fee_starts_on' => $starts->toDateString()]);
        $s = self::settings($seat->group);
        if ($won !== 1 || ! $s['on']) {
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
        $what = $event === 'closed' ? 'your first closed referral' : 'your first lead';
        $body = $starts->isToday()
            ? 'Congratulations on '.$what." in {$seat->territory_name}. Your Platform Usage Fee of {$price} a month starts today.{$card}"
            : 'Congratulations on '.$what." in {$seat->territory_name}. Your free days run until ".$starts->subDay()->toFormattedDateString().", then the Platform Usage Fee of {$price} a month starts on ".$starts->toFormattedDateString().".{$card}";
        $recipients = BillingAccounts::contacts($payer['type'], $payer['id']);
        $recipients[] = $team->leader;
        foreach (collect($recipients)->unique('id') as $u) {
            $this->notifier->send($u, 'seat.payment', ['group' => $seat->group->name, 'headline' => ($event === 'closed' ? 'Your first closed referral in ' : 'Your first lead in ').$seat->territory_name, 'body' => $body], url('/app/billing'), $seat->group->industry, $seat->group_id);
        }
    }

    /**
     * Where one seat stands today.
     *
     * reason: off (no fee in this network), no_lead (free until the first lead), starts (lead in, fee
     * starts on startsOn), annual, paying.
     *
     * cardMissing: the fee has started or is about to and there's no card yet (payments on); cardNeeded: it has
     * started with no card; cardPaused: new leads have stopped for that reason.
     *
     * @return array{group: string, fee: int, reason: string, freeUntil: ?string, startsOn: ?string, leadOn: ?string, start: string, extended: bool, annual: bool, cardNeeded: bool, cardPaused: bool, cardBy: ?string, cardMissing: bool}
     */
    public static function seatStatus(Seat $seat): array
    {
        $s = self::settings($seat->group);
        $until = $seat->fee_lead_at === null ? self::freeUntil($seat) : ($seat->trial_ends_at !== null ? CarbonImmutable::parse($seat->trial_ends_at)->startOfDay() : null);
        $free = $until !== null && $until->isFuture() ? $until->subDay() : null;
        $starts = $seat->fee_starts_on !== null ? CarbonImmutable::parse($seat->fee_starts_on) : null;
        $annual = $seat->billing_cycle === 'annual';
        $reason = match (true) {
            ! $s['on'] => 'off',
            $starts === null => 'no_lead',
            $starts->isFuture() => 'starts',
            $annual => 'annual',
            default => 'paying',
        };

        return ['group' => $seat->group->name, 'fee' => self::monthly($seat), 'reason' => $reason, 'freeUntil' => $free?->toFormattedDateString(),
            'startsOn' => $starts?->toFormattedDateString(), 'leadOn' => $seat->fee_lead_at?->toFormattedDateString(), 'start' => $s['start'], 'extended' => self::extended($seat), 'annual' => $annual,
            'cardNeeded' => $needs = in_array($reason, ['paying', 'annual'], true) && self::needsCard($seat), 'cardPaused' => $needs && $seat->card_paused_at !== null,
            'cardBy' => $needs && $starts !== null && $seat->card_paused_at === null ? $starts->addDays((int) $seat->group->rule('card_grace_days'))->toFormattedDateString() : null,
            'cardMissing' => $needs || ($reason === 'starts' && app(\App\Domains\Platform\Payments\Stripe::class)->connected() && ! self::hasCard($seat))];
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
