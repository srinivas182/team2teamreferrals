<?php

declare(strict_types=1);

namespace App\Domains\Network\Teams;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Seo\SeoData;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** The team: profile (leader and assistants edit), members and invitations (leader only). */
final class TeamController
{
    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $team = Team::of($user) ?? Team::forLeader($user);
        $role = (string) $team->roleOf($user);

        return Inertia::render('app/Team', [
            'team' => ['id' => $team->ulid, 'name' => $team->name, 'bio' => $team->bio, 'website' => $team->website, 'phone' => $team->phone, 'social' => $team->social ?? new stdClass,
                'serviceArea' => $team->service_area, 'foundedYear' => $team->founded_year, 'logo' => $team->logo_path ? Storage::disk('public')->url($team->logo_path) : null],
            'role' => $role,
            'canEdit' => in_array($role, ['leader', 'assistant'], true),
            'canManage' => $role === 'leader',
            // Assistants can invite members too; only the leader adds assistants or removes people.
            'canInvite' => in_array($role, ['leader', 'assistant'], true),
            'introVideo' => $team->intro_video,
            'google' => ['placeId' => $team->google_place_id, 'ready' => app(\App\Domains\Network\Profiles\GoogleReviews::class)->ready()] + (\App\Domains\Network\Profiles\GoogleReviews::forProfile($team) ?? []),
            'members' => $team->members()->withPivot(['profile_title', 'profile_bio', 'profile_photo', 'on_profile'])->orderBy('first_name')->get()->map(fn (User $m) => ['id' => $m->ulid, 'name' => $m->name, 'email' => $m->email, 'role' => (string) $m->getRelationValue('pivot')->role,
                'title' => $m->getRelationValue('pivot')->profile_title, 'bio' => $m->getRelationValue('pivot')->profile_bio, 'onProfile' => (bool) $m->getRelationValue('pivot')->on_profile,
                'photo' => $m->getRelationValue('pivot')->profile_photo ? Storage::disk('public')->url((string) $m->getRelationValue('pivot')->profile_photo) : null,
                'trained' => collect(app(\App\Domains\Network\Training\Training::class)->industriesFor($user))->every(fn ($i) => app(\App\Domains\Network\Training\Training::class)->passed($m, $i))]),
            'teamTrained' => app(\App\Domains\Network\Training\Training::class)->teamTrained($team),
            'invites' => in_array($role, ['leader', 'assistant'], true) ? DB::table('team_invites')->where(['team_id' => $team->id, 'status' => 'pending'])->where('expires_at', '>', now())->get(['id', 'email', 'role', 'expires_at'])
                ->map(fn ($i) => ['id' => (int) $i->id, 'email' => (string) $i->email, 'role' => (string) $i->role, 'expires' => (string) $i->expires_at]) : [],
            'roles' => Team::ROLES,
            'quickReplies' => \App\Domains\Referrals\Conversations::quickReplies($team),
            'sharing' => ['mode' => \App\Domains\Referrals\LeadSharing::mode($team), 'minutes' => DB::table('teams')->where('id', $team->id)->value('member_accept_minutes')],
            'routing' => \App\Domains\Referrals\LeadSharing::routing($team),
            'routingOptions' => \App\Domains\Referrals\LeadSharing::options($team),
            'showDealValue' => (bool) DB::table('teams')->where('id', $team->id)->value('show_deal_value'),
            'socialOk' => (bool) DB::table('teams')->where('id', $team->id)->value('social_ok'),
            'specialties' => json_decode((string) DB::table('teams')->where('id', $team->id)->value('specialties'), true) ?: [],
            'languages' => json_decode((string) DB::table('teams')->where('id', $team->id)->value('languages'), true) ?: [],
            // The specialty choices come from the industry families of the networks this team is in.
            'specialtyOptions' => \App\Domains\Community\Directory\Specialties::forTeam($team->id),
            'languageOptions' => \App\Domains\Community\Directory\Specialties::LANGUAGES,
            'status' => session('status'),
            'seo' => SeoData::private('Team')->toArray(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        [$team] = $this->teamFor($request, ['leader', 'assistant']);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'website' => ['nullable', 'url', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'service_area' => ['nullable', 'string', 'max:500'],
            'founded_year' => ['nullable', 'integer', 'min:1900', 'max:'.date('Y')],
            'social' => ['nullable', 'array'],
            'social.*' => ['nullable', 'url', 'max:255'],
            'intro_video' => ['sometimes', 'nullable', 'url', 'max:255', function (string $attr, mixed $v, Closure $fail): void {
                if ($v !== null && \App\Domains\Network\Profiles\IntroVideo::embed((string) $v) === null) {
                    $fail('Paste a YouTube, Vimeo or Loom link to your video.');
                }
            }],
            'google_place_id' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Za-z0-9_-]{10,255}$/'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'show_deal_value' => ['sometimes', 'boolean'],
            'social_ok' => ['sometimes', 'boolean'],
            'specialties' => ['sometimes', 'array', 'max:12'], 'specialties.*' => ['string', 'max:40'],
            'languages' => ['sometimes', 'array', 'max:12'], 'languages.*' => ['string', Rule::in(\App\Domains\Community\Directory\Specialties::LANGUAGES)],
        ]);
        foreach (['specialties', 'languages'] as $k) {
            if (array_key_exists($k, $data)) {
                DB::table('teams')->where('id', $team->id)->update([$k => json_encode(array_values(array_unique((array) $data[$k])))]);
                unset($data[$k]);
            }
        }
        if (array_key_exists('social_ok', $data)) {
            DB::table('teams')->where('id', $team->id)->update(['social_ok' => (bool) $data['social_ok']]);
            unset($data['social_ok']);
        }
        if (array_key_exists('show_deal_value', $data)) {
            DB::table('teams')->where('id', $team->id)->update(['show_deal_value' => (bool) $data['show_deal_value']]);
            unset($data['show_deal_value']);
        }
        if ($request->hasFile('logo')) {
            $team->logo_path = $request->file('logo')?->store('teams', 'public') ?: $team->logo_path;
        }
        // The social links only change when the form sends them (the one-tap toggles post just the name and one setting).
        if (array_key_exists('social', $data)) {
            $data['social'] = array_filter(array_intersect_key((array) $data['social'], array_flip(['linkedin', 'facebook', 'instagram', 'youtube', 'x', 'tiktok']))) ?: null;
        }
        unset($data['logo']);
        $placeChanged = array_key_exists('google_place_id', $data) && $data['google_place_id'] !== $team->google_place_id;
        $team->fill($data)->save();
        if ($placeChanged) {
            DB::table('teams')->where('id', $team->id)->update(['google_reviews' => null, 'google_reviews_at' => null]);
            app(\App\Domains\Network\Profiles\GoogleReviews::class)->refresh($team->fresh() ?? $team);
        }
        activity('team')->causedBy($request->user())->performedOn($team)->event('team-updated')->log("Updated team profile {$team->name}");

        return back()->with('status', 'team-saved');
    }

