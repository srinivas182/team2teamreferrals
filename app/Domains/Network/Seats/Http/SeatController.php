<?php

declare(strict_types=1);

namespace App\Domains\Network\Seats\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Members apply for seats and answer seat offers; owners and staff decide applications. */
final class SeatController
{
    public function __construct(private readonly Seats $seats) {}

    public function applyForm(Request $request, Group $group): Response
    {
        abort_if($group->is_private, 404);
        // Arriving from "Claim this seat" on a public page: the city is filled in.
        $city = $request->integer('city') > 0 ? City::query()->where('is_enabled', true)->find($request->integer('city')) : null;

        return Inertia::render('app/groups/Apply', [
            'group' => ['slug' => $group->slug, 'name' => $group->name, 'visibility' => $group->visibility, 'industry' => $group->industry->name, 'territory' => $group->industry->territory_unit,
                'licenseRequired' => $group->industry->license_required, 'terms' => $group->industry->terms(), 'pricing' => $group->pricing],
            // When the group is open only to some cities, say which.
            'openCities' => \App\Domains\Network\Groups\GroupCities::summary($group),
            // The card is saved when claiming (charged only after the free trial); a card already on file is reused.
            'billing' => self::billing(Team::of($this->user($request)), $group),
            'city' => $city !== null ? ['id' => $city->id, 'name' => $city->name.', '.DB::table('states')->where('id', $city->state_id)->value('code')] : null,
            // Real estate: the team gives its brokerage and broker (once); the broker approves the team after the seat is approved.
            'broker' => $group->industry->needs_broker ? self::brokerOnFile(Team::of($this->user($request))) : null,
            'states' => $group->industry->needs_broker ? DB::table('states')->orderBy('name')->get(['code', 'name'])->map(fn ($s) => ['code' => (string) $s->code, 'name' => (string) $s->name])->values() : [],
            'seo' => SeoData::private('Apply to '.$group->name)->toArray(),
        ]);
    }

    public function apply(Request $request, Group $group): RedirectResponse
    {
        abort_if($group->is_private, 404);
        $data = $request->validate(['city_id' => ['required', 'integer', 'exists:cities,id'], 'license_number' => ['nullable', 'string', 'max:60']]);
        $team = Team::forLeader($this->user($request));
        self::requireCard($team, $group);
        if ($group->industry->needs_broker && self::brokerOnFile($team)['onFile'] === false) {
            app(\App\Domains\Network\Brokers\Brokers::class)->enter($team, \App\Domains\Network\Brokers\BrokerageController::validated($request), $this->user($request));
        }
        $this->seats->apply($group, $team, City::query()->findOrFail((int) $data['city_id']), $data['license_number'] ?? null, $this->user($request));

        return redirect()->to('/app/groups/mine')->with('status', 'seat-applied');
    }

    public function offer(Request $request, int $offer): Response
    {
        $row = DB::table('seat_offers')->join('seats', 'seats.id', '=', 'seat_offers.seat_id')->join('groups', 'groups.id', '=', 'seats.group_id')
            ->where('seat_offers.id', $offer)->where('seat_offers.team_id', Team::forLeader($this->user($request))->id)
            ->first(['seat_offers.id', 'seat_offers.status', 'seat_offers.expires_at', 'seats.territory_name', 'seats.group_id', 'groups.name as group_name', 'groups.pricing']);
        abort_if($row === null, 404);
        $group = Group::query()->with('industry')->findOrFail((int) $row->group_id);

        return Inertia::render('app/seats/Offer', [
            'offer' => ['id' => (int) $row->id, 'status' => (string) $row->status, 'expiresAt' => (string) $row->expires_at, 'territory' => (string) $row->territory_name, 'group' => (string) $row->group_name, 'pricing' => json_decode((string) $row->pricing, true)],
            'billing' => self::billing(Team::forLeader($this->user($request)), $group),
            'seo' => SeoData::private('Seat offer')->toArray(),
        ]);
    }

    public function accept(Request $request, int $offer): RedirectResponse
    {
        $team = Team::forLeader($this->user($request));
        $seatId = DB::table('seat_offers')->where('id', $offer)->value('seat_id');
        self::requireCard($team, $seatId !== null ? \App\Domains\Network\Seats\Models\Seat::query()->with('group')->find((int) $seatId)?->group : null);
        $this->seats->acceptOffer($offer, $team);

        return redirect()->to('/app')->with('status', 'seat-claimed');
    }

    public function decline(Request $request, int $offer): RedirectResponse
    {
        $this->seats->declineOffer($offer, Team::forLeader($this->user($request)));

        return redirect()->to('/app')->with('status', 'seat-offer-declined');
    }

