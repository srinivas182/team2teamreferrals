<?php

declare(strict_types=1);

namespace App\Domains\Network\Profiles;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Notifier;
use App\Domains\Network\Profiles\Events\LeadVerified;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Performance\ServiceScore;
use App\Domains\Referrals\ProfileStats;
use App\Domains\Seo\Schema;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Public "refer to me" profile pages, their QR codes, and referrals sent from them. */
final class ProfileController
{
    public function show(Request $request, string $slug): Response
    {
        $team = $this->publicTeam($slug);
        // Counted once per visitor per day; QR scans and shared-link clicks separately.
        $key = "profile_seen.{$team->id}.".now()->toDateString();
        if (! $request->session()->has($key)) {
            $request->session()->put($key, true);
            PublicProfiles::count($team, 'view');
            if (in_array($request->query('src'), ['qr', 'link'], true)) {
                PublicProfiles::count($team, (string) $request->query('src'));
            }
        }
        $seats = Seat::query()->with('group')->where('primary_team_id', $team->id)->get();
        $record = ProfileStats::for($team);
        $score = ServiceScore::for($team)['score'];
        $cities = $seats->map(fn (Seat $s) => $s->territory_name)->unique()->values();
        $groups = $seats->map(fn (Seat $s) => $s->group->name)->unique()->values();
        $user = $request->user();
        $viewerTeam = $user instanceof User ? Team::of($user) : null;
        $path = '/t/'.$team->slug;
        $desc = "{$team->name}: verified ".$groups->implode(', ').' member serving '.$cities->implode(', ').'. Refer a client and track every step on Team to Team Referrals.';

        return Inertia::render('TeamPublic', [
            'team' => ['featured' => $team->premium_since !== null, 'name' => $team->name, 'slug' => $team->slug, 'bio' => $team->bio, 'website' => $team->website, 'phone' => $team->phone, 'serviceArea' => $team->service_area,
                'foundedYear' => $team->founded_year, 'specialties' => json_decode((string) DB::table('teams')->where('id', $team->id)->value('specialties'), true) ?: [], 'languages' => json_decode((string) DB::table('teams')->where('id', $team->id)->value('languages'), true) ?: [], 'logo' => $team->logo_path ? Storage::disk('public')->url($team->logo_path) : null],
            'cities' => $cities, 'groups' => $groups,
            'video' => IntroVideo::embed($team->intro_video),
            'social' => $social = array_filter(array_intersect_key((array) ($team->social ?? []), array_flip(['linkedin', 'facebook', 'instagram', 'youtube', 'x', 'tiktok']))),
            'people' => self::people($team),
            'google' => GoogleReviews::forProfile($team),
            'licenses' => DB::table('team_licenses')->join('states', 'states.id', '=', 'team_licenses.state_id')->where(['team_id' => $team->id, 'status' => 'verified'])->pluck('states.code')->unique()->values(),
            'serviceScore' => $score, 'record' => $record,
            'response' => ProfileRecord::response($team), 'lastYear' => ProfileRecord::lastYear($team), 'reviews' => $reviews = ProfileRecord::reviews($team),
            'credentials' => ProfileRecord::credentials($team),
            'viewer' => $viewerTeam !== null ? ($viewerTeam->id === $team->id ? 'self' : 'member') : 'guest',
            'sendUrl' => $seats->isNotEmpty() ? '/app/send?group='.$seats->first()->group->slug.'&city='.$seats->first()->territory_id.'&from='.$team->slug : null,
            'started' => encrypt(now()->timestamp),
            'status' => session('status'),
            // Indexed only while the team holds a filled seat in a launched public network (a lapsed team's page is thin).
            'seo' => (new SeoData(title: "{$team->name} · ".$groups->first().' in '.$cities->first(), description: $desc, path: $path, index: PublicProfiles::indexable($team),
                image: \App\Domains\Seo\PageImage::path(['eyebrow' => (string) $groups->first(), 'title' => $team->name, 'line' => 'Verified member serving '.$cities->take(2)->implode(', ').($cities->count() > 2 ? ' and more' : ''),
                    'badge' => $record['rating'] !== null ? 'Rated '.$record['rating'].' / 5 by '.$record['ratings'] : 'Verified on Team to Team']),
                schema: [['@context' => 'https://schema.org', '@type' => 'LocalBusiness', 'name' => $team->name, 'url' => url($path), 'description' => $team->bio ?: $desc,
                    'areaServed' => $cities->all(), 'telephone' => $team->phone, 'sameAs' => array_values(array_filter([$team->website, ...array_values($social)]))]
                    + ($record['rating'] !== null ? ['aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => $record['rating'], 'ratingCount' => $record['ratings']],
                        // A few of the reviews behind the stars, each from a verified referral.
                        'review' => array_map(fn ($r) => array_filter(['@type' => 'Review', 'reviewRating' => ['@type' => 'Rating', 'ratingValue' => $r['stars'], 'bestRating' => 5],
                            'author' => ['@type' => $r['from'] !== null ? 'Organization' : 'Person', 'name' => $r['from'] ?? ($r['by'] === 'client' ? 'Verified client' : 'Referring team')],
                            'reviewBody' => $r['comment'], 'datePublished' => $r['date']]), array_slice(array_values(array_filter($reviews['items'], fn ($r) => $r['comment'] !== null)), 0, 5))] : []),
                    Schema::breadcrumbs([['Home', '/'], [$team->name, $path]])]))->toArray(),
        ]);
    }

