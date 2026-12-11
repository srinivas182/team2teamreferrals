<?php

declare(strict_types=1);

namespace App\Domains\Billing;

use App\Domains\Messaging\Notifier;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Payments\Stripe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;

/**
 * Monthly billing: on the 1st, each payer gets one invoice. The Platform Usage Fee (UsageFee) is billed for the month
 * ahead (a network can choose the month just ended instead), one line per seat, by the day for a part month: from the
 * day its fee starts (after its first closed referral and its free days). What a prepaid month turned out not to owe
 * (days the team was paused for sending too few referrals, or a quiet month where the network makes those free) is
 * credited on the next invoice. Add-ons (premium, API plan, private networks) are billed for the month just ended.
 * The saved card is charged through Stripe; failures retry on days 1, 3 and 5 and drive the agreed seat lifecycle.
 */
final class Invoicing
{
    public const RETRY_DAYS = [1 => 2, 2 => 2]; // after attempt 1 wait 2 days (day 3), after attempt 2 wait 2 days (day 5)

    public const MAX_ATTEMPTS = 3;

    public function __construct(private readonly Stripe $stripe, private readonly Seats $seats, private readonly Notifier $notifier) {}

    /** Bill the given month (YYYY-MM) for every payer. Safe to run twice: each payer gets one invoice per month. */
    public function run(string $period): int
    {
        $start = CarbonImmutable::parse($period.'-01')->startOfMonth();
        $end = $start->endOfMonth();
        $byPayer = [];
        $advanced = []; // payer => [seat id => the last day now paid for]
        // API sandbox seats (sample teams and sandbox twins, Sprint 44) are never billed.
        foreach (Seat::query()->with(['group.industry', 'primary'])->whereNotNull('primary_team_id')->whereHas('group', fn ($q) => $q->where('is_sandbox', false))->get() as $seat) {
            $payer = BillingAccounts::payerFor($seat);
            if ($payer === null) {
                continue;
            }
            $key = $payer['type'].':'.$payer['id'];
            if (UsageFee::settings($seat->group)['advance']) {
                foreach ($this->advanceLines($seat, $start, $end, $payer, $period) as $line) {
                    $byPayer[$key][] = $line;
                    if (isset($line['advance_for'])) {
                        $advanced[$key][$seat->id] = $end->addDay()->endOfMonth()->toDateString();
                    }
                }
            } else {
                $line = $this->line($seat, $start, $end, $payer);
                if ($line !== null) {
                    $byPayer[$key][] = $line;
                }
            }
            // Annual prepay: billed on this run, covering the 12 months from the start of the coming month.
            $coming = $end->addDay()->startOfDay();
            // Like the monthly fee, it waits for the city's first lead (and the end of its free days).
            if ($seat->billing_cycle === 'annual' && ($seat->annual_paid_until === null || $seat->annual_paid_until->lt($coming))
                && $seat->fee_starts_on !== null && $seat->fee_starts_on->lte($coming->endOfMonth()) && UsageFee::settings($seat->group)['on']) {
                $free = (int) data_get($seat->group->pricing, 'annual_months_free', 2);
                $byPayer[$key][] = ['seat_id' => $seat->id, 'group_id' => $seat->group_id, 'annual' => true, 'days' => 0, 'free_reason' => null, 'amount_cents' => PricingRules::annualCents($seat),
                    'type' => 'seat', 'description' => "{$seat->territory_name} · {$seat->group->name} · annual plan, ".$coming->format('M Y').' to '.$coming->addYear()->subDay()->format('M Y').($free > 0 ? " ({$free} months free)" : '')];
            }
        }
        // Premium membership (per team) and private network plans (per owning company), prorated by day.
        $days = fn ($since) => (int) max($start, CarbonImmutable::parse((string) $since)->startOfDay())->diffInDays($end->startOfDay()) + 1;
        foreach (DB::table('teams')->whereNotNull('premium_since')->where('premium_since', '<=', $end)->get(['id', 'premium_since']) as $t) {
            $d = $days($t->premium_since);
            $byPayer['team:'.$t->id][] = ['type' => 'premium', 'days' => $d, 'free_reason' => null, 'amount_cents' => (int) round(PricingRules::price('premium') * 100 * $d / $start->daysInMonth),
                'description' => 'Premium membership · '.$start->format('M Y').($d < $start->daysInMonth ? " ({$d} days)" : '')];
        }
        // API plan add-on (per team), prorated by the days it was on during the month, including a month it was switched off in.
        foreach (DB::table('teams')->whereNotNull('api_plan_since')->where('api_plan_since', '<=', $end)->where(fn ($q) => $q->whereNull('api_plan_until')->orWhere('api_plan_until', '>=', $start))->get(['id', 'api_plan_since', 'api_plan_until']) as $t) {
            $from = max($start, CarbonImmutable::parse((string) $t->api_plan_since)->startOfDay());
            $to = $t->api_plan_until !== null ? min($end->startOfDay(), CarbonImmutable::parse((string) $t->api_plan_until)->startOfDay()) : $end->startOfDay();
            $d = (int) $from->diffInDays($to) + 1;
            $byPayer['team:'.$t->id][] = ['type' => 'api_plan', 'days' => $d, 'free_reason' => null, 'amount_cents' => (int) round(PricingRules::price('api_plan') * 100 * $d / $start->daysInMonth),
                'description' => 'API plan · '.$start->format('M Y').($d < $start->daysInMonth ? " ({$d} days)" : '')];
        }
        foreach (DB::table('groups')->where('is_private', true)->whereNotNull('company_id')->where('created_at', '<=', $end)->get(['company_id', 'name', 'created_at']) as $g) {
            $d = $days($g->created_at);
            $byPayer['company:'.$g->company_id][] = ['type' => 'private_network', 'days' => $d, 'free_reason' => null, 'amount_cents' => (int) round(PricingRules::price('private_network') * 100 * $d / $start->daysInMonth),
                'description' => "Private network: {$g->name} · ".$start->format('M Y').($d < $start->daysInMonth ? " ({$d} days)" : '')];
        }
        // AI credit packs bought since the last invoice (already usable; charged here).
        foreach (DB::table('ai_credit_ledger')->where('kind', 'purchase')->whereNull('invoice_id')->where('created_at', '<=', $end->addDay()->endOfDay())->get() as $p) {
            $byPayer['team:'.$p->team_id][] = ['type' => 'ai_credits', 'ai_purchase_id' => (int) $p->id, 'days' => 0, 'free_reason' => null, 'amount_cents' => (int) $p->price_cents, 'description' => 'AI credits: '.number_format((int) $p->credits).' credits'];
        }
        $made = 0;
        foreach ($byPayer as $key => $lines) {
            [$type, $id] = explode(':', $key);
            if ($this->issue($type, (int) $id, $period, $lines) !== null) {
                $made++;
                // Only once its invoice exists does a seat count as paid for the month ahead.
                foreach ($advanced[$key] ?? [] as $seatId => $through) {
                    DB::table('seats')->where('id', $seatId)->update(['usage_billed_through' => $through]);
                }
            }
        }

        return $made;
    }

