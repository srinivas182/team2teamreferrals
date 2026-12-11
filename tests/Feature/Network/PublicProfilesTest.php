<?php

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Profiles\ProfileLeadVerify;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Notification::fake();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
    $this->team = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Hurricane Sun', 'bio' => 'Family-run solar installers since 2009.', 'phone' => '+14355550199']);
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $this->team, $this->cities[1], 'L', null), null);
    $this->url = '/t/'.$this->team->fresh()->slug;
    // A non-member's form, filled in a few seconds after the page loaded.
    $this->form = fn (array $over = []) => [...['referrer_name' => 'Ana Ruiz', 'referrer_email' => 'ana@example.com', 'client_name' => 'Tom Brennan', 'client_phone' => '(435) 555-0100',
        'need' => 'Wants quotes for a 10kW rooftop system.', 'consent' => true, 'started' => encrypt(now()->subSeconds(20)->timestamp)], ...$over];
});

it('gives every team a stable web address and a search-ready public page', function () {
    expect($this->team->fresh()->slug)->toBe('hurricane-sun'); // follows the business name set after sign-up
    $this->get($this->url); // once visited (or shared), the address is fixed
    $this->team->update(['name' => 'Hurricane Sun Energy']);
    expect($this->team->fresh()->slug)->toBe('hurricane-sun'); // printed QR cards keep working
    config(['seo.indexable' => true]);
    // Before the network launches the page is thin, so search engines are told to skip it.
    $this->get($this->url)->assertOk()->assertInertia(fn ($p) => $p->where('seo.robots', 'noindex, nofollow'));
    $this->g->update(['status' => 'live']);
    Illuminate\Support\Facades\Cache::flush();
    $this->get($this->url)->assertOk()->assertInertia(function ($p) {
        $seo = $p->toArray()['props']['seo'];
        expect(mb_strlen($seo['description']))->toBeGreaterThanOrEqual(50)->and($seo['canonical'])->toEndWith($this->url)
            ->and($seo['robots'])->toContain('index, follow')->and(collect($seo['schema'])->firstWhere('@type', 'LocalBusiness'))->not->toBeNull();

        return $p->component('TeamPublic')->where('team.name', 'Hurricane Sun Energy')->where('viewer', 'guest');
    });
    expect((string) $this->get('/sitemap.xml')->getContent())->toContain('/sitemaps/profiles.xml');
    expect((string) $this->get('/sitemaps/profiles.xml')->getContent())->toContain($this->url);
});

it('hides profiles that are switched off or hold no seat', function () {
    $this->team->forceFill(['profile_public' => false])->save();
    $this->get($this->url)->assertStatus(410); // was public: "gone", so search engines drop it (Sprint 43b)
    $noSeat = Team::forLeader(User::factory()->create());
    $this->get('/t/'.$noSeat->fresh()->slug)->assertNotFound();
});

it('counts a visit once per visitor per day, and QR scans separately, with a valid QR code', function () {
    $this->get($this->url.'?src=qr');
    $this->get($this->url.'?src=qr');
    $stats = DB::table('profile_stats')->where('team_id', $this->team->id)->pluck('count', 'kind');
    expect((int) $stats['view'])->toBe(1)->and((int) $stats['qr'])->toBe(1);
    $svg = $this->get($this->url.'/qr.svg')->assertOk()->assertHeader('content-type', 'image/svg+xml');
    expect((string) $svg->getContent())->toStartWith('<?xml')->toContain('<svg');
});

it('sends members to the network form, already set to this team’s network and city', function () {
    $member = Team::forLeader(User::factory()->create());
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $member, $this->cities[0], 'L', null), null);
    $this->actingAs($member->leader)->get($this->url)->assertInertia(fn ($p) => $p->where('viewer', 'member')->where('sendUrl', '/app/send?group=solar-installers-network&city='.$this->cities[1]->id.'&from=hurricane-sun'));
    $this->get('/app/send?group=solar-installers-network&city='.$this->cities[1]->id.'&from=hurricane-sun')->assertInertia(fn ($p) => $p->where('prefill.cityId', $this->cities[1]->id)
        ->where('prefill.group', 'solar-installers-network')->where('prefill.fromProfile', 'hurricane-sun'));

    // A member's referral sent from the profile counts in that team's profile analytics, only if it reached them.
    $ans = [];
    foreach (app(App\Domains\Network\Industries\Templates\IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'] as $f) {
        $ans[$f['key']] = match ($f['type']) {
            'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
        };
    }
    $send = fn (int $city, string $phone) => $this->post('/app/send', ['group' => 'solar-installers-network', 'city_id' => $this->cities[$city]->id, 'answers' => [...$ans, 'client_name' => 'Tom Brennan', 'client_phone' => $phone],
        'consent' => true, 'confirm_duplicate' => true, 'from_profile' => 'hurricane-sun']);
    $send(1, '+14355550101')->assertRedirect();
    $send(0, '+14355550102'); // went elsewhere: not counted for Hurricane Sun
    expect((int) DB::table('profile_stats')->where(['team_id' => $this->team->id, 'kind' => 'referral'])->sum('count'))->toBe(1);
});

