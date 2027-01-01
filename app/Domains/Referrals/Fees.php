<?php

declare(strict_types=1);

namespace App\Domains\Referrals;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use App\Domains\Network\Seats\Models\Team;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * Referral fees, in open (Tier A) industries only. The referring team earns a percentage of the receiving team's
 * earnings from the referral (e.g. 30% of their commission), or a flat amount; the group owner sets the default and the
 * two teams can agree a different fee for one referral before signing. When a Won close is confirmed the fee is
 * calculated and a statement goes to both; the receiving team pays the referring team directly. Team to Team never
 * holds the referral money and never takes any share of it.
 */
final class Fees
{
    public function __construct(private readonly Notifier $notifier) {}

    /** @return array{type: string, value: int}|null value: basis points (percent) or cents (flat) */
    public static function groupDefault(Group $group): ?array
    {
        $f = data_get($group->rules, 'referral_fee');

        return $group->industry->tier === Tier::Open && is_array($f) && isset($f['type'], $f['value']) ? ['type' => (string) $f['type'], 'value' => (int) $f['value']] : null;
    }

    /**
     * The percentages a network allows for one referral, in basis points (default 5%–50%).
     *
     * @return array{min: int, max: int}
     */
    public static function range(Group $group): array
    {
        $r = data_get($group->rules, 'fee_range');

        return ['min' => (int) (data_get($r, 'min') ?? 500), 'max' => (int) (data_get($r, 'max') ?? 5000)];
    }

    /** A percentage fee (basis points) must sit inside the network's range. */
    public static function mustBeInRange(Group $group, string $type, int $value, string $field = 'value'): void
    {
        $r = self::range($group);
        if ($type === 'percent' && ($value < $r['min'] || $value > $r['max'])) {
            throw ValidationException::withMessages([$field => 'This network allows referral fees from '.self::pct($r['min']).' to '.self::pct($r['max']).'.']);
        }
    }

    /** 2500 → "25%", 2250 → "22.5%". */
    public static function pct(int $basisPoints): string
    {
        return rtrim(rtrim(number_format($basisPoints / 100, 2), '0'), '.').'%';
    }

    /** @return array{type: string, value: int}|null */
    public static function forReferral(Referral $ref): ?array
    {
        // Website requests aren't referrals between members: there is no member to pay.
        if ($ref->group->industry->tier !== Tier::Open || $ref->source === 'consumer') {
            return null;
        }
        // Cross-industry: a fee only when both industries allow fees.
        if ($ref->introduced_from_group_id !== null && ! Introductions::feeAllowed(Introductions::fromIndustry($ref), $ref->group->industry)) {
            return null;
        }

        return $ref->fee_type !== null ? ['type' => $ref->fee_type, 'value' => (int) $ref->fee_value] : self::groupDefault($ref->group);
    }

    /**
     * The fee in plain words. In the agreement ($legal) it names the parties and says gross earnings, so there's
     * no doubt what the percentage applies to; on screens it says "the receiving team's earnings".
     *
     * @param  array{type: string, value: int}|null  $fee
     */
    public static function describe(?array $fee, bool $legal = false): string
    {
        if ($legal && ($fee['type'] ?? null) === 'percent') {
            return rtrim(rtrim(number_format($fee['value'] / 100, 2), '0'), '.').'% of the gross earnings the receiving party receives from this referral (for example, its commission)';
        }

        return match ($fee['type'] ?? null) {
            'percent' => rtrim(rtrim(number_format($fee['value'] / 100, 2), '0'), '.').'% of the receiving team’s earnings from this referral',
            'flat' => '$'.number_format($fee['value'] / 100, 2).' per referral that closes',
            default => 'as agreed between the parties',
        };
    }

