<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Models\User;
use App\Domains\Referrals\BrokerAgreements;
use App\Domains\Referrals\Referral;
use App\Domains\Seo\SeoData;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * The broker office: a brokerage's broker signs in to see their teams (approve, decline, withdraw), the referrals their
 * teams sent and received, agreements waiting for their countersignature (sign, reject or give a revised form, as from
 * the email link), every signed agreement, referral fees between their teams and others, and their referral form
 * (upload, replace, history). Fees are paid brokerage to brokerage; Team to Team takes no part.
 */
final class BrokerOfficeController
{
    public function __construct(private readonly Brokers $brokers, private readonly BrokerageForms $forms, private readonly BrokerAgreements $agreements) {}

    public function show(Request $request): Response
    {
        // Signed in, but not as a broker (often a team login in the same browser): say so plainly, not "403".
        if (Brokerages::forUser($this->user($request)) === null) {
            return Inertia::render('broker/NotBroker', ['email' => (string) $this->user($request)->email, 'seo' => SeoData::private('Broker office')->toArray()]);
        }

        $b = $this->brokerage($request);
        $rows = Brokerages::teamRows((int) $b->id);
        $teamIds = $rows->pluck('team_id')->map(fn ($v) => (int) $v)->all();
        $email = strtolower((string) $b->broker_email);
        $leaders = User::query()->whereIn('id', $rows->pluck('leader_id'))->get()->keyBy('id');
        $refs = Referral::query()->with(['seat', 'sender', 'receiver'])->where(fn ($q) => $q->whereIn('receiver_team_id', $teamIds)->orWhereIn('sender_team_id', $teamIds))
            ->latest('id')->limit(200)->get();
        $agreements = DB::table('referral_agreements')->where('flow', 'broker')
            ->where(fn ($q) => $q->whereRaw('lower(receiving_broker_email) = ?', [$email])->orWhereRaw('lower(sending_broker_email) = ?', [$email]))->latest('id')->limit(300)->get();
        $byRef = Referral::query()->with(['seat', 'sender', 'receiver'])->whereIn('id', $agreements->pluck('referral_id'))->get()->keyBy('id');
        $date = fn ($v): ?string => $v !== null ? \Carbon\CarbonImmutable::parse((string) $v)->toFormattedDateString() : null;
        $form = BrokerageForms::current((int) $b->id);

        return Inertia::render('broker/Office', [
            'brokerage' => ['name' => (string) $b->name, 'broker' => (string) $b->broker_name, 'license' => (string) $b->broker_license, 'state' => (string) $b->license_state],
            'tab' => (string) $request->query('tab', $form === null ? 'form' : 'overview'),
            'form' => $form === null ? null : ['id' => (int) $form->id, 'name' => (string) $form->file_name, 'version' => (int) $form->version, 'date' => $date($form->created_at), 'source' => (string) $form->source],
            'formHistory' => DB::table('brokerage_forms as f')->leftJoin('users as u', 'u.id', '=', 'f.uploaded_by')->where('f.brokerage_id', $b->id)->orderByDesc('f.version')
                ->get(['f.id', 'f.version', 'f.file_name', 'f.status', 'f.source', 'f.created_at', 'u.first_name', 'u.last_name'])
                ->map(fn ($f) => ['id' => (int) $f->id, 'version' => (int) $f->version, 'name' => (string) $f->file_name, 'status' => (string) $f->status, 'source' => (string) $f->source,
                    'by' => trim($f->first_name.' '.$f->last_name) ?: null, 'date' => $date($f->created_at)])->values(),
            'waiting' => DB::table('form_requests')->whereIn('receiver_team_id', $teamIds)->whereNull('fulfilled_at')->distinct()->count('sender_team_id'),
            'teams' => $rows->map(fn ($r) => ['id' => (int) $r->id, 'team' => (string) $r->team_name, 'status' => (string) $r->status,
                'owner' => $leaders->get($r->leader_id)?->name, 'ownerEmail' => $leaders->get($r->leader_id)?->email, 'decidedAt' => $date($r->decided_at), 'reason' => $r->decline_reason])->values(),
            'referrals' => $refs->map(fn (Referral $r) => ['ulid' => (string) $r->ulid, 'client' => $r->shortClientName(), 'city' => (string) $r->seat->territory_name,
                'direction' => in_array((int) $r->receiver_team_id, $teamIds, true) ? 'in' : 'out', 'from' => (string) $r->sender->name, 'to' => (string) $r->receiver?->name,
                'status' => (string) $r->status, 'date' => $date($r->created_at)])->values(),
            'toSign' => $agreements->filter(fn ($a) => in_array($a->status, ['receiving_broker', 'sending_broker'], true) && strtolower((string) $a->{$a->status.'_email'}) === $email)
                ->map(fn ($a) => $this->agreementRow($a, $byRef->get($a->referral_id), $date) + ['sections' => json_decode((string) $a->sections, true) ?: [], 'side' => (string) $a->status])->values(),
            'signed' => $agreements->where('status', 'signed')->map(fn ($a) => $this->agreementRow($a, $byRef->get($a->referral_id), $date))->values(),
            'fees' => DB::table('referral_fees as f')->join('referrals as r', 'r.id', '=', 'f.referral_id')->join('teams as p', 'p.id', '=', 'f.payer_team_id')->join('teams as e', 'e.id', '=', 'f.payee_team_id')
                ->where(fn ($q) => $q->whereIn('f.payer_team_id', $teamIds)->orWhereIn('f.payee_team_id', $teamIds))->latest('f.id')->limit(200)
                ->get(['f.id', 'f.statement_path', 'f.paid_reference', 'f.amount_cents', 'f.status', 'f.due_on', 'f.payer_team_id', 'f.referral_id', 'r.ulid', 'r.client_name', 'p.name as payer', 'e.name as payee'])
                ->map(fn ($f) => ['w9' => in_array((int) $f->payer_team_id, $teamIds, true) ? self::payeeW9((int) $f->referral_id) : null, 'id' => (int) $f->id, 'statement' => $f->statement_path !== null, 'reference' => $f->paid_reference, 'ref' => (string) $f->ulid, 'client' => Referral::shorten((string) $f->client_name), 'payer' => (string) $f->payer, 'payee' => (string) $f->payee,
                    'direction' => in_array((int) $f->payer_team_id, $teamIds, true) ? 'pay' : 'receive', 'amount' => (int) $f->amount_cents, 'status' => (string) $f->status, 'due' => $date($f->due_on)])->values(),
            'earnings' => self::earnings(array_values($teamIds), $rows),
            'tax' => ['form' => \App\Domains\Referrals\Tax\TaxForms::summary(\App\Domains\Referrals\Tax\TaxForms::current('brokerage', (int) $b->id)), 'classes' => \App\Domains\Referrals\Tax\TaxForms::CLASSES],
            'seo' => SeoData::private('Broker office')->toArray(),
        ]);
    }