    /**
     * Issue one invoice to a payer for a period (adjustments, sales tax, PDF) and charge it. Returns null when that
     * payer already has an invoice for the period, so a run can safely repeat.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function issue(string $type, int $id, string $period, array $lines, string $sourceKey = 'monthly'): ?int
    {
        if (DB::table('invoices')->where(['owner_type' => $type, 'owner_id' => $id, 'period' => $period, 'source_key' => $sourceKey])->exists()) {
            return null;
        }
        $lines = PricingRules::apply($type, $id, $lines);
        $total = (int) max(0, array_sum(array_column($lines, 'amount_cents')));
        if ($total > 0 && PricingRules::stripeTaxOn() && ($tax = $this->salesTax($type, $id, $total, $period)) > 0) {
            $lines[] = ['days' => 0, 'free_reason' => null, 'amount_cents' => $tax, 'description' => 'Sales tax', 'tax' => true, 'type' => 'tax'];
            $total += $tax;
        }
        $invoiceId = DB::table('invoices')->insertGetId([
            'number' => 'T2T-'.str_replace('-', '', $period).'-'.str_pad((string) (DB::table('invoices')->count() + 1), 6, '0', STR_PAD_LEFT),
            'owner_type' => $type, 'owner_id' => $id, 'period' => $period, 'source_key' => $sourceKey, 'lines' => json_encode($lines), 'total_cents' => $total,
            'status' => $total === 0 ? 'zero' : 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        PricingRules::commit($type, $id, $lines);
        DB::table('ai_credit_ledger')->whereIn('id', array_filter(array_column($lines, 'ai_purchase_id')))->update(['invoice_id' => $invoiceId]);
        $this->pdf($invoiceId);
        if ($total > 0) {
            $this->charge($invoiceId);
        } elseif ($type === 'partner') {
            \App\Domains\Partners\PartnerBilling::paid($lines); // fully covered by credits or a coupon
        }

        return $invoiceId;
    }

    /**
     * Sales tax through Stripe Tax (uses the address on the payer's Stripe customer). If Stripe can't calculate it,
     * the invoice goes out without tax and admins are alerted, rather than blocking the payer.
     */
    private function salesTax(string $type, int $id, int $amount, string $period): int
    {
        $account = BillingAccounts::account($type, $id);
        if ($account->stripe_customer_id === null) {
            return 0;
        }
        try {
            $calc = $this->stripe->api('POST', 'tax/calculations', ['currency' => 'usd', 'customer' => $account->stripe_customer_id,
                'line_items[0][amount]' => $amount, 'line_items[0][reference]' => "{$type}-{$id}-{$period}", 'line_items[0][tax_behavior]' => 'exclusive'], "tax-{$type}-{$id}-{$period}");

            return (int) ($calc['tax_amount_exclusive'] ?? 0);
        } catch (RuntimeException $e) {
            report($e);

            return 0;
        }
    }