    public function setGroupDefault(Group $group, User $user, ?string $type, ?float $value, int $dueDays, ?float $minPct = null, ?float $maxPct = null): void
    {
        if ($group->industry->tier !== Tier::Open) {
            throw ValidationException::withMessages(['type' => 'Referral fees aren’t allowed in this industry.']);
        }
        $range = self::range($group);
        if ($minPct !== null || $maxPct !== null) {
            $range = ['min' => self::units('percent', (float) ($minPct ?? $range['min'] / 100)), 'max' => self::units('percent', (float) ($maxPct ?? $range['max'] / 100))];
            if ($range['min'] >= $range['max']) {
                throw ValidationException::withMessages(['min' => 'The lowest fee must be below the highest.']);
            }
        }
        $fee = $type === null ? null : ['type' => $type, 'value' => self::units($type, (float) $value)];
        if ($fee !== null && $fee['type'] === 'percent' && ($fee['value'] < $range['min'] || $fee['value'] > $range['max'])) {
            throw ValidationException::withMessages(['value' => 'The default must be inside the range ('.self::pct($range['min']).' to '.self::pct($range['max']).').']);
        }
        $group->forceFill(['rules' => [...$group->rules, 'referral_fee' => $fee, 'fee_due_days' => $dueDays, 'fee_terms' => self::describe($fee), 'fee_range' => $range]])->save();
        activity('group')->causedBy($user)->performedOn($group)->event('fee-default')->withProperties(['fee' => $fee, 'due_days' => $dueDays, 'range' => $range])->log('Set the referral fee for '.$group->name.': '.self::describe($fee));
    }

    /**
     * Either team proposes a different fee for this referral, inside the network's range, until the receiving team has
     * accepted (and so signed). The other team is told in the app and by email.
     */
    public function propose(Referral $ref, User $user, string $type, float $value, ?string $note = null): void
    {
        $team = $this->side($ref, $user);
        $this->mustBeBeforeSigning($ref);
        $units = self::units($type, $value);
        self::mustBeInRange($ref->group, $type, $units);
        $current = self::forReferral($ref);
        if ($current !== null && $current['type'] === $type && $current['value'] === $units) {
            throw ValidationException::withMessages(['value' => 'That’s already the fee on this referral.']);
        }
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim(strip_tags($note)), 0, 500) : null;
        $ref->forceFill(['fee_proposal' => ['type' => $type, 'value' => $units, 'by' => $team->id, 'by_name' => $user->name, 'note' => $note, 'at' => now()->toIso8601String()]])->save();
        ReferralEvents::record($ref, 'fee_proposed', $team->id, $user->id, ['fee' => self::describe(['type' => $type, 'value' => $units]), 'note' => $note]);
        Events\ReferralChanged::dispatch($ref, 'referral');
        $other = $team->id === $ref->sender_team_id ? $ref->receiver : $ref->sender;
        if ($other !== null) {
            $this->notifier->send($other->leader, 'referral.message', ['headline' => "{$user->name} proposed ".self::describe(['type' => $type, 'value' => $units])." for {$ref->client_name}", 'body' => 'Accept it, counter, or keep the current fee, before the referral is accepted.'], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
            Mail::to($other->leader->email)->queue(new FeeProposalMail($this->mailData($ref, $team, $other, $user->name, $current, ['type' => $type, 'value' => $units], $note, 'proposed')));
        }
    }

