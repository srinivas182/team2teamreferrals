<?php

declare(strict_types=1);

namespace App\Domains\Referrals\Tax;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Brokers\Brokerages;
use App\Domains\Network\Brokers\BrokerNoticeMail;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Fees;
use App\Domains\Referrals\Referral;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * W-9s for whoever is paid a referral fee, so the paying side can file a 1099-NEC when it has to.
 *
 * Who gives the W-9: in real estate the referring brokerage (fees are paid brokerage to brokerage, so its EIN, or its
 * owner's SSN for a sole proprietor); in other industries the referring team (its business EIN, or the owner's SSN).
 * It can be filled in here (a substitute Form W-9, signed electronically under the IRS certification) or uploaded as
 * a PDF. The TIN is encrypted and only its last four digits are shown; the PDF is stored encrypted. The owner and the
 * teams and brokers who pay it fees can open it, and every opening is logged. Team to Team never pays the fees and
 * files nothing itself.
 */
final class TaxForms
{
    public const CLASSES = ['individual' => 'Individual / sole proprietor', 'c_corp' => 'C corporation', 's_corp' => 'S corporation', 'partnership' => 'Partnership',
        'trust' => 'Trust / estate', 'llc_c' => 'LLC taxed as a C corporation', 'llc_s' => 'LLC taxed as an S corporation', 'llc_p' => 'LLC taxed as a partnership', 'other' => 'Other'];

    public function __construct(private readonly Notifier $notifier) {}

    /** The 1099-NEC reporting threshold for payments made in a year: $600 up to 2025, $2,000 for 2026 (indexed for inflation after that). */
    public static function thresholdCents(int $year): int
    {
        return $year <= 2025 ? 60000 : 200000;
    }

    public static function thresholdNote(int $year): string
    {
        $t = '$'.number_format(self::thresholdCents($year) / 100);

        return $year <= 2026 ? "For payments made in {$year}, a 1099-NEC is generally needed when you paid one payee {$t} or more."
            : "For {$year} the 1099-NEC threshold is {$t}, adjusted for inflation: check the current IRS figure.";
    }

    /**
     * Who gives the W-9 for fees paid to this team on this referral: its brokerage in real estate, else the team.
     *
     * @return array{type: string, id: int, name: string}
     */
    public static function payeeOf(Referral $ref): array
    {
        $ref->loadMissing('sender');
        if (Fees::brokers($ref) !== null && ($b = Brokerages::forTeam($ref->sender)) !== null) {
            return ['type' => 'brokerage', 'id' => (int) $b->id, 'name' => (string) $b->name];
        }

        return ['type' => 'team', 'id' => (int) $ref->sender_team_id, 'name' => (string) $ref->sender->name];
    }

    public static function current(string $type, int $id): ?stdClass
    {
        return DB::table('tax_forms')->where(['owner_type' => $type, 'owner_id' => $id, 'status' => 'active'])->latest('id')->first();
    }

    /** @return array{id: int, legalName: string, businessName: ?string, tinType: ?string, tin: ?string, source: string, signedName: ?string, date: string}|null */
    public static function summary(?stdClass $f): ?array
    {
        return $f === null ? null : ['id' => (int) $f->id, 'legalName' => (string) $f->legal_name, 'businessName' => $f->business_name, 'tinType' => $f->tin_type,
            'tin' => self::masked($f), 'source' => (string) $f->source, 'signedName' => $f->signed_name, 'date' => \Carbon\CarbonImmutable::parse((string) $f->created_at)->toFormattedDateString()];
    }