it('takes non-member referrals only after spam checks and email confirmation', function () {
    $this->post($this->url.'/refer', ($this->form)(['website_url' => 'http://spam']))->assertSessionHasErrors('need');
    $this->post($this->url.'/refer', ($this->form)(['started' => encrypt(now()->timestamp)]))->assertSessionHasErrors('need');
    $this->post($this->url.'/refer', ($this->form)())->assertSessionHas('status', 'profile-lead-check-email');
    $link = Notification::sent(new AnonymousNotifiable, ProfileLeadVerify::class)->first()->link;
    $this->actingAs($this->team->leader)->get('/app/profile-leads')->assertInertia(fn ($p) => $p->has('leads', 0)); // unconfirmed stays invisible

    auth()->logout();
    $this->get(parse_url($link, PHP_URL_PATH))->assertRedirect($this->url);
    Notification::assertSentTo($this->team->leader, InAppNotification::class, fn ($n) => $n->type === 'profile.lead' && str_contains($n->title, 'Tom Brennan'));
    $this->actingAs($this->team->leader)->get('/app/profile-leads')->assertInertia(fn ($p) => $p->has('leads', 1)->where('leads.0.phone', '4355550100'));
    expect((int) DB::table('profile_stats')->where(['team_id' => $this->team->id, 'kind' => 'referral'])->value('count'))->toBe(1);

    auth()->logout();
    $this->post($this->url.'/refer', ($this->form)(['referrer_email' => 'other@example.com']))->assertSessionHas('status', 'profile-lead-duplicate');
});

