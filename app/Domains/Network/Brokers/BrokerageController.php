<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * The team's Brokerage page: the brokerage and broker it gave, where the broker's approval stands, Send again, and
 * changing brokerage. Everyone on the team can see it; only the team owner (leader) can change it or send again.
 */
final class BrokerageController
{
    public function __construct(private readonly Brokers $brokers, private readonly BrokerageForms $forms) {}

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $team = Team::of($user);
        abort_if($team === null, 404);
        $row = Brokers::current($team);

        return Inertia::render('app/Brokerage', [
            'team' => $team->name,
            'isOwner' => $team->leader_id === $user->id,
            'required' => Brokers::required($team),
            'gated' => Brokers::gated($team),
            'everApproved' => Brokers::everApproved($team),
            'holdDays' => Brokers::HOLD_DAYS,
            'linkDays' => Brokers::LINK_DAYS,
            'brokerage' => $row === null ? null : [
                'brokerageName' => (string) $row->brokerage_name, 'brokerName' => (string) $row->broker_name, 'brokerEmail' => (string) $row->broker_email,
                'license' => (string) $row->broker_license, 'licenseState' => (string) $row->license_state, 'status' => (string) $row->status,
                'sentAt' => $row->sent_at !== null ? \Carbon\CarbonImmutable::parse((string) $row->sent_at)->toFormattedDateString() : null,
                'expiresAt' => $row->expires_at !== null ? \Carbon\CarbonImmutable::parse((string) $row->expires_at)->toFormattedDateString() : null,
                'decidedAt' => $row->decided_at !== null ? \Carbon\CarbonImmutable::parse((string) $row->decided_at)->toFormattedDateString() : null,
                'declineReason' => $row->decline_reason, 'signedName' => $row->signed_name,
            ],
            // The brokerage's referral form (real estate agreements into the team are signed on it), and teams waiting for it.
            'form' => ($b = Brokerages::forTeam($team)) === null ? null : self::formInfo($b),
            // The standard agreement is used until the brokerage has its own form; the team's choice is recorded.
            'agreement' => BrokerageForms::choiceOf($team) + ['standardUrl' => '/referral-agreement.pdf', 'version' => BrokerageForms::STANDARD_VERSION],
            'waiting' => DB::table('form_requests')->where('receiver_team_id', $team->id)->whereNull('fulfilled_at')->distinct()->count('sender_team_id'),
            'states' => DB::table('states')->orderBy('name')->get(['code', 'name'])->map(fn ($s) => ['code' => (string) $s->code, 'name' => (string) $s->name])->values(),
            'seo' => SeoData::private('Brokerage')->toArray(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $team = $this->ownTeam($request);
        $this->brokers->enter($team, self::validated($request), $this->user($request));

        return redirect()->to('/app/brokerage')->with('status', Brokers::required($team) ? 'broker-sent' : 'broker-saved');
    }

    /** The team owner uploads the brokerage's referral form (the broker is told and can replace it). */
    public function form(Request $request): RedirectResponse
    {
        $team = $this->ownTeam($request);
        $request->validate(['form' => ['required', ...BrokerageForms::fileRules()]], ['form.required' => 'Choose your brokerage’s referral form (PDF).', 'form.mimes' => 'The referral form must be a PDF.']);
        $b = Brokerages::forTeam($team);
        abort_if($b === null, 422, 'Give your brokerage first.');
        $file = $request->file('form');
        abort_unless($file instanceof \Illuminate\Http\UploadedFile, 422);
        $this->forms->choose($team, 'own', $this->user($request), $file);

        return redirect()->to('/app/brokerage')->with('status', 'form-uploaded');
    }

    /** The team owner agrees to use the Team to Team standard agreement (its brokerage has no form of its own). */
    public function standard(Request $request): RedirectResponse
    {
        $team = $this->ownTeam($request);
        $request->validate(['consent' => ['accepted']], ['consent.accepted' => 'Tick the box to agree to the standard agreement.']);
        $this->forms->choose($team, 'standard', $this->user($request));

        return redirect()->to('/app/brokerage')->with('status', 'standard-agreement-accepted');
    }

    /** Team to Team's standard broker-to-broker referral agreement, for anyone to read (it holds no personal data). */
    public function standardPdf(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $form = BrokerageForms::standard();

        return Storage::disk('private')->response((string) $form->file_path, BrokerageForms::standardFileName(), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'public, max-age=3600'], 'inline');
    }

    /** The brokerage's current referral form, for its teams to read. */
    public function download(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $team = Team::of($this->user($request));
        $f = $team !== null ? BrokerageForms::forTeam($team) : null;
        abort_if($f === null, 404);

        return Storage::disk('private')->download((string) $f->file_path, (string) $f->file_name);
    }

    /** @return array{brokerage: string, name: string|null, version: int|null, uploadedAt: string|null, by: string|null} */
    private static function formInfo(stdClass $b): array
    {
        $f = BrokerageForms::current((int) $b->id);

        return ['brokerage' => (string) $b->name, 'name' => $f?->file_name, 'version' => $f !== null ? (int) $f->version : null,
            'uploadedAt' => $f !== null ? \Carbon\CarbonImmutable::parse((string) $f->created_at)->toFormattedDateString() : null,
            'by' => $f === null ? null : ($f->source === 'team' ? 'a team owner' : ($f->source === 'demo' ? 'demo' : 'your broker'))];
    }

    public function resend(Request $request): RedirectResponse
    {
        $team = $this->ownTeam($request);
        $this->brokers->resend($team);

        return redirect()->to('/app/brokerage')->with('status', 'broker-sent');
    }

    /** @return array{brokerage_name: string, broker_name: string, broker_email: string, broker_license: string, license_state: string} */
    public static function validated(Request $request, string $prefix = ''): array
    {
        $v = $request->validate([
            $prefix.'brokerage_name' => ['required', 'string', 'max:160'],
            $prefix.'broker_name' => ['required', 'string', 'max:120'],
            $prefix.'broker_email' => ['required', 'email:rfc', 'max:190'],
            $prefix.'broker_license' => ['required', 'string', 'max:60'],
            $prefix.'license_state' => ['required', 'string', 'size:2', 'exists:states,code'],
        ], [
            $prefix.'brokerage_name.required' => 'Enter your brokerage’s name.',
            $prefix.'broker_name.required' => 'Enter your broker’s name.',
            $prefix.'broker_email.required' => 'Enter your broker’s email. We send them a link to approve your team.',
            $prefix.'broker_license.required' => 'Enter your broker’s licence number.',
            $prefix.'license_state.required' => 'Choose the state that issued the licence.',
        ]);

        return ['brokerage_name' => trim((string) $v[$prefix.'brokerage_name']), 'broker_name' => trim((string) $v[$prefix.'broker_name']), 'broker_email' => strtolower(trim((string) $v[$prefix.'broker_email'])),
            'broker_license' => trim((string) $v[$prefix.'broker_license']), 'license_state' => strtoupper((string) $v[$prefix.'license_state'])];
    }

    private function ownTeam(Request $request): Team
    {
        $user = $this->user($request);
        $team = Team::of($user);
        abort_unless($team !== null && $team->leader_id === $user->id, 403, 'Only the team owner can change the brokerage.');

        return $team;
    }

    private function user(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 403);

        return $u;
    }
}