    /** The applications queue, for group owners and staff who manage groups. */
    public function applications(Request $request, Group $group): Response
    {
        $this->authorizeDecider($request, $group);

        return Inertia::render('admin/groups/Applications', [
            'group' => ['slug' => $group->slug, 'name' => $group->name],
            'basePath' => $request->is('admin/*') ? "/admin/groups/{$group->slug}/applications" : "/app/group/{$group->slug}/applications",
            'applications' => DB::table('seat_applications')->join('teams', 'teams.id', '=', 'seat_applications.team_id')->join('seats', 'seats.id', '=', 'seat_applications.seat_id')
                ->where('seat_applications.group_id', $group->id)->orderByRaw("case seat_applications.status when 'pending' then 0 else 1 end")->orderByDesc('seat_applications.created_at')->limit(200)
                ->get(['seat_applications.id', 'seat_applications.status', 'seat_applications.outcome', 'seat_applications.license_number', 'seat_applications.decision_reason', 'seat_applications.created_at', 'teams.name as team', 'seats.territory_name', 'seats.primary_team_id', 'seats.backup_team_id', 'seat_applications.seat_id', 'seat_applications.team_id'])
                ->map(fn ($a) => ['id' => (int) $a->id, 'status' => (string) $a->status, 'outcome' => $a->outcome, 'license' => $a->license_number, 'reason' => $a->decision_reason, 'when' => (string) $a->created_at, 'team' => (string) $a->team, 'territory' => (string) $a->territory_name,
                    'wouldBe' => $a->primary_team_id === null ? 'primary' : ($a->backup_team_id === null ? 'backup' : 'waitlist'),
                    'cap' => $a->status === 'pending' && $a->primary_team_id === null ? \App\Domains\Network\Companies\CompanyCap::ifHeld(\App\Domains\Network\Seats\Models\Seat::query()->with('group')->findOrFail((int) $a->seat_id), Team::query()->findOrFail((int) $a->team_id)) : null]),
            'status' => session('status'),
            'seo' => SeoData::private('Applications · '.$group->name)->toArray(),
        ]);
    }

    public function approve(Request $request, Group $group, int $application): RedirectResponse
    {
        $this->authorizeDecider($request, $group);
        abort_unless(DB::table('seat_applications')->where(['id' => $application, 'group_id' => $group->id])->exists(), 404);
        $outcome = $this->seats->approve($application, $this->user($request));

        return back()->with('status', 'application-approved-'.$outcome);
    }

    public function declineApplication(Request $request, Group $group, int $application): RedirectResponse
    {
        $this->authorizeDecider($request, $group);
        abort_unless(DB::table('seat_applications')->where(['id' => $application, 'group_id' => $group->id])->exists(), 404);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Tell the team why, so they can fix it or try another group.'])['reason'];
        $this->seats->decline($application, $this->user($request), $reason);

        return back()->with('status', 'application-declined');
    }

    /** The seat map: every territory in the group as held, backup only, waitlisted or open. */
    public function map(Request $request, Group $group): Response
    {
        $this->authorizeDecider($request, $group);
        $points = \App\Domains\Network\Seats\SeatMap::points($group);

        return Inertia::render('admin/groups/SeatMap', [
            'group' => ['slug' => $group->slug, 'name' => $group->name, 'territory' => $group->industry->territory_unit],
            'basePath' => $request->is('admin/*') ? "/admin/groups/{$group->slug}" : "/app/group/{$group->slug}",
            'points' => $points,
            'counts' => collect(['held', 'backup', 'waitlist', 'open'])->mapWithKeys(fn ($k) => [$k => collect($points)->where('state_of', $k)->count()]),
            'status' => session('status'),
            'note' => session('inviteNote'),
            'seo' => SeoData::private('Seat map · '.$group->name)->toArray(),
        ]);
    }

    /** Invite one or many teams to specific territories. */
    public function invite(Request $request, Group $group): RedirectResponse
    {
        $this->authorizeDecider($request, $group);
        $data = $request->validate(['rows' => ['required', 'array', 'min:1', 'max:'.\App\Domains\Network\Seats\InviteList::MAX_ROWS], 'rows.*.email' => ['required', 'email'], 'rows.*.city_id' => ['required', 'integer', 'exists:cities,id']]);
        /** @var list<array{email: string, city_id: int}> $rows */
        $rows = array_values(array_map(fn ($r) => ['email' => (string) $r['email'], 'city_id' => (int) $r['city_id']], (array) $data['rows']));
        $result = app(\App\Domains\Network\Seats\SeatInvites::class)->send($group, $rows, $this->user($request));
        $note = "{$result['sent']} invitation(s) sent.".($result['skipped'] === [] ? '' : ' Skipped: '.implode('; ', $result['skipped']).'.');

        return back()->with('status', 'invites-sent')->with('inviteNote', $note);
    }

    /** Upload a list (CSV: email, city, state): see what each row would do before sending anything. */
    public function previewInvites(Request $request, Group $group): \Illuminate\Http\JsonResponse
    {
        $this->authorizeDecider($request, $group);
        $file = $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']])['file'];

        return response()->json(app(\App\Domains\Network\Seats\InviteList::class)->preview($group, (string) file_get_contents($file->getRealPath())));
    }