    /** Find the team's Google Business Profile by name and town (needs the Google Places key in Admin → Integrations). */
    public function googleSearch(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->teamFor($request, ['leader', 'assistant']);
        $q = (string) $request->validate(['q' => ['required', 'string', 'min:3', 'max:120']])['q'];

        return response()->json(['places' => app(\App\Domains\Network\Profiles\GoogleReviews::class)->search($q)]);
    }

    /** A member's card in "Meet the team": by the leader or an assistant, or the member themselves. */
    public function memberProfile(Request $request, User $member): RedirectResponse
    {
        $user = $this->user($request);
        $team = Team::of($user) ?? abort(403);
        abort_unless($team->roleOf($member) !== null && ($member->id === $user->id || in_array($team->roleOf($user), ['leader', 'assistant'], true)), 403);
        $d = $request->validate(['title' => ['nullable', 'string', 'max:80'], 'bio' => ['nullable', 'string', 'max:600'], 'on_profile' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'], 'remove_photo' => ['sometimes', 'boolean']]);
        $row = ['profile_title' => $d['title'] ?? null, 'profile_bio' => $d['bio'] ?? null, 'updated_at' => now()];
        if (array_key_exists('on_profile', $d)) {
            $row['on_profile'] = (bool) $d['on_profile'];
        }
        $old = DB::table('team_members')->where(['team_id' => $team->id, 'user_id' => $member->id])->value('profile_photo');
        if ($request->hasFile('photo')) {
            $row['profile_photo'] = $request->file('photo')?->store('team-people', 'public');
        } elseif (! empty($d['remove_photo'])) {
            $row['profile_photo'] = null;
        }
        if (array_key_exists('profile_photo', $row) && is_string($old) && $old !== '') {
            Storage::disk('public')->delete($old);
        }
        DB::table('team_members')->where(['team_id' => $team->id, 'user_id' => $member->id])->update($row);
        activity('team')->causedBy($user)->performedOn($team)->event('member-profile')->withProperties(['member' => $member->id])->log("Updated {$member->name}’s profile card");

        return back()->with('status', 'member-profile-saved');
    }

    public function invite(Request $request): RedirectResponse
    {
        [$team, $user] = $this->teamFor($request, ['leader', 'assistant']);
        $leader = $team->leader_id === $user->id;
        // An assistant invites members; only the leader can add another assistant.
        $data = $request->validate(['email' => ['required', 'email'], 'role' => ['required', Rule::in($leader ? ['member', 'assistant'] : ['member'])]]);
        $email = strtolower((string) $data['email']);
        if ($team->members()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'They’re already on your team.']);
        }
        $token = Str::random(48);
        DB::table('team_invites')->insert(['team_id' => $team->id, 'email' => $email, 'role' => $data['role'], 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(14), 'invited_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        Notification::route('mail', $email)->notify(new TeamInviteNotification($team->name, (string) $data['role'], url('/team-invites/'.$token), $user->name));

        return back()->with('status', 'team-invite-sent');
    }

    public function removeMember(Request $request, User $member): RedirectResponse
    {
        [$team, $user] = $this->teamFor($request, ['leader']);
        if ($member->id === $user->id) {
            throw ValidationException::withMessages(['member' => 'The leader can’t remove themselves. Hand over leadership first (coming with companies).']);
        }
        abort_unless($team->members()->whereKey($member->id)->exists(), 404); // only people on your own team
        $team->members()->detach($member->id);
        activity('team')->causedBy($user)->performedOn($team)->event('team-member-removed')->withProperties(['member' => $member->ulid])->log("Removed {$member->name} from {$team->name}");

        return back()->with('status', 'team-member-removed');
    }

    public function revokeInvite(Request $request, int $invite): RedirectResponse
    {
        [$team] = $this->teamFor($request, ['leader', 'assistant']);
        $n = DB::table('team_invites')->where(['id' => $invite, 'team_id' => $team->id])->update(['status' => 'revoked', 'updated_at' => now()]);
        abort_if($n === 0, 404); // not an invitation from your team

        return back()->with('status', 'team-invite-revoked');
    }

    /** Public: shows who invited them; after sign-in, comes back here to accept. */
    public function invitation(Request $request, string $token): Response
    {
        if ($request->user() === null) {
            $request->session()->put('url.intended', url('/team-invites/'.$token));
        }
        $i = $this->pending($token);

        return Inertia::render('TeamInvitation', [
            'invite' => $i ? ['token' => $token, 'email' => (string) $i->email, 'role' => (string) $i->role, 'team' => (string) Team::query()->whereKey($i->team_id)->value('name')] : null,
            'seo' => (new SeoData(title: 'Join a team', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = $this->user($request);
        $i = $this->pending($token);
        if ($i === null) {
            throw ValidationException::withMessages(['invite' => 'This invitation has expired or was already used.']);
        }
        if (strtolower($user->email) !== strtolower((string) $i->email)) {
            throw ValidationException::withMessages(['invite' => 'This invitation was sent to '.$i->email.'. Sign in with that email to accept it.']);
        }
        DB::table('team_members')->insertOrIgnore(['team_id' => $i->team_id, 'user_id' => $user->id, 'role' => $i->role, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('team_invites')->where('id', $i->id)->update(['status' => 'accepted', 'updated_at' => now()]);

        return redirect()->to('/app/team')->with('status', 'team-joined');
    }

    private function pending(string $token): ?stdClass
    {
        /** @var ?stdClass $row */
        $row = DB::table('team_invites')->where('token_hash', hash('sha256', $token))->where('status', 'pending')->where('expires_at', '>', now())->first();

        return $row;
    }

    /** The leader chooses how new referrals are shared in the team, and how long members have to accept. */
    public function sharing(Request $request): RedirectResponse
    {
        [$team] = $this->teamFor($request, ['leader']);
        $d = $request->validate([
            'mode' => ['required', Rule::in(\App\Domains\Referrals\LeadSharing::MODES)],
            'minutes' => ['nullable', 'integer', Rule::in([15, 30, 60, 120, 180, 240, 360, 480, 720])],
        ]);
        DB::table('teams')->where('id', $team->id)->update(['lead_sharing' => $d['mode'], 'member_accept_minutes' => $d['minutes'] ?? null, 'updated_at' => now()]);

        return back()->with('status', 'sharing-saved');
    }

    /** Routing rules (by city or by type, to a member first) and the fallback member. Leader only. */
    public function routing(Request $request): RedirectResponse
    {
        [$team, $user] = $this->teamFor($request, ['leader']);
        $d = $request->validate([
            'rules' => ['present', 'array', 'max:30'],
            'rules.*.member' => ['required', 'string'],
            'rules.*.seats' => ['present', 'array'], 'rules.*.seats.*' => ['integer'],
            'rules.*.types' => ['present', 'array'], 'rules.*.types.*' => ['string', 'max:200'],
            'fallback' => ['nullable', 'string'],
        ]);
        $members = User::query()->whereIn('id', DB::table('team_members')->where('team_id', $team->id)->pluck('user_id'))->get()->keyBy('ulid');
        $opts = \App\Domains\Referrals\LeadSharing::options($team);
        $seatIds = array_column($opts['areas'], 'id');
        $typeIds = collect($opts['types'])->flatMap(fn ($f) => array_map(fn ($o) => $f['key'].'='.$o, $f['options']))->all();
        $rows = [];
        foreach (array_values((array) $d['rules']) as $i => $r) {
            $m = $members->get((string) $r['member']);
            $seats = array_values(array_intersect(array_map('intval', (array) $r['seats']), $seatIds));
            $types = array_values(array_intersect(array_map('strval', (array) $r['types']), $typeIds));
            if ($m === null) {
                throw ValidationException::withMessages(["rules.{$i}.member" => 'Choose someone in your team.']);
            }
            if ($seats === [] && $types === []) {
                throw ValidationException::withMessages(["rules.{$i}.seats" => 'Choose at least one city or one type for this rule.']);
            }
            $rows[] = ['team_id' => $team->id, 'user_id' => $m->id, 'seat_ids' => json_encode($seats), 'types' => json_encode($types), 'position' => $i, 'created_at' => now(), 'updated_at' => now()];
        }
        $fallback = $d['fallback'] !== null ? $members->get((string) $d['fallback']) : null;
        if ($d['fallback'] !== null && $fallback === null) {
            throw ValidationException::withMessages(['fallback' => 'Choose someone in your team.']);
        }
        DB::transaction(function () use ($team, $rows, $fallback): void {
            DB::table('team_routes')->where('team_id', $team->id)->delete();
            DB::table('team_routes')->insert($rows);
            DB::table('teams')->where('id', $team->id)->update(['fallback_user_id' => $fallback?->id, 'updated_at' => now()]);
        });
        activity('team')->causedBy($user)->performedOn($team)->event('routing-saved')->withProperties(['rules' => count($rows), 'fallback' => $fallback?->id])->log('Changed how referrals are routed');

        return back()->with('status', 'routing-saved');
    }

    /**
     * @param  list<string>  $roles
     * @return array{0: Team, 1: User}
     */
    private function teamFor(Request $request, array $roles): array
    {
        $user = $this->user($request);
        // A new pro's team of one is created the first time they need it, whichever screen they start from.
        $team = Team::of($user) ?? Team::forLeader($user);
        abort_unless(in_array($team->roleOf($user), $roles, true), 403);

        return [$team, $user];
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