    public function team(Request $request, int $row): RedirectResponse
    {
        $v = $request->validate(['action' => ['required', 'in:approve,decline,withdraw'], 'text' => ['required', 'string', 'max:500'], 'consent' => ['accepted_if:action,approve']], [
            'text.required' => 'Type your full name to sign, or the reason.', 'consent.accepted_if' => 'Tick the box to agree to sign electronically.',
        ]);
        $this->brokers->office($this->user($request), $row, (string) $v['action'], trim((string) $v['text']), (string) $request->ip(), (string) $request->userAgent());

        return back()->with('status', 'broker-team-'.$v['action']);
    }

    public function agreement(Request $request, int $agreement): RedirectResponse
    {
        $v = $request->validate(['action' => ['required', 'in:approve,reject,revise'], 'text' => ['required', 'string', 'max:500'], 'consent' => ['exclude_if:action,reject', 'accepted'],
            'form' => ['required_if:action,revise', 'nullable', ...BrokerageForms::fileRules()]], [
                'text.required' => 'Type your full name to sign, or the reason.', 'consent.accepted' => 'Tick the box to agree to sign electronically.', 'form.required_if' => 'Choose your referral form (PDF).',
            ]);
        $link = $this->agreements->forBroker($agreement, $this->user($request));
        $text = trim((string) $v['text']);
        match ($v['action']) {
            'approve' => $this->agreements->brokerApproves($link, $text, (string) $request->ip(), (string) $request->userAgent()),
            'reject' => $this->agreements->brokerRejects($link, $text),
            default => $this->agreements->brokerRevises($link, $text, $request->file('form') ?? abort(422), (string) $request->ip(), (string) $request->userAgent()),
        };

        return back()->with('status', ['approve' => 'agreement-countersigned', 'reject' => 'agreement-rejected', 'revise' => 'agreement-revised'][$v['action']]);
    }

    /** Real estate fees are paid brokerage to brokerage: the paying broker marks a fee paid, the referring broker marks it received. */
    public function fee(Request $request, int $fee, string $action): RedirectResponse
    {
        $this->brokerage($request);
        $fees = app(\App\Domains\Referrals\Fees::class);
        if ($action === 'paid') {
            $fees->markPaid($fee, $this->user($request), $request->validate(['reference' => ['nullable', 'string', 'max:120']])['reference'] ?? null);
        } else {
            $fees->markReceived($fee, $this->user($request));
        }

        return redirect()->to('/broker/office?tab=fees')->with('status', 'fee-'.$action);
    }

    /** The statement of a fee one of the brokerage's teams pays or earns. */
    public function feeStatement(Request $request, int $fee): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $b = $this->brokerage($request);
        $teams = Brokerages::teamRows((int) $b->id)->pluck('team_id')->map(fn ($v) => (int) $v)->all();
        $f = DB::table('referral_fees')->where('id', $fee)->first();
        abort_if($f === null || $f->statement_path === null || ! (in_array((int) $f->payer_team_id, $teams, true) || in_array((int) $f->payee_team_id, $teams, true)), 404);

