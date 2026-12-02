<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Network\Seats\Models\Team;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The page a broker opens from the email: review the team and the Platform Terms, then approve (sign) or decline. */
final class BrokerApprovalController
{
    public function __construct(private readonly Brokers $brokers, private readonly BrokerageForms $forms) {}

    public function show(string $token): Response
    {
        $row = Brokers::byToken($token);
        $open = $row !== null && $row->status === 'pending' && now()->lt((string) $row->expires_at);
        $team = $open ? Team::query()->find((int) $row->team_id) : null;
        $terms = PlatformTerms::get();

        return Inertia::render('BrokerApproval', [
            'token' => $token,
            'request' => $open && $team !== null ? [
                'summary' => $this->brokers->summary($team),
                'brokerageName' => (string) $row->brokerage_name, 'brokerName' => (string) $row->broker_name, 'license' => (string) $row->broker_license, 'licenseState' => (string) $row->license_state,
                'expiresAt' => \Carbon\CarbonImmutable::parse((string) $row->expires_at)->toFormattedDateString(),
            ] : null,
            'terms' => ['company' => $terms['company'], 'approved' => $terms['approved']],
            'agreement' => PlatformTerms::terms($open ? (string) $row->brokerage_name : null),
            'version' => PlatformTerms::VERSION,
            // The brokerage has no referral form yet: the broker can give it while approving (recommended, not required).
            'needsForm' => $open && $row->brokerage_id !== null && BrokerageForms::current((int) $row->brokerage_id) === null,
            'seo' => (new SeoData(title: 'Approve your agents’ team', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function approve(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate(['signed_name' => ['required', 'string', 'max:120'], 'consent' => ['accepted'], 'form' => ['nullable', ...BrokerageForms::fileRules()]], [
            'signed_name.required' => 'Type your full name to sign.', 'consent.accepted' => 'Tick the box to agree to sign electronically.', 'form.mimes' => 'The referral form must be a PDF.',
        ]);
        $row = Brokers::byToken($token);
        $file = $request->file('form');
        $this->brokers->approve($token, trim((string) $v['signed_name']), (string) $request->ip(), (string) $request->userAgent());
        if ($row !== null && $row->brokerage_id !== null && $file instanceof \Illuminate\Http\UploadedFile) {
            $broker = DB::table('brokerages')->where('id', $row->brokerage_id)->value('user_id');
            $this->forms->store((int) $row->brokerage_id, $file, 'broker', $broker !== null ? \App\Domains\Identity\Models\User::query()->find((int) $broker) : null);
        }

        return redirect()->to('/broker/'.$token)->with('status', 'broker-approved');
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Tell the team why, for example “not with our brokerage”.']);
        $this->brokers->decline($token, trim((string) $v['reason']));

        return redirect()->to('/broker/'.$token)->with('status', 'broker-declined');
    }
}
