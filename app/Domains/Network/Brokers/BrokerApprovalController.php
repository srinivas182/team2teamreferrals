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
    public function __construct(private readonly Brokers $brokers) {}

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
            // States where this team's city has no referral form yet: the broker gives theirs while approving.
            'formsNeeded' => $team !== null ? array_values(DB::table('states')->whereIn('code', ReferralForms::missingFor($team))->orderBy('name')->pluck('name')->all()) : [],
            'seo' => (new SeoData(title: 'Approve your agents’ team', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function approve(Request $request, string $token): RedirectResponse
    {
        $v = $request->validate(['signed_name' => ['required', 'string', 'max:120'], 'consent' => ['accepted'], 'form' => ['nullable', ...ReferralForms::fileRules()]], [
            'signed_name.required' => 'Type your full name to sign.', 'consent.accepted' => 'Tick the box to agree to sign electronically.', 'form.mimes' => 'The referral form must be a PDF.',
        ]);
        $row = Brokers::byToken($token);
        $team = $row !== null ? Team::query()->find((int) $row->team_id) : null;
        $missing = $team !== null ? ReferralForms::missingFor($team) : [];
        $file = $request->file('form');
        if ($missing !== [] && ! $file instanceof \Illuminate\Http\UploadedFile) {
            throw \Illuminate\Validation\ValidationException::withMessages(['form' => 'Please upload your brokerage’s referral form (PDF): referrals into your agents’ city are signed on it.']);
        }
        $this->brokers->approve($token, trim((string) $v['signed_name']), (string) $request->ip(), (string) $request->userAgent());
        if ($row !== null && $file instanceof \Illuminate\Http\UploadedFile) {
            foreach ($missing as $state) {
                ReferralForms::store(ReferralForms::industries(), (string) $state, null, (string) $row->brokerage_name, trim((string) $v['signed_name']), $file, 'broker', null);
            }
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