    /**
     * Accept the other team's proposal. The agreement is rewritten at the new fee; in real estate the referring agent's
     * signature carries over, because they either proposed this fee or are accepting it now.
     */
    public function acceptProposal(Referral $ref, User $user): void
    {
        $team = $this->side($ref, $user);
        $p = $ref->fee_proposal;
        abort_unless(is_array($p) && (int) $p['by'] !== $team->id, 422, 'There is no proposal from the other team to accept.');
        $this->mustBeBeforeSigning($ref);
        $before = self::forReferral($ref);
        $ref->forceFill(['fee_type' => $p['type'], 'fee_value' => (int) $p['value'], 'fee_proposal' => null])->save();
        $fee = self::forReferral($ref);
        ReferralEvents::record($ref, 'fee_agreed', $team->id, $user->id, ['fee' => self::describe($fee)]);
        if (BrokerAgreements::applies($ref->group)) {
            app(BrokerAgreements::class)->feeChanged($ref);
        } else {
            app(ReferralAgreements::class)->regenerate($ref);
        }
        Events\ReferralChanged::dispatch($ref, 'agreement');
        $other = $team->id === $ref->sender_team_id ? $ref->receiver : $ref->sender;
        if ($other !== null) {
            $this->notifier->send($other->leader, 'referral.message', ['headline' => "{$user->name} accepted ".self::describe($fee)." for {$ref->client_name}", 'body' => 'The agreement now states this fee.'], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
            Mail::to($other->leader->email)->queue(new FeeProposalMail($this->mailData($ref, $team, $other, $user->name, $before, $fee, null, 'agreed')));
        }
    }

    /** Keep the current fee: the other team's proposal is turned down (they're told). */
    public function declineProposal(Referral $ref, User $user): void
    {
        $team = $this->side($ref, $user);
        $p = $ref->fee_proposal;
        abort_unless(is_array($p) && (int) $p['by'] !== $team->id, 422, 'There is no proposal from the other team to answer.');
        $ref->forceFill(['fee_proposal' => null])->save();
        ReferralEvents::record($ref, 'fee_kept', $team->id, $user->id, ['fee' => self::describe(self::forReferral($ref))]);
        Events\ReferralChanged::dispatch($ref, 'referral');
        $other = $team->id === $ref->sender_team_id ? $ref->receiver : $ref->sender;
        if ($other !== null) {
            $this->notifier->send($other->leader, 'referral.message', ['headline' => "{$user->name} kept ".self::describe(self::forReferral($ref))." for {$ref->client_name}", 'body' => 'Your proposal wasn’t accepted. You can still message them or accept at the current fee.'], url('/app/referrals/'.$ref->ulid), $ref->group->industry, $ref->group_id);
        }
    }

    /**
     * @param  array{type: string, value: int}|null  $from
     * @param  array{type: string, value: int}|null  $toFee
     * @return array<string, mixed>
     */
    private function mailData(Referral $ref, Team $by, Team $to, string $byName, ?array $from, ?array $toFee, ?string $note, string $kind): array
    {
        $ref->loadMissing(['seat', 'group']);
        $example = 2500000; // a $25,000 commission, in cents
        $amount = fn (?array $f): ?int => $f !== null && $f['type'] === 'percent' ? (int) round($example * $f['value'] / 10000) : ($f['value'] ?? null);

        return ['kind' => $kind, 'client' => $ref->shortClientName(), 'city' => (string) $ref->seat->territory_name, 'byName' => $byName, 'byTeam' => $by->name, 'toTeam' => $to->name,
            'from' => $from !== null ? self::label($from) : null, 'to' => $toFee !== null ? self::label($toFee) : '', 'fromAmount' => $amount($from), 'toAmount' => $amount($toFee),
            'percent' => ($toFee['type'] ?? null) === 'percent', 'note' => $note, 'url' => url('/app/referrals/'.$ref->ulid),
            'hoursLeft' => max(0, (int) now()->diffInHours($ref->respond_by, false))];
    }

    /**
     * "25%" or "$1,500".
     *
     * @param  array{type: string, value: int}  $fee
     */
    public static function label(array $fee): string
    {
        return $fee['type'] === 'percent' ? self::pct($fee['value']) : '$'.number_format($fee['value'] / 100);
    }

    /** When a Won close is confirmed: calculate the fee and send a statement to both teams. */
    public function create(Referral $ref): void
    {
        $ref->loadMissing(['group.industry', 'sender.leader', 'receiver.leader', 'seat']);
        $fee = self::forReferral($ref);
        if ($fee === null || $ref->receiver === null || DB::table('referral_fees')->where('referral_id', $ref->id)->exists()) {
            return;
        }
        // Percentage fees are based on the receiving team's earnings from the referral (never the sale or job price).
        $amount = $fee['type'] === 'flat' ? $fee['value'] : (int) round(($ref->earnings_cents ?? 0) * $fee['value'] / 10000);
        if ($amount <= 0) {
            return;
        }
        $id = DB::table('referral_fees')->insertGetId([
            'referral_id' => $ref->id, 'payer_team_id' => $ref->receiver->id, 'payee_team_id' => $ref->sender_team_id, 'type' => $fee['type'], 'rate' => $fee['value'],
            'basis_cents' => $fee['type'] === 'percent' ? $ref->earnings_cents : null, 'amount_cents' => $amount,
            'platform_fee_cents' => 0, 'platform_fee_status' => 'none', 'due_on' => now()->addDays((int) data_get($ref->group->rules, 'fee_due_days', 10))->toDateString(),
            'status' => 'due', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row = $this->fee((int) $id);
        $brokers = self::brokers($ref);
        $path = 'fees/'.$ref->ulid.'.pdf';
        Storage::disk('private')->put($path, \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.fee-statement', ['ref' => $ref, 'fee' => $row, 'terms' => self::describe($fee), 'brokers' => $brokers])->output());
        DB::table('referral_fees')->where('id', $id)->update(['statement_path' => $path]);
        // The statement by email to both team owners and, in real estate, both brokers (fees go brokerage to brokerage).
        foreach (self::statementRecipients($ref, $brokers) as [$email, $name, $side]) {
            Mail::to($email)->queue(new FeeStatementMail($name, $side, $ref->sender->name, (string) $ref->receiver->name, $ref->shortClientName(), (int) $amount, (string) $row->due_on,
                $path, $brokers, $side === 'broker' ? url('/broker/office?tab=fees') : url('/app/earnings')));
        }
        $money = '$'.number_format($amount / 100, 2);
        $this->notifier->send($ref->receiver->leader, 'referral.message', ['headline' => "Referral fee due: {$money} to {$ref->sender->name}", 'body' => "For {$ref->client_name} ({$this->due($row)}). Pay them directly, then mark it paid on the Earnings page."], url('/app/earnings'), $ref->group->industry, $ref->group_id);
        $this->notifier->send($ref->sender->leader, 'referral.message', ['headline' => "Referral fee: {$money} from {$ref->receiver->name}", 'body' => "For {$ref->client_name} ({$this->due($row)}). The statement is on the Earnings page."], url('/app/earnings'), $ref->group->industry, $ref->group_id);
        app(Tax\TaxForms::class)->ask($ref, 'fee'); // no W-9 yet: ask again now the fee is due
    }

    public function markPaid(int $feeId, User $user, ?string $reference): void
    {
        $fee = $this->fee($feeId);
        abort_unless($this->canAct($user, (int) $fee->payer_team_id) && $fee->status === 'due', 403);
        DB::table('referral_fees')->where('id', $feeId)->update(['status' => 'paid', 'paid_at' => now(), 'paid_reference' => $reference, 'updated_at' => now()]);
        $payee = Team::query()->with('leader')->findOrFail((int) $fee->payee_team_id);
        $this->notifier->send($payee->leader, 'referral.message', ['headline' => 'A referral fee was marked paid', 'body' => '$'.number_format($fee->amount_cents / 100, 2).($reference ? " (reference {$reference})" : '').'. Please confirm when you’ve received it.'], url('/app/earnings'));
    }

    public function markReceived(int $feeId, User $user): void
    {
        $fee = $this->fee($feeId);
        abort_unless($this->canAct($user, (int) $fee->payee_team_id) && in_array($fee->status, ['due', 'paid'], true), 403);
        $this->received($fee);
    }

    /** The referring team has its money. */
    private function received(stdClass $fee): void
    {
        DB::table('referral_fees')->where('id', $fee->id)->update(['status' => 'received', 'received_at' => now(), 'updated_at' => now()]);
    }

    /** Days after the paying team marks a fee paid before it counts as received, unless the referring team disputes it. */
    public const AUTO_RECEIVED_DAYS = 14;

    /** Daily: a reminder on the due date and another a week later (once each); fees marked paid long ago count as received. */
    public function remind(): void
    {
        // Marked paid 14 days ago and the referring team hasn't confirmed or disputed it: treat it as received.
        foreach (DB::table('referral_fees')->where('status', 'paid')->where('paid_at', '<=', now()->subDays(self::AUTO_RECEIVED_DAYS))->get() as $fee) {
            $this->received($fee);
            $payee = Team::query()->with('leader')->find((int) $fee->payee_team_id);
            if ($payee !== null) {
                $this->notifier->send($payee->leader, 'referral.message', ['headline' => 'A referral fee was marked received', 'body' => 'It was marked paid '.self::AUTO_RECEIVED_DAYS.' days ago and you didn’t report a problem, so it now counts as received.'], url('/app/earnings'));
            }
        }
        foreach (DB::table('referral_fees')->where('status', 'due')->where('due_on', '<=', now()->toDateString())->get() as $fee) {
            $late = (int) now()->parse((string) $fee->due_on)->startOfDay()->diffInDays(now()->startOfDay());
            // The furthest step reached that hasn't been sent (a missed day never sends two at once).
            $step = collect(self::REMINDER_DAYS)->filter(fn ($d) => $late >= $d)->keys()->last();
            if ($step === null || DB::table('referral_reminders')->insertOrIgnore(['referral_id' => $fee->referral_id, 'kind' => $step, 'cycle' => 'fee', 'sent_at' => now()]) !== 1) {
                continue;
            }
            $this->remindStep($fee, (string) $step, $late);
        }
    }

    /** Reminder steps for an unpaid fee, in days after the due date. */
    public const REMINDER_DAYS = ['fee_due' => 0, 'fee_overdue' => 7, 'fee_overdue_14' => 14, 'fee_overdue_30' => 30];

    private function remindStep(stdClass $fee, string $step, int $late): void
    {
        $ref = Referral::query()->with(['group.industry', 'group.owners', 'sender.leader', 'receiver.leader'])->find((int) $fee->referral_id);
        $payer = Team::query()->with('leader')->find((int) $fee->payer_team_id);
        $payee = Team::query()->with('leader')->find((int) $fee->payee_team_id);
        if ($ref === null || $payer === null || $payee === null) {
            return;
        }
        $money = '$'.number_format($fee->amount_cents / 100, 2);
        $brokers = self::brokers($ref);
        $headline = match ($step) {
            'fee_due' => "Due today: referral fee of {$money}",
            'fee_overdue' => "Overdue: referral fee of {$money}",
            default => "{$late} days overdue: referral fee of {$money}",
        };
        $this->notifier->send($payer->leader, 'referral.message', ['headline' => $headline, 'body' => "To {$payee->name}, for {$ref->shortClientName()}. "
            .($brokers !== null ? "Your brokerage pays {$brokers['payee']} directly" : 'Pay the referring team directly').', then mark it paid on the Earnings page.'], url('/app/earnings'), $ref->group->industry, $ref->group_id);
        if ($step === 'fee_due' || $step === 'fee_overdue') {
            return;
        }
        // From 14 days late: the paying broker is emailed, and the referring team is told it can raise a dispute.
        if ($brokers !== null) {
            self::mailBroker($brokers['payerEmail'], $brokers['payerBroker'], "{$late} days overdue: referral fee of {$money} to {$brokers['payee']}",
                ["{$brokers['payer']} owes {$brokers['payee']} a referral fee of {$money} for {$ref->shortClientName()} ({$payer->name}), due ".now()->parse((string) $fee->due_on)->toFormattedDateString().'.',
                    'Please pay it brokerage to brokerage and mark it paid in your broker office.'], 'Open your broker office', url('/broker/office?tab=fees'));
        }
        $this->notifier->send($payee->leader, 'referral.message', ['headline' => "Still unpaid: {$money} from {$payer->name}", 'body' => "The referral fee for {$ref->shortClientName()} is {$late} days overdue. We’ve reminded them"
            .($brokers !== null ? ' and their broker' : '').'. If there’s a problem, you can raise a dispute on the Earnings page.'], url('/app/earnings'), $ref->group->industry, $ref->group_id);
        if ($step === 'fee_overdue_30') {
            // 30 days: the network owners are told too, and the referring broker.
            foreach ($ref->group->owners as $owner) {
                $this->notifier->send($owner, 'referral.message', ['headline' => "A referral fee is {$late} days overdue", 'body' => "{$payer->name} owes {$payee->name} {$money} for a referral in {$ref->group->name}."], url('/app/groups/'.$ref->group->slug), $ref->group->industry, $ref->group_id);
            }
            if ($brokers !== null) {
                self::mailBroker($brokers['payeeEmail'], $brokers['payeeBroker'], "{$late} days overdue: referral fee of {$money} from {$brokers['payer']}",
                    ["{$brokers['payer']} hasn’t paid the referral fee of {$money} owed to {$brokers['payee']} for {$ref->shortClientName()} ({$payee->name}). We’ve reminded them and their broker.",
                        'You can raise a dispute from your team’s Earnings page if needed.'], 'Open your broker office', url('/broker/office?tab=fees'));
            }
        }
    }

    /**
     * Real estate: the two brokerages a referral's fee is paid between (from its signed agreement), or null elsewhere.
     *
     * @return array{payer: string, payerBroker: string, payerEmail: string, payee: string, payeeBroker: string, payeeEmail: string}|null
     */
    public static function brokers(Referral $ref): ?array
    {
        $a = DB::table('referral_agreements')->where(['referral_id' => $ref->id, 'flow' => 'broker'])->first();
        if ($a === null || (string) $a->receiving_broker_email === '' || (string) $a->sending_broker_email === '') {
            return null;
        }

        return ['payer' => (string) $a->receiving_broker_brokerage, 'payerBroker' => (string) $a->receiving_broker_name, 'payerEmail' => (string) $a->receiving_broker_email,
            'payee' => (string) $a->sending_broker_brokerage, 'payeeBroker' => (string) $a->sending_broker_name, 'payeeEmail' => (string) $a->sending_broker_email];
    }

    /**
     * @param  array{payer: string, payerBroker: string, payerEmail: string, payee: string, payeeBroker: string, payeeEmail: string}|null  $brokers
     * @return list<array{0: string, 1: string, 2: string}> email, name, side (payer, payee or broker)
     */
    private static function statementRecipients(Referral $ref, ?array $brokers): array
    {
        $out = [];
        if ($ref->receiver?->leader !== null) {
            $out[] = [(string) $ref->receiver->leader->email, $ref->receiver->leader->name, 'payer'];
        }
        $out[] = [(string) $ref->sender->leader->email, $ref->sender->leader->name, 'payee'];
        if ($brokers !== null) {
            $out[] = [$brokers['payerEmail'], $brokers['payerBroker'], 'broker'];
            $out[] = [$brokers['payeeEmail'], $brokers['payeeBroker'], 'broker'];
        }

        return array_values(array_filter(collect($out)->unique(fn ($r) => strtolower($r[0]))->values()->all(), fn ($r) => $r[0] !== '' && ! str_ends_with(strtolower($r[0]), '.invalid')));
    }

    /** @param  list<string>  $lines */
    private static function mailBroker(string $email, string $name, string $heading, array $lines, string $button, string $link): void
    {
        if ($email === '' || str_ends_with(strtolower($email), '.invalid')) {
            return;
        }
        Mail::to($email)->queue(new \App\Domains\Network\Brokers\BrokerNoticeMail($heading, $name, $lines, $button, $link));
    }

    /** CSV for the team's accountant: fees paid and received in a month. */
    public static function csv(Team $team, string $month): string
    {
        $rows = DB::table('referral_fees as f')->join('referrals as r', 'r.id', '=', 'f.referral_id')->join('teams as p', 'p.id', '=', 'f.payer_team_id')->join('teams as q', 'q.id', '=', 'f.payee_team_id')
            ->where(fn ($w) => $w->where('f.payer_team_id', $team->id)->orWhere('f.payee_team_id', $team->id))->where('f.created_at', 'like', $month.'%')->orderBy('f.created_at')
            ->get(['f.*', 'r.ulid', 'r.client_name', 'p.name as payer', 'q.name as payee']);
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, ['Date', 'Reference', 'Client', 'Direction', 'Other team', 'Receiving team earnings', 'Referral fee', 'Due', 'Status', 'Paid on', 'Payment reference'], escape: '\\');
        foreach ($rows as $r) {
            $in = (int) $r->payee_team_id === $team->id;
            fputcsv($out, [substr((string) $r->created_at, 0, 10), $r->ulid, $r->client_name, $in ? 'Receivable' : 'Payable', $in ? $r->payer : $r->payee,
                $r->basis_cents !== null ? number_format($r->basis_cents / 100, 2, '.', '') : '', number_format($r->amount_cents / 100, 2, '.', ''),
                $r->due_on, $r->status, substr((string) $r->paid_at, 0, 10), $r->paid_reference], escape: '\\');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    public static function units(string $type, float $value): int
    {
        if ($type === 'percent' && ($value <= 0 || $value > 90)) {
            throw ValidationException::withMessages(['value' => 'A percentage between 0 and 90.']);
        }
        if ($type === 'flat' && ($value <= 0 || $value > 1000000)) {
            throw ValidationException::withMessages(['value' => 'An amount between $1 and $1,000,000.']);
        }

        return (int) round($value * 100); // basis points for percent, cents for flat
    }

    private function mustBeBeforeSigning(Referral $ref): void
    {
        if ($ref->group->industry->tier !== Tier::Open) {
            throw ValidationException::withMessages(['value' => 'Referral fees aren’t allowed in this industry.']);
        }
        $a = DB::table('referral_agreements')->where('referral_id', $ref->id)->first();
        // Real estate: the referring agent signs when sending, so the fee stays open until the receiving team accepts.
        $broker = $a !== null && ($a->flow ?? null) === 'broker';
        $locked = $a !== null && ($a->receiver_signed_at !== null || $a->status === 'signed' || (! $broker && $a->sender_signed_at !== null));
        if ($locked || ($broker && $ref->status !== 'sent')) {
            throw ValidationException::withMessages(['value' => 'The agreement has been signed, so the fee can’t change.']);
        }
    }

    private function side(Referral $ref, User $user): Team
    {
        $ref->loadMissing(['group.industry', 'sender.leader', 'receiver.leader']);
        $team = Team::of($user);
        abort_unless($team !== null && in_array($team->id, [$ref->sender_team_id, $ref->receiver_team_id], true) && in_array($team->roleOf($user), ['leader', 'assistant'], true), 403);

        return $team;
    }

    /** The team's owner or an assistant, or (real estate) the broker of the team's brokerage. */
    private function canAct(User $user, int $teamId): bool
    {
        if ($this->onTeam($user, $teamId)) {
            return true;
        }
        $b = \App\Domains\Network\Brokers\Brokerages::forUser($user);
        $team = Team::query()->find($teamId);

        return $b !== null && $team !== null && (int) (\App\Domains\Network\Brokers\Brokers::current($team)->brokerage_id ?? 0) === (int) $b->id;
    }

    private function onTeam(User $user, int $teamId): bool
    {
        $team = Team::of($user);

        return $team !== null && $team->id === $teamId && in_array($team->roleOf($user), ['leader', 'assistant'], true);
    }

    private function fee(int $id): stdClass
    {
        $f = DB::table('referral_fees')->where('id', $id)->first();
        abort_if($f === null, 404);

        return $f;
    }

    private function due(stdClass $fee): string
    {
        return 'due '.now()->parse((string) $fee->due_on)->toFormattedDateString();
    }
}