    /** Daily: warn payers 30 days before their saved card expires (once per card). */
    public function cardExpiryWarnings(): void
    {
        $soon = now()->addDays(30);
        foreach (DB::table('billing_customers')->whereNotNull('payment_method_id')->where('card_exp_year', $soon->year)->where('card_exp_month', $soon->month)->get() as $acc) {
            $key = sprintf('%d-%02d', $acc->card_exp_year, $acc->card_exp_month);
            if ($acc->card_warned_for === $key) {
                continue;
            }
            DB::table('billing_customers')->where('id', $acc->id)->update(['card_warned_for' => $key]);
            foreach (BillingAccounts::contacts((string) $acc->owner_type, (int) $acc->owner_id) as $u) {
                $this->notifier->send($u, 'seat.payment', ['group' => 'Billing', 'headline' => "Your card ending {$acc->card_last4} expires soon", 'body' => 'Add a new card on the Billing page so your seats keep running without interruption.'], url('/app/billing'));
            }
        }
    }

    /** Charge an open or failed invoice now (the billing run, a scheduled retry, or "Pay now"). */
    public function charge(int $invoiceId): string
    {
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        if ($inv === null || in_array($inv->status, ['paid', 'zero', 'void'], true)) {
            return (string) $inv?->status;
        }
        $account = BillingAccounts::account((string) $inv->owner_type, (int) $inv->owner_id);
        $attempt = (int) $inv->attempts + 1;
        if ($account->payment_method_id === null || $account->stripe_customer_id === null || $account->needs_new_card) {
            return $this->failed($inv, $attempt, $account->needs_new_card ? 'A new card is needed after repeated failed payments.' : 'No card on file.');
        }
        try {
            $pi = $this->stripe->api('POST', 'payment_intents', [
                'amount' => $inv->total_cents, 'currency' => 'usd', 'customer' => $account->stripe_customer_id, 'payment_method' => $account->payment_method_id,
                'off_session' => 'true', 'confirm' => 'true', 'description' => "Team to Team Referrals {$inv->number}",
                'metadata[invoice_id]' => $inv->id, 'metadata[invoice_number]' => $inv->number,
            ], "invoice-{$inv->id}-attempt-{$attempt}");
        } catch (RuntimeException $e) {
            return $this->failed($inv, $attempt, $e->getMessage());
        }
        DB::table('invoices')->where('id', $inv->id)->update(['stripe_payment_intent' => $pi['id'] ?? null, 'attempts' => $attempt, 'updated_at' => now()]);

        return match ($pi['status'] ?? null) {
            'succeeded' => $this->paid((int) $inv->id),
            'requires_action', 'requires_payment_method' => $this->needsAction($inv, $attempt),
            default => 'processing',
        };
    }