        return Storage::disk('private')->download((string) $f->statement_path, 'referral-fee-statement.pdf');
    }

    public function upload(Request $request): RedirectResponse
    {
        $b = $this->brokerage($request);
        $request->validate(['form' => ['required', ...BrokerageForms::fileRules()]], ['form.required' => 'Choose your referral form (PDF).', 'form.mimes' => 'The referral form must be a PDF.']);
        $file = $request->file('form');
        abort_unless($file instanceof \Illuminate\Http\UploadedFile, 422);
        $this->forms->store((int) $b->id, $file, 'broker', $this->user($request));

        return redirect()->to('/broker/office?tab=form')->with('status', 'form-uploaded');
    }

    /** One of the brokerage's forms, current or earlier. */
    public function formFile(Request $request, int $form): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $b = $this->brokerage($request);
        $f = DB::table('brokerage_forms')->where(['id' => $form, 'brokerage_id' => $b->id])->first();
        abort_if($f === null, 404);

        return Storage::disk('private')->download((string) $f->file_path, (string) $f->file_name);
    }

    /** An agreement this broker is part of: the signed PDF, or the form it adopts. */
    public function agreementFile(Request $request, int $agreement, string $kind): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $b = $this->brokerage($request);
        $email = strtolower((string) $b->broker_email);
        $a = DB::table('referral_agreements')->where('id', $agreement)->first();
        abort_if($a === null || ! in_array($email, [strtolower((string) $a->receiving_broker_email), strtolower((string) $a->sending_broker_email)], true), 404);
        if ($kind === 'signed') {
            abort_if($a->pdf_path === null, 404);

            return Storage::disk('private')->download((string) $a->pdf_path, 'referral-agreement-'.$a->id.'.pdf');
        }
        $f = $this->agreements->formFile($a);
        abort_if($f === null, 404);

        return Storage::disk('private')->download($f['path'], $f['name']);
    }

    /**
     * The brokerage's referral fee earnings: received this year and all time, expected, owed to others, and per team
     * (with the referrals each sent). Fees are between brokerages; Team to Team takes no part.
     *
     * @param  list<int>  $teamIds
     * @param  \Illuminate\Support\Collection<int, stdClass>  $rows
     * @return array{receivedYear: int, receivedAll: int, expected: int, toPay: int, byTeam: list<array{team: string, sent: int, received: int, expected: int}>}
     */
    private static function earnings(array $teamIds, \Illuminate\Support\Collection $rows): array
    {
        $in = DB::table('referral_fees')->whereIn('payee_team_id', $teamIds)->get(['payee_team_id', 'amount_cents', 'status', 'received_at']);
        $year = (string) now()->year;
        $sent = DB::table('referrals')->whereIn('sender_team_id', $teamIds)->where('source', '!=', 'consumer')->groupBy('sender_team_id')->selectRaw('sender_team_id, count(*) as n')->pluck('n', 'sender_team_id');

        return [
            'receivedYear' => (int) $in->where('status', 'received')->filter(fn ($f) => str_starts_with((string) $f->received_at, $year))->sum('amount_cents'),
            'receivedAll' => (int) $in->where('status', 'received')->sum('amount_cents'),
            'expected' => (int) $in->whereIn('status', ['due', 'paid'])->sum('amount_cents'),
            'toPay' => (int) DB::table('referral_fees')->whereIn('payer_team_id', $teamIds)->where('status', 'due')->sum('amount_cents'),
            'byTeam' => array_values($rows->map(fn ($r) => ['team' => (string) $r->team_name, 'sent' => (int) ($sent[$r->team_id] ?? 0),
                'received' => (int) $in->where('payee_team_id', $r->team_id)->where('status', 'received')->sum('amount_cents'),
                'expected' => (int) $in->where('payee_team_id', $r->team_id)->whereIn('status', ['due', 'paid'])->sum('amount_cents')])
                ->sortByDesc(fn ($x) => [$x['received'], $x['sent']])->values()->all()),
        ];
    }

    /**
     * @param  Closure(mixed): ?string  $date
     * @return array<string, mixed>
     */
    private function agreementRow(stdClass $a, ?Referral $r, Closure $date): array
    {
        return ['id' => (int) $a->id, 'client' => $r?->shortClientName() ?? '', 'city' => (string) $r?->seat?->territory_name, 'from' => (string) $r?->sender?->name, 'to' => (string) $r?->receiver?->name,
            'status' => (string) $a->status, 'date' => $date($a->updated_at), 'signedPdf' => $a->pdf_path !== null ? '/broker/office/agreements/'.$a->id.'/signed.pdf' : null,
            'formPdf' => '/broker/office/agreements/'.$a->id.'/form.pdf'];
    }

    /** The payee's W-9 for a fee this brokerage pays: its id, or 0 when there's none yet. */
    private static function payeeW9(int $referralId): int
    {
        $ref = Referral::query()->find($referralId);
        $p = $ref !== null ? \App\Domains\Referrals\Tax\TaxForms::payeeOf($ref) : null;

        return $p === null ? 0 : (int) (\App\Domains\Referrals\Tax\TaxForms::current($p['type'], $p['id'])->id ?? 0);
    }

    private function brokerage(Request $request): stdClass
    {
        $b = Brokerages::forUser($this->user($request));
        abort_if($b === null, 403, 'This page is for brokers.');

        return $b;
    }

    private function user(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 403);

        return $u;
    }
}