    /** Public invitation page: shows the seat, then sign in (or create an account) to accept. */
    public function invitation(Request $request, string $token): Response
    {
        if ($request->user() === null) {
            // After signing in or creating an account, bring them straight back here.
            $request->session()->put('url.intended', url('/invites/'.$token));
        }
        $invite = app(\App\Domains\Network\Seats\SeatInvites::class)->find($token);
        $seat = $invite ? \App\Domains\Network\Seats\Models\Seat::query()->with('group')->find((int) $invite->seat_id) : null;

        return Inertia::render('Invitation', [
            'invite' => $invite && $seat ? ['token' => $token, 'email' => (string) $invite->email, 'territory' => $seat->territory_name, 'group' => $seat->group->name, 'industry' => $seat->group->industry->name,
                'price' => \App\Domains\Referrals\SharingReward::settings($seat->group)['fee'], 'freeDays' => \App\Domains\Referrals\SharingReward::settings($seat->group)['free_days'], 'expires' => (string) $invite->expires_at] : null,
            'billing' => $seat !== null && $request->user() instanceof User ? self::billing(Team::of($request->user()), $seat->group) : null,
            'seo' => (new SeoData(title: 'Your invitation', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $invite = app(\App\Domains\Network\Seats\SeatInvites::class)->find($token);
        $seat = $invite ? \App\Domains\Network\Seats\Models\Seat::query()->with('group')->find((int) $invite->seat_id) : null;
        self::requireCard(Team::of($this->user($request)) ?? Team::forLeader($this->user($request)), $seat?->group);
        $outcome = app(\App\Domains\Network\Seats\SeatInvites::class)->accept($token, $this->user($request));

        return redirect()->to('/app')->with('status', $outcome === 'primary' ? 'seat-claimed' : 'application-approved-'.$outcome);
    }

    /**
     * What a claim screen (apply, invitation, waitlist offer) says about paying: the card on file (or none yet), and
     * when the first charge would be if the seat started today. Billing is monthly in arrears, so it's the 1st of the
     * month after the trial ends.
     *
     * @return array{stripeKey: ?string, card: array{brand: string, last4: string, payer: string}|null, freeDays: int, price: int, unit: string, firstCharge: string, free: bool, needsBroker: bool, reward: bool, rule: ?string, smallGroup: bool, smallGroupTeams: int}
     */
    public static function billing(?Team $team, Group $group): array
    {
        $stripe = app(\App\Domains\Platform\Payments\Stripe::class);
        $s = \App\Domains\Referrals\SharingReward::settings($group);
        $reward = \App\Domains\Referrals\SharingReward::on($group);

        return [
            'stripeKey' => $stripe->connected() ? $stripe->publishableKey() : null,
            'card' => $team !== null ? \App\Domains\Billing\BillingAccounts::cardFor($team) : null,
            'freeDays' => $s['free_days'], 'price' => $s['fee'],
            'unit' => ['city' => 'city', 'county' => 'county', 'metro' => 'metro area', 'state' => 'state'][$group->industry->territory_unit] ?? 'city',
            'firstCharge' => now()->addDays($s['free_days'])->addMonthNoOverflow()->startOfMonth()->toFormattedDateString(),
            'free' => $s['free_join'], 'needsBroker' => $group->industry->needs_broker,
            'reward' => $reward, 'rule' => $reward ? \App\Domains\Referrals\SharingReward::text($group) : null,
            'smallGroup' => \App\Domains\Referrals\SharingReward::smallGroup($group), 'smallGroupTeams' => $s['small_group_teams'],
        ];
    }

    /**
     * The brokerage the team already gave (a declined or expired one doesn't count: the team gives it again).
     *
     * @return array{onFile: bool, brokerageName: ?string, brokerName: ?string, status: ?string}
     */
    public static function brokerOnFile(?Team $team): array
    {
        $row = $team !== null ? \App\Domains\Network\Brokers\Brokers::current($team) : null;
        $on = $row !== null && in_array($row->status, ['draft', 'pending', 'approved'], true);

        return ['onFile' => $on, 'brokerageName' => $on ? (string) $row->brokerage_name : null, 'brokerName' => $on ? (string) $row->broker_name : null, 'status' => $on ? (string) $row->status : null];
    }

    /** With payments on, a seat can't be claimed (applied for, or accepted from an invitation or offer) without a card, unless the group is free to join. */
    public static function requireCard(Team $team, ?Group $group = null): void
    {
        if ($group !== null && \App\Domains\Referrals\SharingReward::settings($group)['free_join']) {
            return;
        }
        if (app(\App\Domains\Platform\Payments\Stripe::class)->connected() && \App\Domains\Billing\BillingAccounts::cardFor($team) === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['card' => 'Add a card to claim this seat. It isn’t charged during your free days.']);
        }
    }

    private function authorizeDecider(Request $request, Group $group): void
    {
        $u = $this->user($request);
        abort_unless($group->isOwnedBy($u) || ($u->isStaff() && $u->can('groups.manage') && (! \App\Domains\Identity\StaffTwoFactor::required() || $u->hasTwoFactorEnabled())), 403);
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