    /** Daily: retry failed invoices that are due (days 3 and 5 after the first attempt). */
    public function retryDue(): void
    {
        foreach (DB::table('invoices')->where('status', 'failed')->where('attempts', '<', self::MAX_ATTEMPTS)->where('next_retry_at', '<=', now())->pluck('id') as $id) {
            $this->charge((int) $id);
        }
    }

    public function paid(int $invoiceId): string
    {
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        if ($inv === null || $inv->status === 'paid') {
            return 'paid';
        }
        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'paid', 'paid_at' => now(), 'next_retry_at' => null, 'failure' => null, 'updated_at' => now()]);
        $this->pdf($invoiceId);
        $lines = (array) json_decode((string) $inv->lines, true);
        // Annual plans start once paid: 12 months from the start of the month after the billed one.
        $coming = CarbonImmutable::parse($inv->period.'-01')->addMonth()->startOfMonth();
        foreach (array_filter($lines, fn ($l) => ! empty($l['annual'])) as $l) {
            DB::table('seats')->where('id', $l['seat_id'])->update(['annual_paid_until' => $coming->addYear()->subDay()->toDateString()]);
        }
        if ($inv->owner_type === 'partner') {
            \App\Domains\Partners\PartnerBilling::paid($lines); // partner directory listings run to the date paid for
        }
        foreach ($this->seatsOf($inv) as $seat) {
            // Paying reactivates instantly; a seat whose trial has ended becomes a paid, active seat.
            if (in_array($seat->status, ['grace', 'inactive'], true)) {
                $this->seats->paymentSucceeded($seat);
            } elseif ($seat->status === 'trial' && $seat->trial_ends_at?->isPast()) {
                $seat->forceFill(['status' => 'active'])->save();
                // A newly paid seat (counts towards the group owner's rewards).
                DB::table('seat_events')->insert(['seat_id' => $seat->id, 'team_id' => $seat->primary_team_id, 'event' => 'activated', 'meta' => null, 'actor_id' => null, 'created_at' => now()]);
            }
        }

        return 'paid';
    }

    public function failedFromWebhook(int $invoiceId, string $reason): void
    {
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        if ($inv !== null && ! in_array($inv->status, ['paid', 'failed'], true)) {
            $this->failed($inv, (int) $inv->attempts, $reason);
        }
    }

    /**
     * One seat's line for a month: the Platform Usage Fee for the days it was due, from the day the fee started (the
     * city's first lead, after its free days) and while not inactive. Nothing in a network without the fee or while
     * the group is still small. Annual plans pay a flat price instead.
     *
     * @param  array{type: string, id: int}  $payer
     * @return array<string, mixed>|null
     */
    private function line(Seat $seat, CarbonImmutable $start, CarbonImmutable $end, array $payer): ?array
    {
        if ($seat->annual_paid_until !== null && $seat->annual_paid_until->gte($end->startOfDay())) {
            return null; // covered by an annual plan
        }
        $group = $seat->group;
        if ($seat->fee_starts_on === null || ! UsageFee::settings($group)['on'] || ! UsageFee::hasCard($seat)) {
            return null; // no lead yet, no fee in this network, the group is still small, or no card yet (the card step handles that)
        }
        $starts = CarbonImmutable::parse($seat->fee_starts_on)->startOfDay();
        $from = $starts->gt($start) ? $starts : $start;
        $to = $seat->inactive_at !== null && $seat->inactive_at->lt($end) ? CarbonImmutable::parse($seat->inactive_at)->subDay()->endOfDay() : $end;
        if ($from->gt($end) || $to->lt($from)) {
            return null; // starts next month, or inactive all month
        }
        // Days the team was inactive in the network (too few referrals sent) aren't billed.
        $days = (int) $from->diffInDays($to->startOfDay()) + 1 - self::pausedDays($seat, $from, $to);
        if ($days <= 0) {
            return null;
        }
        $label = "{$seat->territory_name} · {$group->name} · Platform Usage Fee · ".$start->format('M Y');
        // A quiet month is free where the network says so: no referral accepted in this city all month.
        if (UsageFee::settings($group)['quiet_free'] && ! self::hadAccepted($seat, $start, $end)) {
            return ['type' => 'seat', 'seat_id' => $seat->id, 'group_id' => $seat->group_id, 'days' => $days, 'free_reason' => 'quiet_month',
                'description' => $label.' · no accepted referral this month, so it’s free', 'amount_cents' => 0];
        }

        return ['type' => 'seat', 'seat_id' => $seat->id, 'group_id' => $seat->group_id, 'days' => $days, 'free_reason' => null,
            'description' => $label.($days < $start->daysInMonth ? " ({$days} days)" : ''),
            'amount_cents' => (int) round(UsageFee::monthly($seat) * 100 * $days / $start->daysInMonth)];
    }

    /**
     * Billing in advance, on the run for the month just ended ($start to $end):
     *  - that month: if it was paid in advance, anything it turned out not to owe (paused days, a free quiet month) is
     *    credited; if it wasn't (the month the network switched, or the fee started mid-month), it is billed now;
     *  - the month ahead: the fee for the days it is due, while the seat is held, the network charges the fee and a card is on file.
     *
     * @param  array{type: string, id: int}  $payer
     * @return list<array<string, mixed>>
     */
    private function advanceLines(Seat $seat, CarbonImmutable $start, CarbonImmutable $end, array $payer, string $period): array
    {
        $out = [];
        $group = $seat->group;
        $through = $seat->usage_billed_through !== null ? CarbonImmutable::parse((string) $seat->usage_billed_through) : null;
        $owed = $this->line($seat, $start, $end, $payer);
        if ($through !== null && $through->gte($end->startOfDay())) {
            [$prepaid, $kept] = self::prepaid($payer, $seat, $period);
            $due = (int) ($owed['amount_cents'] ?? 0);
            if ($prepaid > $due) {
                $credit = (int) round(($prepaid - $due) * $kept); // after any multi-city discount on what was paid
                PricingRules::addCredit($payer['type'], $payer['id'], $credit, "usage-adjust:{$seat->id}:{$period}");
                $why = ($owed['free_reason'] ?? null) === 'quiet_month' ? 'no accepted referral that month, so it’s free' : 'days your team was paused or the city was inactive';
                $out[] = ['type' => 'seat_adjustment', 'seat_id' => $seat->id, 'group_id' => $seat->group_id, 'days' => 0, 'free_reason' => null, 'amount_cents' => 0,
                    'description' => "{$seat->territory_name} · {$group->name} · ".$start->format('M Y').": {$why}. \$".number_format($credit / 100, 2).' credited to your account and used below.'];
            }
        } elseif ($owed !== null) {
            $out[] = $owed; // not paid ahead: billed now for the month just ended
        }
        // The month ahead.
        $coming = $end->addDay()->startOfDay();
        $comingEnd = $coming->endOfMonth();
        if ($seat->status === 'inactive' || $seat->inactive_at !== null || $seat->fee_starts_on === null || ! UsageFee::settings($group)['on'] || ! UsageFee::hasCard($seat)
            || ($seat->annual_paid_until !== null && $seat->annual_paid_until->gte($comingEnd->startOfDay())) || ($through !== null && $through->gte($comingEnd->startOfDay()))) {
            return $out;
        }
        $starts = CarbonImmutable::parse($seat->fee_starts_on)->startOfDay();
        if ($starts->gt($comingEnd)) {
            return $out; // the fee starts later
        }
        $from = $starts->gt($coming) ? $starts : $coming;
        $days = (int) $from->diffInDays($comingEnd->startOfDay()) + 1;
        $out[] = ['type' => 'seat', 'seat_id' => $seat->id, 'group_id' => $seat->group_id, 'days' => $days, 'free_reason' => null, 'advance_for' => $coming->format('Y-m'),
            'description' => "{$seat->territory_name} · {$group->name} · Platform Usage Fee · ".$coming->format('M Y').' (in advance)'.($days < $coming->daysInMonth ? " ({$days} days)" : ''),
            'amount_cents' => (int) round(UsageFee::monthly($seat) * 100 * $days / $coming->daysInMonth)];

        return $out;
    }

    /**
     * What was charged in advance for a seat's month, from the payer's invoices, and the share of it kept after that
     * invoice's multi-city discount for the network (1.0 when there was none).
     *
     * @param  array{type: string, id: int}  $payer
     * @return array{0: int, 1: float}
     */
    private static function prepaid(array $payer, Seat $seat, string $period): array
    {
        $cents = 0;
        $kept = 1.0;
        foreach (DB::table('invoices')->where(['owner_type' => $payer['type'], 'owner_id' => $payer['id']])->where('lines', 'like', '%advance_for%')->where('created_at', '>=', CarbonImmutable::parse($period.'-01')->subMonths(2))->get(['lines']) as $inv) {
            $lines = (array) json_decode((string) $inv->lines, true);
            $mine = array_filter($lines, fn ($l) => ($l['advance_for'] ?? null) === $period && (int) ($l['seat_id'] ?? 0) === $seat->id);
            if ($mine === []) {
                continue;
            }
            $cents += (int) array_sum(array_column($mine, 'amount_cents'));
            $base = array_sum(array_map(fn ($l) => (int) ($l['amount_cents'] ?? 0), array_filter($lines, fn ($l) => isset($l['seat_id']) && empty($l['annual']) && (int) ($l['group_id'] ?? 0) === $seat->group_id && (int) ($l['amount_cents'] ?? 0) > 0)));
            $off = -array_sum(array_map(fn ($l) => (int) ($l['amount_cents'] ?? 0), array_filter($lines, fn ($l) => ($l['type'] ?? null) === 'discount' && (int) ($l['group_id'] ?? 0) === $seat->group_id)));
            $kept = $base > 0 ? max(0.0, 1 - $off / $base) : 1.0;
        }

        return [$cents, $kept];
    }

    /** Whether the seat's team accepted at least one referral for this city in the month. */
    public static function hadAccepted(Seat $seat, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return DB::table('referrals')->where(['seat_id' => $seat->id, 'receiver_team_id' => $seat->primary_team_id])
            ->whereBetween('accepted_at', [$start->startOfDay(), $end->endOfDay()])->exists();
    }

    /** Whole days between the two moments that the seat's team was inactive for sending too few referrals. */
    public static function pausedDays(Seat $seat, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $events = DB::table('seat_events')->where('seat_id', $seat->id)->whereIn('event', ['referral_paused', 'referral_resumed', 'released'])->orderBy('id')->get(['event', 'created_at']);
        $days = 0;
        $since = null;
        $count = function (CarbonImmutable $a, CarbonImmutable $b) use ($from, $to): int {
            $a = $a->startOfDay()->max($from->startOfDay());
            $b = $b->startOfDay()->min($to->startOfDay()->addDay());

            return $b->gt($a) ? (int) $a->diffInDays($b) : 0;
        };
        foreach ($events as $e) {
            $at = CarbonImmutable::parse((string) $e->created_at);
            if ($e->event === 'referral_paused') {
                $since ??= $at;
            } elseif ($since !== null) {
                $days += $count($since, $at);
                $since = null;
            }
        }
        if ($since !== null && $seat->referral_paused_at !== null) {
            $days += $count($since, $to->addDay());
        }

        return $days;
    }

    private function failed(stdClass $inv, int $attempt, string $reason): string
    {
        $first = (int) $inv->attempts === 0 || $inv->status === 'open';
        $retry = isset(self::RETRY_DAYS[$attempt]) ? now()->addDays(self::RETRY_DAYS[$attempt]) : null;
        DB::table('invoices')->where('id', $inv->id)->update(['status' => 'failed', 'attempts' => max($attempt, (int) $inv->attempts), 'failure' => mb_substr($reason, 0, 255), 'next_retry_at' => $retry, 'updated_at' => now()]);
        if ($first) {
            foreach ($this->seatsOf($inv) as $seat) {
                $this->seats->paymentFailed($seat); // grace, then the agreed lifecycle
            }
        }
        // Three different invoices failing in 12 months: a new card is required before reactivation.
        if ($first) {
            $failedInvoices = DB::table('invoices')->where(['owner_type' => $inv->owner_type, 'owner_id' => $inv->owner_id])->whereNotNull('failure')->where('created_at', '>=', now()->subYear())->count();
            if ($failedInvoices >= 3) {
                DB::table('billing_customers')->where(['owner_type' => $inv->owner_type, 'owner_id' => $inv->owner_id])->update(['needs_new_card' => true]);
            }
        }
        if ($inv->owner_type === 'partner') {
            \App\Domains\Partners\PartnerBilling::failed((int) $inv->owner_id, (string) $inv->number, $reason, $retry);
        }
        foreach (BillingAccounts::contacts((string) $inv->owner_type, (int) $inv->owner_id) as $u) {
            $this->notifier->send($u, 'seat.payment', ['group' => 'Billing', 'headline' => "Payment failed for invoice {$inv->number}", 'body' => "{$reason} ".($retry ? 'We’ll try again on '.$retry->toFormattedDateString().', or pay now from the Billing page.' : 'Please update your card and pay from the Billing page.')], url('/app/billing'));
        }

        return 'failed';
    }

    private function needsAction(stdClass $inv, int $attempt): string
    {
        DB::table('invoices')->where('id', $inv->id)->update(['status' => 'action_required', 'attempts' => $attempt, 'updated_at' => now()]);
        if ($inv->owner_type === 'partner') {
            \App\Domains\Partners\PartnerBilling::needsAction((int) $inv->owner_id, (string) $inv->number);
        }
        foreach (BillingAccounts::contacts((string) $inv->owner_type, (int) $inv->owner_id) as $u) {
            $this->notifier->send($u, 'seat.payment', ['group' => 'Billing', 'headline' => "Your bank needs you to confirm invoice {$inv->number}", 'body' => 'Open the Billing page and press “Pay now” to confirm the payment with your bank.'], url('/app/billing'));
        }

        return 'action_required';
    }

    /** @return list<Seat> */
    private function seatsOf(stdClass $inv): array
    {
        $ids = array_column((array) json_decode((string) $inv->lines, true), 'seat_id');

        return array_values(Seat::query()->with(['group', 'primary.leader'])->whereIn('id', $ids)->get()->all());
    }

    private function pdf(int $invoiceId): void
    {
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        if ($inv === null) {
            return;
        }
        $owner = match ($inv->owner_type) {
            'company' => DB::table('companies')->where('id', $inv->owner_id)->value('name'),
            'partner' => DB::table('partners')->where('id', $inv->owner_id)->value('business_name'),
            default => DB::table('teams')->where('id', $inv->owner_id)->value('name'),
        };
        $path = 'invoices/'.$inv->number.'.pdf';
        Storage::disk('private')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice', ['inv' => $inv, 'owner' => (string) $owner, 'lines' => (array) json_decode((string) $inv->lines, true)])->output());
        DB::table('invoices')->where('id', $invoiceId)->update(['pdf_path' => $path]);
    }
}