    /**
     * "Meet the team": the members who chose to be shown, leader first, with their title, photo and short bio.
     *
     * @return list<array{name: string, role: string, title: ?string, bio: ?string, photo: ?string}>
     */
    private static function people(Team $team): array
    {
        $rows = DB::table('team_members as m')->join('users as u', 'u.id', '=', 'm.user_id')->where(['m.team_id' => $team->id, 'm.on_profile' => true])
            ->orderByRaw("case m.role when 'leader' then 0 when 'assistant' then 2 else 1 end")->orderBy('u.first_name')
            ->get(['u.first_name', 'u.last_name', 'm.role', 'm.profile_title', 'm.profile_bio', 'm.profile_photo']);
        // A team of one with nothing added has nothing to meet.
        if ($rows->count() < 2 && $rows->every(fn ($r) => $r->profile_title === null && $r->profile_bio === null && $r->profile_photo === null)) {
            return [];
        }

        return array_values($rows->map(fn ($r) => ['name' => trim($r->first_name.' '.$r->last_name), 'role' => (string) (Team::ROLES[$r->role] ?? $r->role),
            'title' => $r->profile_title !== null ? (string) $r->profile_title : null, 'bio' => $r->profile_bio !== null ? (string) $r->profile_bio : null,
            'photo' => $r->profile_photo ? Storage::disk('public')->url((string) $r->profile_photo) : null])->all());
    }

    public function qr(string $slug): \Illuminate\Http\Response
    {
        return response(PublicProfiles::qrSvg($this->publicTeam($slug)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** A non-member refers a client: checked for spam, then confirmed by email before the team sees it. */
    public function refer(Request $request, string $slug): RedirectResponse
    {
        $team = $this->publicTeam($slug);
        $d = $request->validate([
            'referrer_name' => ['required', 'string', 'max:120'], 'referrer_email' => ['required', 'email:rfc', 'max:190'], 'referrer_business' => ['nullable', 'string', 'max:160'],
            'client_name' => ['required', 'string', 'max:120'], 'client_phone' => ['nullable', 'required_without:client_email', 'string', 'max:32'], 'client_email' => ['nullable', 'email:rfc', 'max:190'],
            'need' => ['required', 'string', 'min:10', 'max:2000'], 'consent' => ['accepted'], 'started' => ['required', 'string'],
            'via' => ['nullable', 'in:'.implode(',', Widgets\Widgets::TYPES)],
        ], ['consent.accepted' => 'Please confirm the client agreed to be contacted.']);
        \App\Support\FormGuard::check($request, 'need'); // hidden field and timing (shared with the Contact form)
        $phone = $d['client_phone'] ? preg_replace('/\D+/', '', (string) $d['client_phone']) : null;
        $duplicate = DB::table('profile_leads')->where('team_id', $team->id)->where('created_at', '>=', now()->subDays(30))
            ->where(fn ($q) => $q->when($phone, fn ($w) => $w->orWhere('client_phone', $phone))->when($d['client_email'] ?? null, fn ($w) => $w->orWhere('client_email', strtolower((string) $d['client_email']))))->exists();
        if ($duplicate) {
            return back()->with('status', 'profile-lead-duplicate');
        }
        $token = Str::random(40);
        DB::table('profile_leads')->insert([
            'team_id' => $team->id, 'source' => $d['via'] ?? 'profile', 'referrer_name' => $d['referrer_name'], 'referrer_email' => strtolower((string) $d['referrer_email']), 'referrer_business' => $d['referrer_business'] ?? null,
            'client_name' => $d['client_name'], 'client_phone' => $phone, 'client_email' => isset($d['client_email']) ? strtolower((string) $d['client_email']) : null, 'need' => $d['need'],
            'consent_text' => 'The referrer confirmed the client agreed to be contacted by '.$team->name.'.', 'verify_token_hash' => hash('sha256', $token),
            'ip_hash' => \App\Support\FormGuard::ipHash($request), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Notification::route('mail', (string) $d['referrer_email'])->notify(new ProfileLeadVerify($team->name, url('/t/'.$team->slug.'/confirm/'.$token)));

        return back()->with('status', 'profile-lead-check-email');
    }

    public function confirm(string $slug, string $token, Notifier $notifier): RedirectResponse
    {
        $team = $this->publicTeam($slug);
        $lead = DB::table('profile_leads')->where(['team_id' => $team->id, 'verify_token_hash' => hash('sha256', $token)])->first();
        abort_if($lead === null, 404);
        DB::table('profile_leads')->where('id', $lead->id)->update(['status' => 'new', 'verified_at' => now(), 'verify_token_hash' => null, 'updated_at' => now()]);
        LeadVerified::dispatch((int) $lead->id, $team->id);
        PublicProfiles::count($team, 'referral');
        if (in_array($lead->source ?? 'profile', Widgets\Widgets::TYPES, true)) {
            Widgets\Widgets::count($team, (string) $lead->source, 'referral', null); // sent from one of the team's widgets
        }
        // Invite the referrer through this team's link (the team earns the invite reward if they join and qualify).
        Notification::route('mail', (string) $lead->referrer_email)->notify(new ProfileLeadInvite($team->name, url('/join/'.$team->invite_code)));
        $notifier->send($team->leader, 'profile.lead', ['headline' => "New lead from your profile: {$lead->client_name}", 'body' => "{$lead->referrer_name} sent it through your public profile. Contact them soon."], url('/app/profile-leads'));

        return redirect('/t/'.$team->slug)->with('status', 'profile-lead-confirmed');
    }

    private function publicTeam(string $slug): Team
    {
        $team = Team::query()->with('leader')->where('slug', $slug)->where('profile_public', true)->first();
        // Only teams holding a seat have a public profile.
        abort_if($team === null || ! Seat::query()->where('primary_team_id', $team->id)->exists(), 404);

        return $team;
    }
}
