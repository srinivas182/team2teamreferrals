<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Referrals\BrokerAgreements;
use App\Domains\Referrals\Referral;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** The page a broker opens from the email: read a referral agreement, then countersign, reject or give a revised form. */
final class BrokerAgreementController
{
    public function __construct(private readonly BrokerAgreements $agreements) {}

    public function show(string $token): Response
    {
        $found = BrokerAgreements::byToken($token);
        $a = $found !== null && $found[0]->status === $found[1] ? $found[0] : null;
        $role = $found !== null ? $found[1] : '';
        $ref = $a !== null ? Referral::query()->with(['seat', 'sender', 'receiver', 'group'])->find((int) $a->referral_id) : null;

        return Inertia::render('BrokerAgreement', [
            'token' => $token,
            'agreement' => $a !== null && $ref !== null ? [
                'role' => $role === 'receiving_broker' ? 'receiving' : 'sending',
                'brokerName' => (string) $a->{$role.'_name'}, 'brokerage' => (string) $a->{$role.'_brokerage'},
                'summary' => BrokerAgreements::summary($ref),
                'sections' => (array) json_decode((string) $a->sections, true),
                'form' => $this->agreements->formFile($a) !== null ? '/broker/agreement/'.$token.'/form.pdf' : null,
                'revised' => $a->revised_form_path !== null,
                'signatures' => [
                    ['who' => 'Referring agent', 'name' => $a->sender_signed_name, 'at' => $a->sender_signed_at],
                    ['who' => 'Receiving agent', 'name' => $a->receiver_signed_name, 'at' => $a->receiver_signed_at],
                    ['who' => 'Receiving broker', 'name' => $a->receiving_broker_signed_name, 'at' => $a->receiving_broker_signed_at],
                ],
            ] : null,
            'seo' => (new SeoData(title: 'Countersign a referral agreement', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function form(string $token): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $found = BrokerAgreements::byToken($token);
        abort_if($found === null || $found[0]->status !== $found[1], 410);
        $f = $this->agreements->formFile($found[0]);
        abort_if($f === null, 404);

        return Storage::disk('private')->download($f['path'], $f['name']);
    }

    public function approve(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate(['signed_name' => ['required', 'string', 'max:160'], 'consent' => ['accepted']], [
            'signed_name.required' => 'Type your full name to sign.', 'consent.accepted' => 'Tick the box to agree to sign electronically.',
        ]);
        $this->agreements->brokerApproves($token, trim((string) $v['signed_name']), (string) $request->ip(), (string) $request->userAgent());

        return redirect()->to('/broker/agreement/'.$token)->with('status', 'agreement-countersigned');
    }

    public function reject(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Tell both teams why.']);
        $this->agreements->brokerRejects($token, trim((string) $v['reason']));

        return redirect()->to('/broker/agreement/'.$token)->with('status', 'agreement-rejected');
    }

    public function revise(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate(['signed_name' => ['required', 'string', 'max:160'], 'consent' => ['accepted'], 'form' => ['required', ...BrokerageForms::fileRules()]], [
            'signed_name.required' => 'Type your full name to sign.', 'consent.accepted' => 'Tick the box to agree to sign electronically.', 'form.required' => 'Choose your referral form (PDF).',
        ]);
        $file = $request->file('form');
        abort_unless($file instanceof \Illuminate\Http\UploadedFile, 422);
        $this->agreements->brokerRevises($token, trim((string) $v['signed_name']), $file, (string) $request->ip(), (string) $request->userAgent());

        return redirect()->to('/broker/agreement/'.$token)->with('status', 'agreement-revised');
    }
}