    public static function masked(stdClass $f): ?string
    {
        return match ($f->tin_type) {
            'ssn' => '***-**-'.$f->tin_last4,
            'ein' => '**-***'.$f->tin_last4,
            default => null,
        };
    }

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'legal_name' => ['required', 'string', 'max:160'],
            'business_name' => ['nullable', 'string', 'max:160'],
            'tax_class' => ['required', 'in:'.implode(',', array_keys(self::CLASSES))],
            'tin_type' => ['required', 'in:ssn,ein'],
            'tin' => ['required', 'string', 'regex:/^\d{3}-?\d{2}-?\d{4}$|^\d{2}-?\d{7}$/'],
            'address' => ['required', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'size:2'],
            'zip' => ['required', 'string', 'regex:/^\d{5}(-\d{4})?$/'],
            'backup_withholding' => ['sometimes', 'boolean'],
            'signed_name' => ['required', 'string', 'max:160'],
            'certify' => ['accepted'],
        ];
    }

    /**
     * A substitute W-9 filled in and signed here.
     *
     * @param  array<string, mixed>  $d  validated by rules()
     */
    public function fill(string $type, int $id, array $d, User $by, string $ip): stdClass
    {
        $tin = preg_replace('/\D/', '', (string) $d['tin']) ?? '';
        if (strlen($tin) !== 9 || preg_match('/^(\d)\1{8}$/', $tin) === 1) {
            throw ValidationException::withMessages(['tin' => 'Enter the 9-digit '.($d['tin_type'] === 'ssn' ? 'SSN' : 'EIN').'.']);
        }
        $row = ['legal_name' => trim((string) $d['legal_name']), 'business_name' => ($d['business_name'] ?? null) ?: null, 'tax_class' => (string) $d['tax_class'],
            'tin_type' => (string) $d['tin_type'], 'tin_last4' => substr($tin, -4), 'address' => (string) $d['address'], 'city' => (string) $d['city'],
            'state' => strtoupper((string) $d['state']), 'zip' => (string) $d['zip'], 'backup_withholding' => (bool) ($d['backup_withholding'] ?? false),
            'signed_name' => trim((string) $d['signed_name']), 'signed_at' => now(), 'signed_ip' => $ip];
        $formatted = $row['tin_type'] === 'ssn' ? substr($tin, 0, 3).'-'.substr($tin, 3, 2).'-'.substr($tin, 5) : substr($tin, 0, 2).'-'.substr($tin, 2);
        $pdf = Pdf::loadView('pdf.w9', ['f' => (object) $row, 'tin' => $formatted, 'classes' => self::CLASSES])->setPaper('letter')->output();

        return $this->save($type, $id, [...$row, 'tin' => Crypt::encryptString($tin)], $pdf, 'form', $by);
    }

    /** A W-9 the owner already has, uploaded as a PDF. */
    public function upload(string $type, int $id, string $legalName, UploadedFile $file, User $by): stdClass
    {
        return $this->save($type, $id, ['legal_name' => trim($legalName)], (string) file_get_contents((string) $file->getRealPath()), 'upload', $by);
    }

    /** @param  array<string, mixed>  $row */
    private function save(string $type, int $id, array $row, string $pdf, string $source, User $by): stdClass
    {
        $path = 'tax-forms/'.$type.'-'.$id.'/'.Str::ulid().'.pdf.enc';
        Storage::disk('private')->put($path, Crypt::encryptString($pdf));
        $newId = DB::transaction(function () use ($type, $id, $row, $path, $source, $by): int {
            DB::table('tax_forms')->where(['owner_type' => $type, 'owner_id' => $id, 'status' => 'active'])->update(['status' => 'replaced', 'updated_at' => now()]);

            return (int) DB::table('tax_forms')->insertGetId([...$row, 'owner_type' => $type, 'owner_id' => $id, 'file_path' => $path, 'source' => $source,
                'status' => 'active', 'created_by' => $by->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        activity('tax')->causedBy($by)->event('w9-saved')->withProperties(['owner_type' => $type, 'owner_id' => $id, 'source' => $source])->log('Saved a W-9');

        return DB::table('tax_forms')->where('id', $newId)->firstOrFail();
    }

    /** The PDF bytes, after checking the user may see it (logged). */
    public function open(int $formId, User $user): stdClass
    {
        $f = DB::table('tax_forms')->where('id', $formId)->first();
        abort_if($f === null || ! $this->canView($user, $f), 404);
        activity('tax')->causedBy($user)->event('w9-opened')->withProperties(['form' => $formId, 'owner_type' => $f->owner_type, 'owner_id' => $f->owner_id])->log('Opened a W-9');
        $f->bytes = Crypt::decryptString((string) Storage::disk('private')->get((string) $f->file_path));

        return $f;
    }

    /** The owner (its team's leader or assistant, or its broker and the brokerage's team owners), or a side that pays it fees. */
    public function canView(User $user, stdClass $f): bool
    {
        $mine = self::ownersFor($user);
        if (in_array($f->owner_type.':'.$f->owner_id, $mine, true)) {
            return true;
        }
        // The paying side: a fee from one of the user's teams (or their brokerage's teams) to this owner.
        $payerTeams = self::teamsFor($user);
        if ($payerTeams === []) {
            return false;
        }
        foreach (DB::table('referral_fees')->whereIn('payer_team_id', $payerTeams)->pluck('referral_id') as $refId) {
            $ref = Referral::query()->find((int) $refId);
            if ($ref === null) {
                continue;
            }
            $p = self::payeeOf($ref);
            if ($p['type'] === $f->owner_type && $p['id'] === (int) $f->owner_id) {
                return true;
            }
        }

        return false;
    }

    /**
     * The W-9 owners a user acts for: their team (as leader or assistant), their team's brokerage, and their own brokerage (as broker).
     *
     * @return list<string> "type:id"
     */
    public static function ownersFor(User $user): array
    {
        $out = [];
        $team = Team::of($user);
        if ($team !== null && in_array($team->roleOf($user), ['leader', 'assistant'], true)) {
            $out[] = 'team:'.$team->id;
            if (($b = Brokerages::forTeam($team)) !== null) {
                $out[] = 'brokerage:'.$b->id;
            }
        }
        if (($b = Brokerages::forUser($user)) !== null) {
            $out[] = 'brokerage:'.$b->id;
        }

        return array_values(array_unique($out));
    }

    /** @return list<int> teams whose fees the user handles: their own (leader or assistant), or their brokerage's as broker */
    private static function teamsFor(User $user): array
    {
        $ids = [];
        $team = Team::of($user);
        if ($team !== null && in_array($team->roleOf($user), ['leader', 'assistant'], true)) {
            $ids[] = (int) $team->id;
        }
        if (($b = Brokerages::forUser($user)) !== null) {
            $ids = [...$ids, ...Brokerages::teamRows((int) $b->id)->pluck('team_id')->map(fn ($v) => (int) $v)->all()];
        }

        return array_values(array_unique($ids));
    }

    /**
     * Ask the side to be paid for its W-9 ahead of time: when a referral with a fee is accepted, and again when the fee
     * is due. At most once a week per payee, and never once a W-9 is on file.
     */
    public function ask(Referral $ref, string $when): void
    {
        $ref->loadMissing(['sender.leader', 'receiver', 'group.industry']);
        if ($ref->source === 'consumer' || Fees::forReferral($ref) === null) {
            return;
        }
        $p = self::payeeOf($ref);
        if (self::current($p['type'], $p['id']) !== null || ! self::once('w9_ask', now()->format('o-\WW'), $p['type'].':'.$p['id'])) {
            return;
        }
        $from = (string) $ref->receiver?->name;
        $whose = $p['type'] === 'brokerage' ? "your brokerage’s ({$p['name']})" : 'your';
        $lead = $when === 'accepted' ? "{$from} accepted your referral for {$ref->shortClientName()}. If it closes, they pay you a referral fee"
            : "A referral fee from {$from} for {$ref->shortClientName()} is due";
        $this->notifier->send($ref->sender->leader, 'referral.tax', ['headline' => 'Add '.($p['type'] === 'brokerage' ? 'your brokerage’s' : 'your').' W-9 so you get paid without delay',
            'body' => "{$lead}. The paying side needs {$whose} W-9 (tax ID) for its records. It takes two minutes: fill it in or upload a PDF."], url('/app/tax-form'), $ref->group->industry, $ref->group_id);
        if ($p['type'] === 'brokerage') {
            $b = DB::table('brokerages')->where('id', $p['id'])->first();
            if ($b !== null) {
                self::mail((string) $b->broker_email, (string) $b->broker_name, 'Add your brokerage’s W-9 for referral fees',
                    ["{$p['name']} may be paid a referral fee by another brokerage for {$ref->sender->name}’s referral.", 'The paying brokerage needs your W-9 (EIN, or SSN for a sole proprietor). Fill it in or upload it once in your broker office; it’s shared only with brokerages that pay you.'],
                    'Add your W-9', url('/broker/office?tab=tax'));
            }
        }
    }

    /**
     * Early January: each paying side gets a summary of the referral fees it paid last year, by payee, with whether a
     * W-9 is on file and whether the 1099-NEC threshold was reached. Payees get what they were paid.
     */
    public function yearEnd(int $year): int
    {
        $sent = 0;
        $fees = DB::table('referral_fees')->whereIn('status', ['paid', 'received'])->whereYear('paid_at', $year)->get();
        foreach ($fees->groupBy('payer_team_id') as $teamId => $rows) {
            $team = Team::query()->with('leader')->find((int) $teamId);
            if ($team === null || ! self::once('year_end_payer', (string) $year, 'team:'.$teamId)) {
                continue;
            }
            $lines = self::payeeLines($rows, $year);
            $this->notifier->send($team->leader, 'referral.tax', ['headline' => "Your {$year} referral fees paid: year-end summary",
                'body' => implode(' ', $lines).' '.self::thresholdNote($year).' Download the summary from the Earnings page for your accountant.'], url('/app/earnings'));
            $sent++;
            // Real estate: the paying brokerage's broker too.
            if (($b = Brokerages::forTeam($team)) !== null && self::once('year_end_payer', (string) $year, 'brokerage:'.$b->id.':'.$teamId)) {
                self::mail((string) $b->broker_email, (string) $b->broker_name, "{$year} referral fees paid by {$b->name} ({$team->name})",
                    [...$lines, self::thresholdNote($year), 'W-9s on file are in your broker office. We don’t file 1099s: your accountant does.'], 'Open your broker office', url('/broker/office?tab=fees'));
            }
        }
        foreach ($fees->groupBy('payee_team_id') as $teamId => $rows) {
            $team = Team::query()->with('leader')->find((int) $teamId);
            if ($team === null || ! self::once('year_end_payee', (string) $year, 'team:'.$teamId)) {
                continue;
            }
            $total = '$'.number_format($rows->sum('amount_cents') / 100, 2);
            $this->notifier->send($team->leader, 'referral.tax', ['headline' => "Your {$year} referral fees received: {$total}",
                'body' => "You were paid {$total} in referral fees in {$year} (".$rows->count().' '.Str::plural('fee', $rows->count()).'). Download the summary from the Earnings page for your accountant.'], url('/app/earnings'));
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, stdClass>  $rows
     * @return list<string>
     */
    private static function payeeLines(\Illuminate\Support\Collection $rows, int $year): array
    {
        $by = [];
        foreach ($rows as $fee) {
            $ref = Referral::query()->with('sender')->find((int) $fee->referral_id);
            if ($ref === null) {
                continue;
            }
            $p = self::payeeOf($ref);
            $k = $p['type'].':'.$p['id'];
            $by[$k] ??= ['name' => $p['name'], 'cents' => 0, 'w9' => self::current($p['type'], $p['id']) !== null];
            $by[$k]['cents'] += (int) $fee->amount_cents;
        }

        return array_values(array_map(fn ($p) => $p['name'].': $'.number_format($p['cents'] / 100, 2).($p['cents'] >= self::thresholdCents($year) ? ' (at or over the 1099 threshold)' : '')
            .($p['w9'] ? ', W-9 on file.' : ', no W-9 on file yet.'), $by));
    }

    /**
     * Fees paid in a year, one row per payee, for the paying team's accountant.
     */
    public static function yearCsv(Team $team, int $year): string
    {
        $rows = DB::table('referral_fees')->where('payer_team_id', $team->id)->whereIn('status', ['paid', 'received'])->whereYear('paid_at', $year)->get();
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, ['Payee', 'Pays to', 'Legal name (W-9)', 'TIN type', 'TIN (last 4)', 'Fees paid', 'Total paid', '1099 threshold reached'], escape: '\\');
        $by = [];
        foreach ($rows as $fee) {
            $ref = Referral::query()->with('sender')->find((int) $fee->referral_id);
            if ($ref !== null) {
                $p = self::payeeOf($ref);
                $by[$p['type'].':'.$p['id']] ??= [...$p, 'n' => 0, 'cents' => 0];
                $by[$p['type'].':'.$p['id']]['n']++;
                $by[$p['type'].':'.$p['id']]['cents'] += (int) $fee->amount_cents;
            }
        }
        foreach ($by as $p) {
            $w9 = self::current($p['type'], $p['id']);
            fputcsv($out, [$p['name'], $p['type'] === 'brokerage' ? 'Brokerage' : 'Team', $w9->legal_name ?? 'No W-9 on file', strtoupper((string) ($w9->tin_type ?? '')), $w9->tin_last4 ?? '',
                $p['n'], number_format($p['cents'] / 100, 2, '.', ''), $p['cents'] >= self::thresholdCents($year) ? 'Yes' : 'No'], escape: '\\');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * Early January: real estate team owners and their brokers are asked whether their referral form is still current,
     * and to upload a new one if it changed. Once a year per brokerage.
     */
    public function yearlyFormReminder(int $year): int
    {
        $n = 0;
        foreach (DB::table('brokerages')->where('broker_email', 'not like', '%.invalid')->get() as $b) {
            $rows = Brokerages::teamRows((int) $b->id)->where('status', 'approved');
            if ($rows->isEmpty() || ! self::once('form_yearly', (string) $year, 'brokerage:'.$b->id)) {
                continue;
            }
            $form = \App\Domains\Network\Brokers\BrokerageForms::current((int) $b->id);
            $now = $form !== null ? "The form on file is {$form->file_name} (version {$form->version})." : 'Referrals are signed on the Team to Team standard agreement, as you have no form of your own on file.';
            self::mail((string) $b->broker_email, (string) $b->broker_name, "New year: is {$b->name}’s referral form up to date?",
                ["Referrals to {$rows->pluck('team_name')->implode(', ')} are signed on your brokerage’s referral agreement form. {$now}", 'If your form changed for '.$year.', upload the new version. Referrals already signed keep the version they were signed on.'],
                'Upload an updated form', url('/broker/office?tab=form'));
            foreach (User::query()->whereIn('id', $rows->pluck('leader_id'))->get() as $owner) {
                $this->notifier->send($owner, 'referral.agreement', ['headline' => 'New year: is your brokerage’s referral form up to date?',
                    'body' => "{$now} If {$b->name} has a new or updated referral agreement for {$year}, upload it on your Brokerage page (or ask your broker to). Referrals already signed keep their version."], url('/app/brokerage'));
            }
            $n++;
        }

        return $n;
    }

    /** Daily: from 2 January the yearly form reminder; from 5 January the year-end fee summaries. Each runs once. */
    public function tick(): void
    {
        if (now()->month !== 1) {
            return;
        }
        if (now()->day >= 2) {
            $this->yearlyFormReminder(now()->year);
        }
        if (now()->day >= 5) {
            $this->yearEnd(now()->year - 1);
        }
    }

    /** True the first time only. */
    public static function once(string $kind, string $period, string $subject): bool
    {
        return DB::table('notices_sent')->insertOrIgnore(['kind' => $kind, 'period' => $period, 'subject' => $subject, 'sent_at' => now()]) === 1;
    }

    /** @param  list<string>  $lines */
    private static function mail(string $email, string $name, string $heading, array $lines, string $button, string $link): void
    {
        if ($email !== '' && ! str_ends_with(strtolower($email), '.invalid')) {
            Mail::to($email)->queue(new BrokerNoticeMail($heading, $name, $lines, $button, $link));
        }
    }
}
