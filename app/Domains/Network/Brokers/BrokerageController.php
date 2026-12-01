<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The team's Brokerage page: the brokerage and broker it gave, where the broker's approval stands, Send again, and
 * changing brokerage. Everyone on the team can see it; only the team owner (leader) can change it or send again.
 */
final class BrokerageController
{
    public function __construct(private readonly Brokers $brokers) {}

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