it('gives the team its link, counts, email signature, printable card and a show/hide switch', function () {
    $this->actingAs($this->team->leader)->get('/app/share')->assertInertia(fn ($p) => $p->component('app/ShareProfile')
        ->where('link', url($this->url).'?src=link')->where('signature', fn ($s) => str_contains($s, url($this->url).'?src=link') && str_contains($s, 'Refer a client to us')));
    $this->get('/app/share/card.pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->post('/app/share/public', ['public' => false])->assertSessionHas('status', 'profile-hidden');
    expect($this->team->fresh()->profile_public)->toBeFalse();
});

it('lets the team add an intro video, social links and a “Meet the team” card per member, all shown on the public page', function () {
    $leader = $this->team->leader;
    $mate = User::factory()->create(['first_name' => 'Maya', 'last_name' => 'Lopez']);
    DB::table('team_members')->insert(['team_id' => $this->team->id, 'user_id' => $mate->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($leader)->post('/app/team', ['name' => 'Hurricane Sun', 'intro_video' => 'https://example.com/video'])->assertSessionHasErrors('intro_video');
    $this->post('/app/team', ['name' => 'Hurricane Sun', 'intro_video' => 'https://youtu.be/dQw4w9WgXcQ', 'social' => ['linkedin' => 'https://www.linkedin.com/company/hurricane-sun', 'tiktok' => 'https://www.tiktok.com/@hsun']])
        ->assertSessionHas('status', 'team-saved');
    // A one-tap setting doesn't wipe the social links.
    $this->post('/app/team', ['name' => 'Hurricane Sun', 'social_ok' => true]);
    expect($this->team->fresh()->social)->toHaveKeys(['linkedin', 'tiktok']);
    // The leader edits Maya's card; Maya can edit her own; a stranger can't.
    $this->post("/app/team/members/{$mate->ulid}/profile", ['title' => 'Solar design lead', 'bio' => 'Designs every system we install.', 'photo' => Illuminate\Http\UploadedFile::fake()->image('maya.jpg')])
        ->assertSessionHas('status', 'member-profile-saved');
    $this->post('/logout');
    $this->actingAs($mate)->post("/app/team/members/{$leader->ulid}/profile", ['title' => 'Boss'])->assertForbidden();
    $this->post("/app/team/members/{$mate->ulid}/profile", ['title' => 'Solar design lead', 'bio' => 'Designs every system we install.'])->assertSessionHas('status', 'member-profile-saved');
    $this->post('/logout');
    $this->get($this->url)->assertOk()->assertInertia(fn ($p) => $p->component('TeamPublic')
        ->where('video.embed', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->where('social.linkedin', 'https://www.linkedin.com/company/hurricane-sun')
        ->has('people', 2)->where('people.1.name', 'Maya Lopez')->where('people.1.title', 'Solar design lead')->whereNot('people.1.photo', null)
        ->where('google', null));
    // The CSP lets the video players load.
    expect($this->get($this->url)->headers->get('Content-Security-Policy'))->toContain('frame-src https://www.youtube-nocookie.com');
    // Hidden from the profile when she prefers.
    $this->actingAs($mate)->post("/app/team/members/{$mate->ulid}/profile", ['title' => 'Solar design lead', 'on_profile' => false]);
    $this->post('/logout');
    $this->get($this->url)->assertInertia(fn ($p) => $p->where('people', []));
});

it('accepts YouTube, Vimeo and Loom links only', function () {
    $v = App\Domains\Network\Profiles\IntroVideo::class;
    expect($v::embed('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3')['provider'])->toBe('youtube')
        ->and($v::embed('https://www.youtube.com/shorts/dQw4w9WgXcQ')['embed'])->toContain('youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and($v::embed('https://vimeo.com/76979871')['embed'])->toBe('https://player.vimeo.com/video/76979871?dnt=1')
        ->and($v::embed('https://www.loom.com/share/0281766fa2d04bb788eaf19e65135184')['provider'])->toBe('loom')
        ->and($v::embed('https://evil.example/watch?v=dQw4w9WgXcQ'))->toBeNull()
        ->and($v::embed(''))->toBeNull();
});

it('shows the team’s Google rating and reviews, found by name, refreshed daily, and links to Google without a key', function () {
    $leader = $this->team->leader;
    // No key yet: the Place ID can be pasted, and the profile links to the reviews on Google.
    $this->actingAs($leader)->get('/app/team')->assertInertia(fn ($p) => $p->where('google.ready', false));
    $this->post('/app/team', ['name' => 'Hurricane Sun', 'google_place_id' => 'bad id!'])->assertSessionHasErrors('google_place_id');
    $this->post('/app/team', ['name' => 'Hurricane Sun', 'google_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4']);
    $this->post('/logout');
    $this->get($this->url)->assertInertia(fn ($p) => $p->where('google.url', 'https://www.google.com/maps/place/?q=place_id:ChIJN1t_tDeuEmsRUsoyG83frY4')->where('google.rating', null));
    // With the key (Admin → Integrations, stored encrypted): search, pick, and the reviews are fetched.
    app(App\Domains\Platform\Settings\Settings::class)->set(App\Domains\Network\Profiles\GoogleReviews::KEY, 'test-key', true);
    Illuminate\Support\Facades\Http::fake([
        'places.googleapis.com/v1/places:searchText' => Illuminate\Support\Facades\Http::response(['places' => [['id' => 'ChIJabcdefghijklmnop', 'displayName' => ['text' => 'Hurricane Sun Solar'], 'formattedAddress' => '1 Main St, Hurricane, UT']]]),
        'places.googleapis.com/v1/places/*' => Illuminate\Support\Facades\Http::response(['id' => 'ChIJabcdefghijklmnop', 'displayName' => ['text' => 'Hurricane Sun Solar'], 'rating' => 4.86, 'userRatingCount' => 112,
            'googleMapsUri' => 'https://maps.google.com/?cid=123', 'reviews' => [['rating' => 5, 'text' => ['text' => 'Great install, on time.'], 'relativePublishTimeDescription' => '2 weeks ago',
                'authorAttribution' => ['displayName' => 'Sam K', 'uri' => 'https://www.google.com/maps/contrib/1']]]]),
    ]);
    $this->actingAs($leader)->postJson('/app/team/google/search', ['q' => 'Hurricane Sun Hurricane UT'])->assertOk()->assertJsonPath('places.0.id', 'ChIJabcdefghijklmnop');
    $this->post('/app/team', ['name' => 'Hurricane Sun', 'google_place_id' => 'ChIJabcdefghijklmnop']);
    Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->hasHeader('X-Goog-Api-Key', 'test-key') && str_contains($r->url(), 'places/ChIJabcdefghijklmnop'));
    $this->post('/logout');
    $this->get($this->url)->assertInertia(fn ($p) => $p->where('google.rating', 4.9)->where('google.count', 112)->where('google.url', 'https://maps.google.com/?cid=123')
        ->where('google.reviews.0.author', 'Sam K')->where('google.reviews.0.stars', 5));
    // Daily refresh: only profiles whose reviews are a day old.
    $this->travel(21)->hours();
    Artisan::call('t2t:profiles:google-reviews');
    expect(Artisan::output())->toContain('1 team profiles refreshed');
    Artisan::call('t2t:profiles:google-reviews');
    expect(Artisan::output())->toContain('0 team profiles refreshed');
});
