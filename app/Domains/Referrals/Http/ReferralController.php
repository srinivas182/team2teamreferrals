<?php

declare(strict_types=1);

namespace App\Domains\Referrals\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Referral;
use App\Domains\Referrals\Referrals;
use App\Domains\Referrals\Visibility;
use App\Domains\Seo\SeoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class ReferralController
{
    public function __construct(private readonly Referrals $referrals, private readonly IndustryTemplates $templates) {}

    public function create(Request $request): Response
    {
        $user = $this->user($request);
        $groups = $this->referrals->groupsFor($user);
        $firstTime = ! DB::table('onboarding_nudges')->where(['user_id' => $user->id, 'kind' => 'refresher'])->exists();

        return Inertia::render('app/referrals/Send', [
            'groups' => array_map(fn (Group $g) => [
                'slug' => $g->slug, 'name' => $g->name, 'industry' => $g->industry->name, 'terms' => $g->industry->terms(),
                'form' => $this->templates->resolve('form', $g->industry, $g->id)['body'], 'consent' => Referrals::consentText($g),
                'blocked' => app(\App\Domains\Network\Training\Training::class)->blocks($user, $g), 'trainingUrl' => '/app/training/'.$g->industry->slug,
                'canText' => $g->industry->client_texting_approved,
                // Real estate: the sender reads and signs the agreement (on the receiving city's form) before it's sent.
                'signs' => \App\Domains\Referrals\BrokerAgreements::applies($g),
                // The fee the sender asks for: the network's default, changeable inside its range.
                'fee' => ($d = \App\Domains\Referrals\Fees::groupDefault($g)) !== null && $d['type'] === 'percent' ? ['default' => $d['value'] / 100, 'range' => array_map(fn (int $v) => $v / 100, \App\Domains\Referrals\Fees::range($g))] : null,
            ], $groups),
            'refresher' => $firstTime && $groups !== [] ? $groups[0]->industry->slug : null,
            // From a team's public profile: their network and city chosen already.
            'prefill' => ($draft = $this->draftFor($request)) !== null ? $draft : (($city = City::query()->with('state')->find((int) $request->query('city'))) && collect($groups)->contains('slug', (string) $request->query('group'))
                ? ['group' => (string) $request->query('group'), 'cityId' => $city->id, 'cityName' => $city->name.', '.$city->state->code, 'fromProfile' => $request->query('from') ? (string) $request->query('from') : null] : null),
            'seo' => SeoData::private('Send a referral')->toArray(),
        ]);
    }

    /** @return array<string, mixed>|null a pending draft of this member's, as send-form values */
    private function draftFor(Request $request): ?array
    {
        $dr = $request->query('draft') ? DB::table('referral_drafts')->where(['ulid' => (string) $request->query('draft'), 'user_id' => $this->user($request)->id, 'status' => 'pending'])->first() : null;
        if ($dr === null) {
            return null;
        }
        $city = $dr->city_id ? City::query()->with('state')->find((int) $dr->city_id) : null;

        return ['group' => (string) (DB::table('groups')->where('id', $dr->group_id)->value('slug') ?? ''), 'cityId' => $city !== null ? $city->id : 0, 'cityName' => $city ? $city->name.', '.$city->state->code : '',
            'draft' => (string) $dr->ulid, 'notes' => (string) ($dr->notes ?? ''), 'review' => json_decode((string) $dr->review, true) ?: [], 'aiUsed' => (bool) $dr->ai_used,
            // Answers the chat bot collected, plus the client's details.
            'answers' => [...(array) json_decode((string) ($dr->answers ?? '[]'), true), ...array_filter(['client_name' => $dr->client_name, 'client_phone' => $dr->client_phone, 'client_email' => $dr->client_email])]];
    }

    /** Portal → Drafts: the member's intake address, and drafts waiting to be checked and sent. */
    public function drafts(Request $request): Response
    {
        $user = $this->user($request);

        $intake = app(\App\Domains\Platform\Modules\Modules::class)->enabled('ai_intake');

        return Inertia::render('app/Drafts', [
            // The AI tools (forwarding, voice notes, card scans) only when that module is on; saved referrals always.
            'intake' => $intake,
            'address' => $intake ? \App\Domains\Referrals\Intake\IntakeAddress::for($user) : null,
            // A voice note just transcribed: shown for the member to check and edit before the draft is made.
            'transcript' => ($t = DB::table('intake_messages')->where(['id' => (int) $request->query('transcript'), 'user_id' => $user->id, 'channel' => 'voice', 'status' => 'received'])->first()) !== null
                ? ['id' => (int) $t->id, 'text' => (string) $t->body] : null,
            'drafts' => DB::table('referral_drafts as d')->leftJoin('intake_messages as m', 'm.id', '=', 'd.intake_id')->where(['d.user_id' => $user->id, 'd.status' => 'pending'])->orderByDesc('d.id')
                ->get(['d.ulid', 'd.client_name', 'd.created_at', 'd.expires_at', 'd.review', 'm.channel', 'm.subject'])
                ->map(fn ($x) => ['id' => (string) $x->ulid, 'client' => $x->client_name, 'channel' => $x->channel !== null ? (string) $x->channel : null, 'subject' => $x->subject, 'at' => substr((string) $x->created_at, 0, 16),
                    'expires' => substr((string) $x->expires_at, 0, 10), 'toCheck' => count((array) json_decode((string) $x->review, true))])->values(),
            'status' => session('status'),
            'seo' => SeoData::private($intake ? 'Drafts' : 'Saved referrals')->toArray(),
        ]);
    }

    public function discardDraft(Request $request, string $draft): RedirectResponse
    {
        $dr = DB::table('referral_drafts')->where(['ulid' => $draft, 'user_id' => $this->user($request)->id, 'status' => 'pending'])->first();
        abort_if($dr === null, 404);
        DB::table('referral_drafts')->where('id', $dr->id)->update(['status' => 'discarded', 'updated_at' => now()]);
        $this->forgetWaiting($request);
        DB::table('intake_messages')->where('id', $dr->intake_id)->update(['body' => null, 'subject' => null, 'media_path' => null, 'purged_at' => now()]);

        return back()->with('status', 'draft-discarded');
    }

    /** Smart routing preview: who will receive it, before sending. */
    public function preview(Request $request): JsonResponse
    {
        $d = $request->validate(['group' => ['required', 'exists:groups,slug'], 'city_id' => ['required', 'integer', 'exists:cities,id'],
            'radius' => ['nullable', 'integer', 'in:'.implode(',', \App\Domains\Referrals\Assist\Matches::RADII)]]);
        $r = $this->referrals->route(Group::query()->where('slug', $d['group'])->firstOrFail(), City::query()->findOrFail((int) $d['city_id']));
        $team = $r['team'];
        // Average time to accept over the last 50 accepted referrals (computed in PHP so it works on any database).
        $times = $team ? Referral::query()->where('receiver_team_id', $team->id)->whereNotNull('accepted_at')->latest('accepted_at')->limit(50)->get(['created_at', 'accepted_at'])
            ->map(fn (Referral $x) => $x->created_at->diffInMinutes($x->accepted_at)) : collect();
        $avg = $times->isEmpty() ? null : $times->avg();

        $group = Group::query()->where('slug', $d['group'])->firstOrFail();

        return response()->json(['territory' => $r['territory'], 'team' => $team?->name, 'role' => $team ? $r['role'] : null, 'backup' => $r['role'] === 'holder' ? $r['seat']->backup?->name : null,
            'avgAcceptMinutes' => is_numeric($avg) ? (int) round((float) $avg) : null,
            // The city's team isn't taking new referrals here right now (inactive in this network, or no card): say so,
            // without the reason, which is private to them.
            'holderInactive' => ($seat = $r['seat'])->referral_paused_at !== null || $seat->card_paused_at !== null ? $seat->primary?->name : null,
            // Real estate referrals never wait for a form any more: without the brokerage's own, the standard agreement is used.
            'needsForm' => false,
            // No one to receive it here: the best nearby seat holders in this network.
            'matches' => $team === null ? \App\Domains\Referrals\Assist\Matches::nearby($group, (int) $d['city_id'], Team::of($this->user($request))?->id, (int) ($d['radius'] ?? \App\Domains\Referrals\Assist\Matches::MILES)) : [],
            'radius' => (int) ($d['radius'] ?? \App\Domains\Referrals\Assist\Matches::MILES), 'radii' => \App\Domains\Referrals\Assist\Matches::RADII]);
    }

    /** Nobody can take referrals in the city right now: save this one, and tell the sender when someone can. */
    public function wait(Request $request): RedirectResponse
    {
        $d = $request->validate(['group' => ['required', 'exists:groups,slug'], 'city_id' => ['required', 'integer', 'exists:cities,id'], 'answers' => ['required', 'array'],
            'notes' => ['nullable', 'string', 'max:2000']]);
        $group = Group::query()->where('slug', $d['group'])->firstOrFail();
        $city = City::query()->findOrFail((int) $d['city_id']);
        $route = $this->referrals->route($group, $city);
        if ($route['team'] !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['city_id' => "{$route['team']->name} can take it now. Send it."]);
        }
        app(\App\Domains\Network\Seats\SeatWaits::class)->wait($this->user($request), $group, $city, $route['seat'], (array) $d['answers'], $d['notes'] ?? null);

        return redirect('/app/drafts')->with('status', "Saved. We’ll tell you as soon as a team can take referrals in {$route['territory']}.");
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'group' => ['required', 'exists:groups,slug'], 'city_id' => ['required', 'integer', 'exists:cities,id'], 'answers' => ['required', 'array'],
            'consent' => ['accepted'], 'notes' => ['nullable', 'string', 'max:2000'], 'confirm_duplicate' => ['boolean'], 'text_client' => ['boolean'],
            'from_profile' => ['nullable', 'string', 'max:80'],
            'draft' => ['nullable', 'string', 'size:26'], 'client_city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'agreement_name' => ['nullable', 'string', 'max:160'], 'agreement_consent' => ['nullable', 'boolean'], 'agreement_hash' => ['nullable', 'string', 'size:64'],
            'fee_percent' => ['nullable', 'numeric', 'min:0.5', 'max:90'],
        ], ['consent.accepted' => 'Your client must agree to be contacted before you send a referral.']);
        $user = $this->user($request);
        $group = Group::query()->where('slug', $d['group'])->firstOrFail();
        $city = City::query()->findOrFail((int) $d['city_id']);
        $feeBp = isset($d['fee_percent']) ? (int) round((float) $d['fee_percent'] * 100) : null;
        if ($feeBp !== null) {
            \App\Domains\Referrals\Fees::mustBeInRange($group, 'percent', $feeBp, 'fee_percent');
        }
        // Real estate: the sender reads and signs the agreement (on the receiving city's form) before it's sent.
        $signs = \App\Domains\Referrals\BrokerAgreements::applies($group);
        if ($signs) {
            if (trim((string) ($d['agreement_name'] ?? '')) === '' || empty($d['agreement_consent']) || empty($d['agreement_hash'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['agreement' => 'Read the referral agreement, then type your name and agree to sign, to send.']);
            }
            $route = $this->referrals->route($group, $city);
            $read = $route['team'] !== null ? app(\App\Domains\Referrals\BrokerAgreements::class)->preview($user, $group, $route['seat'], $route['team'], (string) ($d['answers']['client_name'] ?? 'Client'), $feeBp)['hash'] : null;
            if ($read !== null && ! hash_equals($read, (string) $d['agreement_hash'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['agreement' => 'The agreement changed while you were reading it (the receiving team or the fee changed). Please read it again.']);
            }
        }
        $r = $this->referrals->send($user, $group, $city, (array) $d['answers'], true, $d['notes'] ?? null, (bool) ($d['confirm_duplicate'] ?? false), (bool) ($d['text_client'] ?? false),
            clientCity: ! empty($d['client_city_id']) ? City::query()->find((int) $d['client_city_id']) : null, feeBasisPoints: $feeBp);
        if ($r['duplicate']) {
            return back()->with('duplicate', true);
        }
        if ($signs) {
            app(\App\Domains\Referrals\BrokerAgreements::class)->senderSigns($r['referral'], $user, (string) $d['agreement_name'], (string) $request->ip(), (string) $request->userAgent());
        }
        DB::table('onboarding_nudges')->insertOrIgnore(['user_id' => $user->id, 'kind' => 'refresher', 'sent_at' => now()]);
        // Sent from a draft: mark it sent, and delete the original email, audio or photo now rather than in 14 days.
        if (! empty($d['draft']) && ($dr = DB::table('referral_drafts')->where(['ulid' => (string) $d['draft'], 'user_id' => $user->id, 'status' => 'pending'])->first()) !== null) {
            DB::table('referral_drafts')->where('id', $dr->id)->update(['status' => 'sent', 'referral_id' => $r['referral']->id, 'updated_at' => now()]);
            $this->forgetWaiting($request);
            if ($dr->intake_id && ($media = DB::table('intake_messages')->where('id', $dr->intake_id)->value('media_path'))) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete((string) $media);
            }
            DB::table('intake_messages')->where('id', $dr->intake_id)->update(['body' => null, 'subject' => null, 'media_path' => null, 'purged_at' => now()]);
        }
        // Sent from a team's public profile: it counts for that team's profile analytics, if it reached them.
        if (! empty($d['from_profile']) && ($profileTeam = Team::query()->where('slug', (string) $d['from_profile'])->first()) !== null
            && $r['referral']->receiver_team_id === $profileTeam->id) {
            \App\Domains\Network\Profiles\PublicProfiles::count($profileTeam, 'referral');
        }

        return redirect()->to('/app/referrals/'.$r['referral']->ulid)->with('status', 'referral-sent');
    }

    /** One inbox: referrals sent to the team, plus leads, drafts and open requests waiting for someone. */
    public function inbox(Request $request): Response
    {
        $user = $this->user($request);
        $team = Team::of($user);
        $others = $team !== null ? app(\App\Domains\Referrals\InboxSources::class)->items($team, $user) : [];

        return $this->list($request, 'receiver_team_id', 'app/referrals/Inbox', 'Inbox', [
            'others' => $others,
            'kinds' => collect(\App\Domains\Referrals\InboxSources::KINDS)->map(fn ($label, $kind) => ['kind' => $kind, 'label' => $label,
                'count' => count(array_filter($others, fn ($o) => $o['kind'] === $kind))])->values()->all(),
        ]);
    }

    /** The inbox badge counts leads and drafts; refresh it once one is dealt with. */
    private function forgetWaiting(Request $request): void
    {
        $user = $this->user($request);
        if (($team = Team::of($user)) !== null) {
            \App\Domains\Referrals\InboxSources::forget($team, $user);
        }
    }

    public function sent(Request $request): Response
    {
        return $this->list($request, 'sender_team_id', 'app/referrals/Sent', 'Sent');
    }

    public function show(Request $request, Referral $referral): Response
    {
        $user = $this->user($request);
        abort_unless($this->referrals->canView($referral, $user), 404);
        $referral->load(['group.industry', 'seat', 'sender', 'receiver']);
        $team = Team::of($user);
        $isReceiver = $team?->id === $referral->receiver_team_id;
        $form = collect($this->templates->resolve('form', $referral->group->industry, $referral->group_id)['body'])->keyBy('key');
        // The receiver sees sensitive details (contact info) only after accepting.
        $hide = $isReceiver && $referral->status !== 'accepted';
        if ($team !== null) {
            \App\Domains\Referrals\Conversations::markRead($referral, $team);
        }
        $seenUpTo = $team !== null ? \App\Domains\Referrals\Conversations::otherRead($referral, $team) : 0;
        // The receiver sees file names only until they accept (like contact details).
        $files = \App\Domains\Referrals\Attachments::forViewer($referral, $hide);

        return Inertia::render('app/referrals/Show', [
            'referral' => [
                'id' => $referral->ulid, 'status' => $referral->status, 'territory' => $referral->seat->territory_name, 'group' => $referral->group->name,
                'sender' => $referral->sender->name, 'receiver' => $referral->receiver?->name, 'routedTo' => $referral->routed_to,
                'respondBy' => $referral->respond_by->toIso8601String(), 'client' => $hide ? $referral->shortClientName() : $referral->client_name, 'notes' => $referral->notes,
                'consentText' => $referral->consent_text, 'consentAt' => $referral->consent_at->toIso8601String(), 'declineReason' => $referral->decline_reason,
                'clientConfirmed' => $referral->client_confirmed_at?->toIso8601String(), 'consentRequested' => $referral->consent_requested_at !== null,
                'canAskClient' => $team?->id === $referral->sender_team_id && Referrals::canTextClient($referral),
                'answers' => collect($referral->answers)->map(fn ($v, $k) => ['label' => (string) ($form[$k]['label'] ?? $k), 'value' => $hide && ($form[$k]['sensitive'] ?? false) ? null : $v])->values(),
            ],
            'isReceiver' => $isReceiver,
            // Sent to this team from a nearby city that has no team of its own.
            'outOfArea' => $referral->client_city_id !== null ? ['city' => City::label((int) $referral->client_city_id), 'miles' => $referral->distance_miles] : null,
            'canDecline' => $isReceiver && $team !== null && Visibility::seesAll($team, $user),
            'canMarkNotReal' => \App\Domains\Referrals\NotRealClients::canMark($referral, $user),
            'notReal' => $referral->invalid_at !== null ? ['reason' => \App\Domains\Referrals\NotRealClients::REASONS[$referral->invalid_reason] ?? (string) $referral->invalid_reason,
                'note' => (string) $referral->invalid_note, 'disputed' => $referral->invalid_disputed_at !== null] : null,
            'notRealReasons' => \App\Domains\Referrals\NotRealClients::REASONS,
            // For a member looking at a waiting referral: how the team shares it.
            'acceptNote' => $isReceiver && $referral->status === 'sent' && $team !== null && ! Visibility::seesAll($team, $user)
                ? ($referral->offered_user_id === $user->id && $referral->offered_until !== null
                    ? 'It’s your turn on this '.$referral->group->industry->terms()['client'].' until '.$referral->offered_until->timezone($user->timezone)->format('g:i a').'. After that it goes to the next person.'
                    : 'The first person in your team to accept gets this '.$referral->group->industry->terms()['client'].'.')
                : null,
            // Leaders and assistants can give a waiting referral to a teammate.
            'assignTo' => $isReceiver && $referral->status === 'sent' && $team !== null && Visibility::seesAll($team, $user)
                ? $team->members()->orderBy('first_name')->get()->map(fn (User $m) => ['id' => $m->ulid, 'name' => $m->name])->values() : [],
            'acceptedBy' => $isReceiver && $referral->receiver_user_id !== null ? User::query()->find($referral->receiver_user_id)?->name : null,
            'agreement' => $this->agreementFor($referral, $user),
            'pipeline' => $referral->status === 'accepted' ? [
                'stages' => app(\App\Domains\Referrals\Pipeline::class)->stages($referral), 'current' => $referral->stage,
                'canWork' => $isReceiver, 'firstContact' => $referral->first_contact_at?->toIso8601String(),
                'firstContactDue' => $referral->accepted_at?->copy()->addHours((int) $referral->group->rule('first_contact_hours'))->toIso8601String(),
                'askEarnings' => app(\App\Domains\Referrals\Pipeline::class)->feeIsPercent($referral), 'earnings' => $referral->earnings_cents !== null ? $referral->earnings_cents / 100 : null,
                'closingDate' => $referral->closing_date?->toDateString(), 'closingValue' => $referral->closing_value_cents !== null ? $referral->closing_value_cents / 100 : null, 'lostReason' => $referral->lost_reason,
                'canNudge' => $team?->id === $referral->sender_team_id && $referral->closed_at === null && ($referral->last_nudged_at === null || $referral->last_nudged_at->lte(now()->subDays(\App\Domains\Referrals\Pipeline::NUDGE_EVERY_DAYS))),
                'nextNudge' => $referral->last_nudged_at?->copy()->addDays(\App\Domains\Referrals\Pipeline::NUDGE_EVERY_DAYS)->toIso8601String(),
            ] : null,
            'messages' => DB::table('referral_messages')->join('users', 'users.id', '=', 'referral_messages.user_id')->join('teams', 'teams.id', '=', 'referral_messages.team_id')
                ->where('referral_id', $referral->id)->orderBy('referral_messages.id')->get(['referral_messages.id', 'referral_messages.body', 'referral_messages.created_at', 'referral_messages.team_id', 'users.first_name', 'teams.name as team'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'mine' => (int) $m->team_id === $team?->id, 'seen' => (int) $m->team_id === $team?->id && (int) $m->id <= $seenUpTo, 'who' => "{$m->first_name} · {$m->team}", 'when' => (string) $m->created_at,
                    'body' => $hide ? Referral::maskContacts((string) $m->body) : (string) $m->body, 'files' => $files[(int) $m->id] ?? []]),
            'closing' => $referral->closed_at === null ? null : (function () use ($referral, $team, $user) {
                $mine = $team?->id === $referral->sender_team_id ? 'sender' : ($team?->id === $referral->receiver_team_id ? 'receiver' : null);
                $ratings = DB::table('referral_ratings')->where('referral_id', $referral->id)->get()->keyBy('rater');
                $role = $team?->roleOf($user);

                return [
                    'status' => $referral->close_status, 'dispute' => $referral->close_dispute,
                    'canConfirm' => $mine === 'sender' && in_array($role, ['leader', 'assistant'], true) && in_array($referral->close_status, ['awaiting', 'disputed'], true),
                    'mySide' => $mine,
                    'myRating' => $mine && isset($ratings[$mine]) ? ['stars' => (int) $ratings[$mine]->stars, 'comment' => $ratings[$mine]->comment, 'editable' => now()->lte((string) $ratings[$mine]->editable_until)] : null,
                    'clientRated' => isset($ratings['client']),
                    'thanks' => $referral->thanks_note !== null ? ['note' => $referral->thanks_note, 'public' => $referral->thanks_public] : null,
                    'canThank' => $mine === 'receiver' && $referral->close_status !== null && $referral->thanks_note === null,
                ];
            })(),
            'fee' => $referral->group->industry->tier === \App\Domains\Network\Industries\Tier::Open ? $this->feeFor($referral, $team, $user) : null,
            'nurture' => [
                'temperature' => $referral->temperature, 'nextAt' => $referral->nurture_next_at, 'protectedUntil' => $referral->protection_until,
                'canCheckIn' => $team?->id === $referral->receiver_team_id && $referral->status === 'accepted' && $referral->closed_at === null,
                'touchpoints' => DB::table('nurture_touchpoints')->where('referral_id', $referral->id)->where('kind', '!=', 'prompt')->orderByDesc('id')->limit(12)->get(['kind', 'source', 'note', 'created_at'])
                    ->map(fn ($t) => ['kind' => (string) $t->kind, 'source' => (string) $t->source, 'note' => $t->note, 'at' => substr((string) $t->created_at, 0, 10)]),
            ],
            // The receiver's AI summary: loaded after the page so it never slows it down (null when AI is unavailable).
            'aiSummary' => Inertia::defer(fn () => app(\App\Domains\Referrals\LeadSummary::class)->for($referral, $user)),
            // Suggestions: next actions and the close-likelihood score are for the receiving team only; drafts for both.
            'assist' => (function () use ($referral, $user) {
                $team = Team::of($user);
                $receiving = $team !== null && $team->id === $referral->receiver_team_id;

                return ['actions' => $team !== null ? \App\Domains\Referrals\Assist\NextActions::for($referral, $team) : [],
                    'score' => $receiving ? \App\Domains\Referrals\Assist\CloseLikelihood::for($referral) : null,
                    'drafts' => app(\App\Domains\Platform\Modules\Modules::class)->enabled('ai_drafts'),
                    'canDraftClient' => $receiving && $referral->status === 'accepted', 'tones' => \App\Domains\Referrals\Assist\Drafts::TONES,
                    'reasons' => AssistController::DISMISS_REASONS, 'draft' => session('draft')];
            })(),
            // Couldn't be placed (declined or expired with no backup): the sender can send it on to a nearby match.
            'matches' => in_array($referral->status, ['declined', 'expired'], true) && Team::of($user)?->id === $referral->sender_team_id
                ? \App\Domains\Referrals\Assist\Matches::nearby($referral->group, $referral->seat->territory_id, $referral->sender_team_id) : [],
            'introduction' => $referral->introduced_from_group_id !== null ? ['from' => (string) DB::table('groups')->where('id', $referral->introduced_from_group_id)->value('name'),
                'explanation' => \App\Domains\Referrals\Introductions::feeExplanation(\App\Domains\Referrals\Introductions::fromIndustry($referral), $referral->group->industry)] : null,
            'muted' => \App\Domains\Referrals\Conversations::muted($referral, $user),
            'quickReplies' => $team !== null ? \App\Domains\Referrals\Conversations::quickReplies($team) : [],
            'clientLink' => $team?->id === $referral->sender_team_id && $referral->client_token ? url('/r/'.$referral->client_token) : null,
            'terms' => $referral->group->industry->terms(),
            'timeline' => DB::table('referral_events')->leftJoin('teams', 'teams.id', '=', 'referral_events.team_id')->where('referral_id', $referral->id)->orderBy('referral_events.id')
                ->get(['referral_events.event', 'referral_events.created_at', 'referral_events.meta', 'teams.name as team'])
                ->map(fn ($e) => ['event' => (string) $e->event, 'when' => (string) $e->created_at, 'team' => $e->team, 'meta' => $e->meta ? json_decode((string) $e->meta, true) : null]),
            'status' => session('status'),
            'seo' => SeoData::private('Referral')->toArray(),
        ]);
    }

    /** Download an attachment: signed short-lived link, a member of either team, scanned clean, and after accepting. */
    public function attachment(Request $request, Referral $referral, int $attachment): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $user = $this->user($request);
        abort_unless($this->referrals->canView($referral, $user), 404);
        $a = DB::table('referral_attachments')->where(['id' => $attachment, 'referral_id' => $referral->id])->first();
        abort_if($a === null, 404);
        abort_if(Team::of($user)?->id === $referral->receiver_team_id && $referral->status !== 'accepted', 403, 'Files open after you accept the referral.');
        abort_unless(\App\Domains\Referrals\Attachments::openable($a), 423, 'This file is still being checked for viruses, or failed the check.');

        // Always a download (never rendered in the browser), and the browser must not guess the type.
        return \Illuminate\Support\Facades\Storage::disk('private')->download((string) $a->path, (string) $a->original_name, ['X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }

    public function confirmClose(Request $request, Referral $referral, \App\Domains\Referrals\Closing $closing): RedirectResponse
    {
        $closing->confirm($referral, $this->user($request));

        return back()->with('status', 'close-confirmed');
    }

    public function disputeClose(Request $request, Referral $referral, \App\Domains\Referrals\Closing $closing): RedirectResponse
    {
        $closing->dispute($referral, $this->user($request), (string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']])['reason']);

        return back()->with('status', 'close-disputed');
    }

    public function rate(Request $request, Referral $referral, \App\Domains\Referrals\Closing $closing): RedirectResponse
    {
        $d = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'aspects' => ['nullable', 'array'], 'aspects.*' => ['integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $aspects = array_intersect_key(array_map('intval', (array) ($d['aspects'] ?? [])), array_flip(['communication', 'speed', 'outcome', 'quality']));
        $closing->rate($referral, $this->user($request), (int) $d['stars'], $aspects, $d['comment'] ?? null);

        return back()->with('status', 'rated');
    }

    public function thank(Request $request, Referral $referral, \App\Domains\Referrals\Closing $closing): RedirectResponse
    {
        $closing->thank($referral, $this->user($request), (string) $request->validate(['note' => ['required', 'string', 'max:500']])['note']);

        return back()->with('status', 'thanked');
    }

    public function thanksPublic(Request $request, Referral $referral, \App\Domains\Referrals\Closing $closing): RedirectResponse
    {
        $closing->setThanksPublic($referral, $this->user($request), $request->boolean('public'));

        return back()->with('status', $request->boolean('public') ? 'thanks-public' : 'thanks-private');
    }

    /** The client's one optional question (public, private link, never indexed). */
    public function clientRate(string $token): Response
    {
        $r = Referral::query()->with('receiver')->where('client_rating_token_hash', hash('sha256', $token))->first();

        return Inertia::render('ClientRate', ['pro' => $r?->receiver?->name, 'token' => $r ? $token : null, 'seo' => (new SeoData(title: 'Rate your experience', description: 'Team to Team Referrals', index: false))->toArray()]);
    }

    public function clientRateStore(Request $request, string $token, \App\Domains\Referrals\Closing $closing): RedirectResponse
    {
        $d = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $closing->rateAsClient($token, (int) $d['stars'], $d['comment'] ?? null);

        return back()->with('status', 'client-rated');
    }

    public function nurtureCheckIn(Request $request, Referral $referral, \App\Domains\Referrals\Nurture $nurture): RedirectResponse
    {
        $d = $request->validate(['outcome' => ['required', 'in:still,ready,lost'], 'note' => ['nullable', 'string', 'max:1000'], 'next_on' => ['nullable', 'date', 'after:today', 'before:+13 months']]);
        $nurture->checkIn($referral, $this->user($request), (string) $d['outcome'], $d['note'] ?? null, $d['next_on'] ?? null);

        return back()->with('status', 'nurture-'.$d['outcome']);
    }

    /** Portal → Nurture: Future leads received (with check-ins) and sent (progress only, no client contact details). */
    public function nurtureList(Request $request): Response
    {
        $team = Team::of($this->user($request)) ?? Team::forLeader($this->user($request));
        $row = fn (Referral $r) => ['id' => $r->ulid, 'client' => $r->shortClientName(), 'territory' => $r->seat->territory_name, 'temperature' => $r->temperature,
            'nextAt' => $r->nurture_next_at, 'protectedUntil' => $r->protection_until, 'other' => $r->receiver_team_id === $team->id ? $r->sender->name : (string) $r->receiver?->name,
            'last' => DB::table('nurture_touchpoints')->where('referral_id', $r->id)->where('kind', '!=', 'prompt')->orderByDesc('id')->value('kind')];
        $base = fn () => Referral::query()->with(['seat', 'sender', 'receiver'])->where('status', 'accepted')->whereNull('closed_at')
            ->where(fn ($q) => $q->where('temperature', 'future')->orWhereIn('id', DB::table('nurture_touchpoints')->select('referral_id')));

        return Inertia::render('app/Nurture', [
            'received' => $base()->where('receiver_team_id', $team->id)->orderBy('nurture_next_at')->get()->map($row)->values(),
            'sent' => $base()->where('sender_team_id', $team->id)->orderBy('nurture_next_at')->get()->map($row)->values(),
            'seo' => SeoData::private('Nurture')->toArray(),
        ]);
    }

    /** The client's check-in from their portal: ready now, still planning, or no longer needed. */
    public function clientCheckIn(Request $request, string $token, \App\Domains\Referrals\Nurture $nurture): RedirectResponse
    {
        $r = Referral::query()->with(['group.industry', 'receiver.leader', 'sender.leader'])->where('client_token', $token)->firstOrFail();
        $nurture->clientCheckIn($r, (string) $request->validate(['answer' => ['required', 'in:ready,later,not_needed']])['answer']);

        return back()->with('status', 'client-checkin');
    }

    /** One-click stop for the client's check-in emails (signed link from the email). */
    public function stopClientEmails(string $token, \App\Domains\Referrals\Nurture $nurture): RedirectResponse
    {
        $nurture->stopClientEmails(Referral::query()->where('client_token', $token)->firstOrFail());

        return redirect('/r/'.$token)->with('status', 'client-emails-stopped');
    }

    /** Portal → Credits: every credit entry and the referral that earned it. */
    public function credits(Request $request): Response
    {
        $team = Team::of($this->user($request)) ?? Team::forLeader($this->user($request));
        $rows = DB::table('credit_ledger as l')->join('referrals as r', 'r.id', '=', 'l.referral_id')->join('groups as g', 'g.id', '=', 'l.group_id')
            ->where('l.team_id', $team->id)->orderBy('l.id')->get(['l.kind', 'l.credits', 'l.created_at', 'r.ulid', 'r.client_name', 'r.introduced_from_group_id', 'g.name as group']);
        $running = 0;
        $entries = $rows->map(function ($e) use (&$running) {
            $running += (int) $e->credits;

            return ['kind' => (string) $e->kind, 'credits' => (int) $e->credits, 'balance' => $running, 'at' => substr((string) $e->created_at, 0, 10),
                'referral' => (string) $e->ulid, 'client' => Referral::shorten((string) $e->client_name), 'group' => (string) $e->group, 'crossIndustry' => $e->introduced_from_group_id !== null];
        })->reverse()->values();

        return Inertia::render('app/Credits', ['entries' => $entries, 'giveGet' => \App\Domains\Referrals\Credits::giveGet($team), 'seo' => SeoData::private('Credits')->toArray()]);
    }

    /** Send an unplaced referral on to a nearby match: a copy, with the client's agreement to that business. */
    public function resend(Request $request, Referral $referral): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless(in_array($referral->status, ['declined', 'expired'], true) && Team::of($user)?->id === $referral->sender_team_id, 403);
        $d = $request->validate(['city_id' => ['required', 'integer'], 'consent' => ['accepted']], ['consent.accepted' => 'Confirm your client agrees to be referred to this team.']);
        $match = collect(\App\Domains\Referrals\Assist\Matches::nearby($referral->group, $referral->seat->territory_id, $referral->sender_team_id))->firstWhere('cityId', (int) $d['city_id']);
        abort_if($match === null, 422, 'That team is no longer a match.');
        $answers = [...(array) $referral->answers, 'client_name' => $referral->client_name, 'client_phone' => $referral->client_phone, 'client_email' => $referral->client_email];
        $r = $this->referrals->send($user, $referral->group, City::query()->findOrFail((int) $d['city_id']), $answers, true, $referral->notes, true);
        if ($r['referral'] === null) {
            return back()->with('status', 'duplicate');
        }
        DB::table('ai_suggestions')->insert(['team_id' => $referral->sender_team_id, 'user_id' => $user->id, 'referral_id' => $referral->id, 'kind' => 'match', 'key' => 'nearby', 'status' => 'used', 'created_at' => now(), 'updated_at' => now()]);

        return redirect()->to('/app/referrals/'.$r['referral']->ulid)->with('status', 'referral-sent');
    }

    /** Helpful or not: feedback on one AI output, from the team it was made for. */
    public function aiFeedback(Request $request): RedirectResponse
    {
        $d = $request->validate(['usage_id' => ['required', 'integer'], 'rating' => ['required', 'in:1,-1']]);
        $usage = DB::table('ai_usage_logs')->where('id', $d['usage_id'])->first();
        abort_unless($usage !== null && (int) $usage->team_id === Team::of($this->user($request))?->id, 403);
        DB::table('ai_feedback')->updateOrInsert(['usage_id' => $usage->id, 'user_id' => $this->user($request)->id], ['rating' => (int) $d['rating'], 'created_at' => now()]);

        return back()->with('status', 'ai-feedback');
    }

    public function mute(Request $request, Referral $referral): RedirectResponse
    {
        abort_unless($this->referrals->canView($referral, $this->user($request)), 404);
        $on = \App\Domains\Referrals\Conversations::toggleMute($referral, $this->user($request));

        return back()->with('status', $on ? 'thread-muted' : 'thread-unmuted');
    }

    public function quickReplies(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $team = Team::of($user);
        abort_unless($team !== null && in_array($team->roleOf($user), ['leader', 'assistant'], true), 403);
        // Blank lines arrive as null (ConvertEmptyStringsToNull) and are simply skipped.
        $d = $request->validate(['replies' => ['present', 'array', 'max:20'], 'replies.*' => ['nullable', 'string', 'max:200']]);
        $replies = array_slice(array_values(array_filter(array_map(fn ($r) => trim((string) $r), (array) $d['replies']))), 0, 10);
        DB::table('teams')->where('id', $team->id)->update(['quick_replies' => $replies === [] ? null : json_encode($replies)]);

        return back()->with('status', 'quick-replies-saved');
    }

    public function search(Request $request): Response
    {
        $team = Team::of($this->user($request));
        $q = (string) $request->query('q', '');

        return Inertia::render('app/referrals/Search', ['q' => $q, 'results' => $team ? \App\Domains\Referrals\Conversations::search($team, $q, $this->user($request)) : [], 'seo' => SeoData::private('Search messages')->toArray()]);
    }

    public function logCall(Request $request, Referral $referral, \App\Domains\Referrals\Pipeline $pipeline): RedirectResponse
    {
        $pipeline->logCall($referral, $this->user($request), $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null);

        return back()->with('status', 'call-logged');
    }

    public function stage(Request $request, Referral $referral, \App\Domains\Referrals\Pipeline $pipeline): RedirectResponse
    {
        $d = $request->validate(['stage' => ['required', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:1000'], 'closing_date' => ['nullable', 'date'], 'closing_value' => ['nullable', 'numeric', 'min:0', 'max:1000000000'], 'earnings' => ['nullable', 'numeric', 'min:0', 'max:1000000000'], 'lost_reason' => ['nullable', 'string', 'max:500']]);
        $pipeline->move($referral, $this->user($request), (string) $d['stage'], $d['note'] ?? null, $d);

        return back()->with('status', 'stage-moved');
    }

    public function note(Request $request, Referral $referral, \App\Domains\Referrals\Pipeline $pipeline): RedirectResponse
    {
        $pipeline->note($referral, $this->user($request), (string) $request->validate(['note' => ['required', 'string', 'max:1000']])['note']);

        return back()->with('status', 'update-posted');
    }

    public function nudge(Request $request, Referral $referral, \App\Domains\Referrals\Pipeline $pipeline): RedirectResponse
    {
        $pipeline->nudge($referral, $this->user($request));

        return back()->with('status', 'nudged');
    }

    public function askClient(Request $request, Referral $referral): RedirectResponse
    {
        abort_unless(Team::of($this->user($request))?->id === $referral->sender_team_id, 403);
        $this->referrals->requestClientConsent($referral) || abort(422, 'This client can’t be texted (not approved for this industry, no mobile, already asked, or opted out).');

        return back()->with('status', 'client-asked');
    }

    /** The client's confirm screen from the text (a button, so link previews can't confirm on their behalf). */
    public function clientConsent(string $token): Response
    {
        $r = Referral::query()->with(['sender', 'seat', 'group.industry'])->where('consent_token_hash', hash('sha256', $token))->first();

        return Inertia::render('ClientConsent', [
            'request' => $r ? ['sender' => $r->sender->name, 'territory' => $r->seat->territory_name, 'pro' => $r->group->industry->terms()['pro'], 'firstName' => strtok($r->client_name, ' ') ?: 'there', 'token' => $token] : null,
            'seo' => (new SeoData(title: 'Confirm your introduction', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function clientConsentConfirm(string $token): RedirectResponse
    {
        $r = Referral::query()->where('consent_token_hash', hash('sha256', $token))->firstOrFail();
        $this->referrals->confirmClient($r, 'link');

        return redirect()->to('/r/'.$r->client_token);
    }

    public function message(Request $request, Referral $referral): RedirectResponse
    {
        abort_unless($this->referrals->canView($referral, $this->user($request)), 404);
        $d = $request->validate([
            'body' => ['nullable', 'required_without:files', 'string', 'max:4000'],
            'files' => ['nullable', 'array', 'max:'.config('attachments.max_files')],
            'files.*' => ['file', 'max:'.config('attachments.max_kb'), 'mimes:'.implode(',', (array) config('attachments.mimes'))],
        ], ['files.*.mimes' => 'Photos, PDFs, Word, Excel, CSV or text files only.', 'files.*.max' => 'Each file can be up to 10 MB.']);
        $this->referrals->message($referral, $this->user($request), (string) ($d['body'] ?? ''), array_values(array_filter((array) $request->file('files', []))));

        return back();
    }

    /** One-tap confirm screen from the email or text (the signature proves it's the receiver's link). */
    public function quick(Request $request, Referral $referral, int $team): Response
    {
        $referral->load(['seat', 'sender', 'group']);
        $valid = $referral->status === 'sent' && $referral->receiver_team_id === $team;

        return Inertia::render('ReferralQuickAccept', [
            'referral' => $valid ? ['client' => $referral->shortClientName(), 'territory' => $referral->seat->territory_name, 'sender' => $referral->sender->name, 'group' => $referral->group->name,
                'respondBy' => $referral->respond_by->toIso8601String(), 'action' => $request->fullUrl(), 'view' => url('/app/referrals/'.$referral->ulid)] : null,
            'seo' => (new SeoData(title: 'Accept referral', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function quickAccept(Request $request, Referral $referral, int $team): RedirectResponse
    {
        abort_unless($referral->status === 'sent' && $referral->receiver_team_id === $team, 410, 'This referral is no longer waiting for you.');
        // Real estate: accepting means reading and signing the agreement, so the one-tap link opens the referral to do that.
        if (\App\Domains\Referrals\BrokerAgreements::applies($referral->group)) {
            return redirect()->to('/app/referrals/'.$referral->ulid);
        }
        $t = Team::query()->findOrFail($team);
        // A teammate's own link (signed with their id) gives the referral to them; the leader's has no id.
        $u = $request->query('u') !== null ? User::query()->find((int) $request->query('u')) : null;
        $this->referrals->accept($referral, $u !== null && $t->roleOf($u) !== null ? $u : $t->leader);

        return redirect()->to('/app/referrals/'.$referral->ulid)->with('status', 'referral-accepted');
    }

    /** The client's private status page: who will contact them, their verified badges, and where things stand. */
    public function client(string $token): Response
    {
        $r = Referral::query()->with(['seat', 'receiver.leader', 'sender', 'group.industry'])->where('client_token', $token)->firstOrFail();
        $t = $r->group->industry->terms();
        $receiver = $r->receiver;

        return Inertia::render('ClientStatus', [
            'status' => $r->status, 'firstName' => strtok($r->client_name, ' ') ?: 'there', 'territory' => $r->seat->territory_name, 'sender' => $r->sender->name, 'pro' => $t['pro'],
            'receiver' => $receiver && $r->status === 'accepted' ? [
                'name' => $receiver->name, 'leader' => (string) strtok((string) $receiver->leader->first_name, ' '), 'bio' => $receiver->bio, 'serviceArea' => $receiver->service_area,
                'phone' => $receiver->phone, 'website' => $receiver->website, 'logo' => $receiver->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($receiver->logo_path) : null,
                'licenses' => DB::table('team_licenses')->join('states', 'states.id', '=', 'team_licenses.state_id')->where(['team_id' => $receiver->id, 'status' => 'verified'])->pluck('states.code')->unique()->values(),
                'trained' => app(\App\Domains\Network\Training\Training::class)->teamTrained($receiver),
            ] : null,
            'contactHours' => (int) $r->group->rule('first_contact_hours'),
            'token' => $token, 'consentAt' => $r->client_confirmed_at?->toFormattedDateString(), 'temperature' => $r->temperature,
            'canCheckIn' => $r->status === 'accepted' && $r->closed_at === null, 'flash' => session('status'),
            'emailsStopped' => $r->client_emails_stopped_at !== null,
            'stage' => $r->status === 'accepted' && $r->stage !== null ? (function () use ($r) {
                $st = app(\App\Domains\Referrals\Pipeline::class)->stage($r);

                return $st ? ['label' => (string) (($st['client_label'] ?? null) ?: $st['label']), 'kind' => $st['kind']] : null;
            })() : null,
            'seo' => (new SeoData(title: 'Your introduction', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function sign(Request $request, Referral $referral, \App\Domains\Referrals\ReferralAgreements $agreements): RedirectResponse
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:160'], 'consent' => ['accepted']], ['consent.accepted' => 'Please agree to sign electronically.']);
        abort_unless($this->referrals->canView($referral, $this->user($request)), 403);
        DB::table('referral_agreements')->where('referral_id', $referral->id)->value('flow') === 'broker'
            ? app(\App\Domains\Referrals\BrokerAgreements::class)->sign($referral, $this->user($request), (string) $d['name'], (string) $request->ip(), (string) $request->userAgent())
            : $agreements->sign($referral, $this->user($request), (string) $d['name'], (string) $request->ip(), (string) $request->userAgent());

        return back()->with('status', 'agreement-signed');
    }

    public function agreementPdf(Request $request, Referral $referral): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($this->referrals->canView($referral, $this->user($request)), 404);
        $path = DB::table('referral_agreements')->where(['referral_id' => $referral->id, 'status' => 'signed'])->value('pdf_path');
        abort_if(! is_string($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('private')->download($path, 'referral-agreement-'.$referral->ulid.'.pdf');
    }

    /** The referral form a real estate agreement adopts (the local form, or the broker's revised one). */
    public function agreementForm(Request $request, Referral $referral): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($this->referrals->canView($referral, $this->user($request)), 404);
        $a = DB::table('referral_agreements')->where(['referral_id' => $referral->id, 'flow' => 'broker'])->first();
        $f = $a !== null ? app(\App\Domains\Referrals\BrokerAgreements::class)->formFile($a) : null;
        abort_if($f === null, 404);

        return \Illuminate\Support\Facades\Storage::disk('private')->download($f['path'], $f['name']);
    }

    /** A brokerage's referral form (members read it before signing on it). */
    public function referralForm(int $form): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $f = DB::table('brokerage_forms')->where('id', $form)->first();
        abort_if($f === null, 404);

        return \Illuminate\Support\Facades\Storage::disk('private')->download((string) $f->file_path, (string) $f->file_name);
    }

    /**
     * Real estate: the receiving team's brokerage has no referral form yet. Save the referral as a draft and ask the
     * team's owner and broker for the form; the sender is told when they can send it.
     */
    public function formRequest(Request $request): RedirectResponse
    {
        $d = $request->validate(['group' => ['required', 'exists:groups,slug'], 'city_id' => ['required', 'integer', 'exists:cities,id'], 'answers' => ['required', 'array'],
            'notes' => ['nullable', 'string', 'max:2000']]);
        $user = $this->user($request);
        $group = Group::query()->where('slug', $d['group'])->firstOrFail();
        $city = City::query()->findOrFail((int) $d['city_id']);
        abort_unless(\App\Domains\Referrals\BrokerAgreements::applies($group), 404);
        $route = $this->referrals->route($group, $city);
        if ($route['team'] === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['city_id' => "No verified pro can take referrals in {$route['territory']} yet."]);
        }
        unset($user);
        // Every team now has an agreement (its brokerage's form or the standard one), so there's nothing to wait for.
        throw \Illuminate\Validation\ValidationException::withMessages(['agreement' => 'Their referral agreement is in place. Read it and send.']);
    }

    /** Real estate: the agreement the sender reads before sending, for this city's team and this client. */
    public function agreementPreview(Request $request): JsonResponse
    {
        $d = $request->validate(['group' => ['required', 'exists:groups,slug'], 'city_id' => ['required', 'integer', 'exists:cities,id'], 'client_name' => ['nullable', 'string', 'max:160'], 'fee_percent' => ['nullable', 'numeric', 'min:0.5', 'max:90']]);
        $group = Group::query()->where('slug', $d['group'])->firstOrFail();
        abort_unless(\App\Domains\Referrals\BrokerAgreements::applies($group), 404);
        $route = $this->referrals->route($group, City::query()->findOrFail((int) $d['city_id']));
        if ($route['team'] === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['city_id' => "No verified pro can take referrals in {$route['territory']} yet."]);
        }
        $p = app(\App\Domains\Referrals\BrokerAgreements::class)->preview($this->user($request), $group, $route['seat'], $route['team'], trim((string) ($d['client_name'] ?? '')) ?: 'Client', isset($d['fee_percent']) ? (int) round((float) $d['fee_percent'] * 100) : null);

        return response()->json($p + ['signer' => $this->user($request)->name]);
    }

    /**
     * The referral fee as both teams see it: the current fee, any open proposal, the history, the network's range, and
     * whether this person can still propose one (leaders and assistants, until the receiving team has accepted).
     *
     * @return array<string, mixed>
     */
    private function feeFor(Referral $referral, ?Team $team, User $user): array
    {
        $F = \App\Domains\Referrals\Fees::class;
        $fee = $F::forReferral($referral);
        $p = is_array($referral->fee_proposal) ? $referral->fee_proposal : null;
        $a = DB::table('referral_agreements')->where('referral_id', $referral->id)->first();
        $broker = $a !== null && ($a->flow ?? null) === 'broker';
        $open = $referral->status === 'sent' && ($a === null || ($a->receiver_signed_at === null && $a->status !== 'signed' && ($broker || $a->sender_signed_at === null)));
        $example = 2500000;

        return [
            'terms' => $F::describe($fee), 'custom' => $referral->fee_type !== null,
            'label' => $fee !== null ? $F::label($fee) : null, 'type' => $fee['type'] ?? null, 'value' => $fee['value'] ?? null,
            'range' => $F::range($referral->group),
            'example' => $fee !== null && $fee['type'] === 'percent' ? ['commission' => $example, 'amount' => (int) round($example * $fee['value'] / 10000)] : null,
            'proposal' => $p !== null ? [
                'text' => $F::describe(['type' => $p['type'], 'value' => (int) $p['value']]), 'label' => $F::label(['type' => (string) $p['type'], 'value' => (int) $p['value']]),
                'value' => (int) $p['value'], 'type' => (string) $p['type'], 'mine' => (int) $p['by'] === $team?->id, 'byName' => (string) ($p['by_name'] ?? ''), 'note' => $p['note'] ?? null, 'at' => $p['at'] ?? null,
                'exampleAmount' => $p['type'] === 'percent' ? (int) round($example * (int) $p['value'] / 10000) : null,
            ] : null,
            'history' => DB::table('referral_events as e')->leftJoin('users as u', 'u.id', '=', 'e.actor_id')->where('e.referral_id', $referral->id)
                ->whereIn('e.event', ['sent', 'fee_proposed', 'fee_agreed', 'fee_kept'])->orderBy('e.id')->get(['e.event', 'e.meta', 'e.created_at', 'u.first_name', 'u.last_name'])
                ->map(function ($e) {
                    $m = json_decode((string) $e->meta, true) ?: [];

                    return ['type' => (string) $e->event, 'at' => (string) $e->created_at, 'who' => trim($e->first_name.' '.$e->last_name), 'fee' => (string) ($m['fee'] ?? ''), 'note' => $m['note'] ?? null];
                })->filter(fn ($e) => $e['type'] !== 'sent' || $e['fee'] !== '')->values(),
            'canChange' => $open && in_array($team?->roleOf($user), ['leader', 'assistant'], true),
        ];
    }

    /** @return array<string, mixed>|null */
    private function agreementFor(Referral $referral, User $user): ?array
    {
        $a = DB::table('referral_agreements')->where('referral_id', $referral->id)->first();
        if ($a === null) {
            return null;
        }
        $team = Team::of($user);
        $side = $team?->id === $referral->sender_team_id ? 'sender' : ($team?->id === $referral->receiver_team_id ? 'receiver' : null);
        if ($a->flow === 'broker') {
            // Real estate: both agents sign (the receiver as part of accepting), then both brokers countersign by email.
            $broker = fn (string $b) => ['name' => $a->{$b.'_name'}, 'brokerage' => $a->{$b.'_brokerage'}, 'signedName' => $a->{$b.'_signed_name'}, 'at' => $a->{$b.'_signed_at'}];

            return [
                'flow' => 'broker', 'status' => (string) $a->status, 'version' => $a->version, 'summary' => [], 'sections' => $a->sections ? json_decode((string) $a->sections, true) : [],
                'sender' => ['name' => $a->sender_signed_name, 'at' => $a->sender_signed_at], 'receiver' => ['name' => $a->receiver_signed_name, 'at' => $a->receiver_signed_at],
                'brokers' => ['receiving' => $broker('receiving_broker'), 'sending' => $broker('sending_broker')],
                'form' => '/app/referrals/'.$referral->ulid.'/agreement-form.pdf', 'revised' => $a->revised_form_path !== null,
                'rejected' => $a->status === 'rejected' ? ['by' => $a->rejected_by === 'receiving_broker' ? 'the receiving broker' : 'the referring broker', 'reason' => $a->rejected_reason] : null,
                // Sign again (after a broker's revised form, or to confirm for a new receiving team); the receiver's first signature is part of accepting.
                'canSign' => $a->status === 'agents' && $side !== null && $a->{$side.'_signed_at'} === null && ($side === 'sender' || $referral->status === 'accepted'),
                'signerName' => $user->name,
                'pdf' => $a->status === 'signed' ? '/app/referrals/'.$referral->ulid.'/agreement.pdf' : null,
            ];
        }

        return [
            'status' => (string) $a->status, 'version' => $a->version, 'summary' => $a->summary ? json_decode((string) $a->summary, true) : [], 'sections' => $a->sections ? json_decode((string) $a->sections, true) : [],
            'sender' => ['name' => $a->sender_signed_name, 'at' => $a->sender_signed_at], 'receiver' => ['name' => $a->receiver_signed_name, 'at' => $a->receiver_signed_at],
            'canSign' => $a->status === 'pending' && $side !== null && $team?->leader_id === $user->id && $a->{$side.'_signed_at'} === null, 'signerName' => $user->name,
            'pdf' => $a->status === 'signed' ? '/app/referrals/'.$referral->ulid.'/agreement.pdf' : null,
        ];
    }

    public function accept(Request $request, Referral $referral): RedirectResponse
    {
        $d = $request->validate(['agreement_name' => ['nullable', 'string', 'max:160'], 'agreement_consent' => ['nullable', 'boolean']]);
        $this->referrals->accept($referral, $this->user($request), ['name' => (string) ($d['agreement_name'] ?? ''), 'consent' => (bool) ($d['agreement_consent'] ?? false),
            'ip' => (string) $request->ip(), 'device' => (string) $request->userAgent()]);

        return back()->with('status', 'referral-accepted');
    }

    /** The receiver: this accepted client isn't real (with what they tried). */
    public function notReal(Request $request, Referral $referral, \App\Domains\Referrals\NotRealClients $notReal): RedirectResponse
    {
        $d = $request->validate(['reason' => ['required', 'in:'.implode(',', array_keys(\App\Domains\Referrals\NotRealClients::REASONS))], 'note' => ['required', 'string', 'min:15', 'max:1000']],
            ['note.min' => 'Say what you tried (calls, texts, emails) in a sentence or two.']);
        $notReal->mark($referral, $this->user($request), $d['reason'], $d['note']);

        return back()->with('status', 'not-real-marked');
    }

    /** The sender asks the group owner to review a "not a real client" call. */
    public function disputeNotReal(Request $request, Referral $referral, \App\Domains\Referrals\NotRealClients $notReal): RedirectResponse
    {
        $notReal->dispute($referral, $this->user($request), (string) $request->validate(['why' => ['required', 'string', 'min:10', 'max:1000']])['why']);

        return back()->with('status', 'not-real-disputed');
    }

    /** The leader gives a waiting referral to a teammate. */
    public function assign(Request $request, Referral $referral): RedirectResponse
    {
        $member = User::query()->where('ulid', (string) $request->validate(['member' => ['required', 'string', 'size:26']])['member'])->firstOrFail();
        $this->referrals->assign($referral, $this->user($request), $member);

        return back()->with('status', 'referral-assigned');
    }

    public function decline(Request $request, Referral $referral): RedirectResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Tell the sender why, so they can help their client.'])['reason'];
        $this->referrals->decline($referral, $this->user($request), $reason);

        return redirect()->to('/app/inbox')->with('status', 'referral-declined');
    }

    /** @param  array<string, mixed>  $extra */
    private function list(Request $request, string $col, string $page, string $title, array $extra = []): Response
    {
        $user = $this->user($request);
        $team = Team::of($user);

        return Inertia::render($page, [
            // Waiting referrals first, soonest deadline on top, so nothing urgent is missed.
            'items' => $team === null ? [] : Referral::query()->with(['seat:id,territory_name', 'sender:id,name', 'receiver:id,name', 'group:id,name'])->where(fn ($q) => Visibility::apply($q, $team, $user, $col === 'sender_team_id' ? 'sent' : 'received'))
                ->orderByRaw("case when status = 'sent' then 0 else 1 end")->orderByRaw("case when status = 'sent' then respond_by end")->latest()->limit(200)->get()
                ->map(fn (Referral $r) => ['id' => $r->ulid, 'status' => $r->status, 'client' => $col === 'receiver_team_id' && $r->status !== 'accepted' ? $r->shortClientName() : $r->client_name, 'territory' => $r->seat->territory_name, 'group' => $r->group->name,
                    'sender' => $r->sender->name, 'receiver' => $r->receiver?->name, 'respondBy' => $r->respond_by->toIso8601String(), 'when' => $r->created_at->toIso8601String()]),
            'status' => session('status'),
            'seo' => SeoData::private($title)->toArray(),
            ...$extra,
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
