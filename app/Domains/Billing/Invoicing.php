<?php

declare(strict_types=1);

namespace App\Domains\Billing;

use App\Domains\Messaging\Notifier;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Payments\Stripe;
use App\Domains\Referrals\SharingReward;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;

/**
 * Monthly billing, in arrears, so the platform fee waiver can be applied: on the 1st, each payer gets one invoice for
 * the month just ended, with one line per seat charging the platform fee for the days it was billable (after its free
 * days, while not inactive) and not covered by the team's referrals or the small-group rule (SharingReward).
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
        // API sandbox seats (sample teams and sandbox twins, Sprint 44) are never billed.
        foreach (Seat::query()->with(['group.industry', 'primary'])->whereNotNull('primary_team_id')->whereHas('group', fn ($q) => $q->where('is_sandbox', false))->get() as $seat) {
            $payer = BillingAccounts::payerFor($seat);
            if ($payer === null) {
                continue;
            }
            $key = $payer['type'].':'.$payer['id'];
            $line = $this->line($seat, $start, $end, $payer);
            if ($line !== null) {
                $byPayer[$key][] = $line;
            }
            // Annual prepay: billed on this run, covering the 12 months from the start of the coming month.
            $coming = $end->addDay()->startOfDay();
            if ($seat->billing_cycle === 'annual' && ($seat->annual_paid_until === null || $seat->annual_paid_until->lt($coming))
                && ($seat->trial_ends_at === null || $seat->trial_ends_at->lte($coming->endOfMonth()))) {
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
        // Platform fees owed on referral fees received (only while collection is switched on).
        if (PricingRules::platformFeeCollectionOn()) {
            foreach (DB::table('referral_fees as f')->join('referrals as r', 'r.id', '=', 'f.referral_id')->where('f.platform_fee_status', 'owed')->whereNull('f.platform_invoice_id')->get(['f.*', 'r.client_name']) as $f) {
                $byPayer['team:'.$f->payee_team_id][] = ['type' => 'platform_fee', 'platform_fee_id' => (int) $f->id, 'days' => 0, 'free_reason' => null, 'amount_cents' => (int) $f->platform_fee_cents,
                    'description' => 'Platform fee on the $'.number_format($f->amount_cents / 100, 2)." referral fee for {$f->client_name}"];
            }
        }
        $made = 0;
        foreach ($byPayer as $key => $lines) {
            [$type, $id] = explode(':', $key);
            $made += $this->issue($type, (int) $id, $period, $lines) !== null ? 1 : 0;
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
        DB::table('referral_fees')->whereIn('id', array_filter(array_column($lines, 'platform_fee_id')))->update(['platform_invoice_id' => $invoiceId, 'platform_fee_status' => 'invoiced']);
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

    /**
     * A platform fee is charged as soon as it's owed (the referring team has its referral fee), on an invoice of its
     * own, to the referring team's card. A failed charge is retried like any invoice; left unpaid past the grace days
     * it locks the team (TeamLock) until paid. Does nothing while fee collection is off (it waits for the monthly run).
     */
    public function chargePlatformFee(int $feeId): ?int
    {
        $f = DB::table('referral_fees as f')->join('referrals as r', 'r.id', '=', 'f.referral_id')->where('f.id', $feeId)
            ->where('f.platform_fee_status', 'owed')->whereNull('f.platform_invoice_id')->first(['f.*', 'r.client_name']);
        if ($f === null || ! PricingRules::platformFeeCollectionOn() || (int) $f->platform_fee_cents <= 0) {
            return null;
        }
        $line = ['type' => 'platform_fee', 'platform_fee_id' => (int) $f->id, 'days' => 0, 'free_reason' => null, 'amount_cents' => (int) $f->platform_fee_cents,
            'description' => 'Platform fee on the $'.number_format($f->amount_cents / 100, 2).' referral fee for '.\App\Domains\Referrals\Referral::shorten((string) $f->client_name)];

        return $this->issue('team', (int) $f->payee_team_id, now()->format('Y-m'), [$line], 'fee:'.$f->id);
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
        DB::table('referral_fees')->where('platform_invoice_id', $invoiceId)->update(['platform_fee_status' => 'paid']);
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
     * One seat's line for a month: the platform fee for the days that weren't covered, after its free days and while
     * not inactive. A day is covered while the group is small, or (where sending waives the fee) when the team sent the
     * group's minimum of qualified referrals in the window ending that day. Annual plans pay a flat price instead.
     *
     * @param  array{type: string, id: int}  $payer
     * @return array<string, mixed>|null
     */
    private function line(Seat $seat, CarbonImmutable $start, CarbonImmutable $end, array $payer): ?array
    {
        if ($seat->annual_paid_until !== null && $seat->annual_paid_until->gte($end->startOfDay())) {
            return null; // covered by an annual plan
        }
        $from = $seat->trial_ends_at !== null && $seat->trial_ends_at->gt($start) ? CarbonImmutable::parse($seat->trial_ends_at)->startOfDay() : $start;
        $to = $seat->inactive_at !== null && $seat->inactive_at->lt($end) ? CarbonImmutable::parse($seat->inactive_at)->subDay()->endOfDay() : $end;
        if ($from->gt($end) || $to->lt($from)) {
            return null; // still in its free days, or inactive all month
        }
        $group = $seat->group;
        $s = SharingReward::settings($group);
        if ($s['free_join']) {
            return null; // a free group: no platform fee
        }
        $small = SharingReward::smallGroup($group);
        $teamId = (int) $seat->primary_team_id;
        $dates = ! $small && $teamId > 0 && SharingReward::on($group) && ! SharingReward::paused($teamId, (int) $group->id)
            ? SharingReward::qualifyingDates($teamId, (int) $group->id, $from->subDays($s['window_days'] - 1), $to) : [];
        $charged = 0;
        $covered = 0;
        for ($d = $from->startOfDay(); $d->lte($to); $d = $d->addDay()) {
            $small || SharingReward::coveredOn($dates, $d, $s['window_days'], $s['min_referrals']) ? $covered++ : $charged++;
        }
        $monthly = (float) ($seat->founding ? data_get($group->pricing, 'founding_price', $s['fee']) : $s['fee']);
        $label = "{$seat->territory_name} · {$group->name} · platform fee · ".$start->format('M Y');
        $why = $small ? "the group has fewer than {$s['small_group_teams']} teams" : 'your team sent '.($s['min_referrals'] === 1 ? 'a qualified referral' : "{$s['min_referrals']} qualified referrals")." in the last {$s['window_days']} days";

        return ['type' => 'seat', 'seat_id' => $seat->id, 'group_id' => $seat->group_id, 'days' => $charged, 'covered_days' => $covered,
            'description' => $label.($charged > 0 && $charged < $start->daysInMonth ? " ({$charged} days)" : ''),
            'amount_cents' => (int) round($monthly * 100 * $charged / $start->daysInMonth),
            'free_reason' => $charged === 0 ? "No fee: {$why}." : ($covered > 0 ? "No fee for {$covered} days: {$why}." : null)];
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
