<?php

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Settings\Settings;
use App\Domains\Referrals\Referrals;
use App\Domains\Social\Drafts;
use App\Domains\Social\PostArt;
use App\Domains\Social\Publisher;
use App\Domains\Social\Reel;
use App\Domains\Social\SocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Notification::fake();
    Storage::fake('public');
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $this->settings = app(Settings::class);
    $this->settings->set('social.video', '0'); // reels are tested on their own (they take a while)
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->g->update(['status' => 'live', 'is_private' => false]);
    $cities = City::where('is_enabled', true)->orderBy('id')->get();
    $sv = app(Seats::class);
    $mk = function (int $c, string $name) use ($sv, $cities) {
        $t = tap(Team::forLeader(User::factory()->create()))->update(['name' => $name]);
        $sv->approve($sv->apply($this->g, $t, $cities[$c], 'L', null), null);
        DB::table('team_licenses')->insert(['team_id' => $t->id, 'industry_id' => $this->g->industry_id, 'state_id' => DB::table('states')->value('id'), 'number' => 'L'.$t->id, 'status' => 'verified', 'created_at' => now(), 'updated_at' => now()]);

        return $t;
    };
    [$this->a, $this->b] = [$mk(2, 'Lone Star Solar'), $mk(1, 'Hurricane Sun')];
    $this->owner = User::factory()->create();
    $this->g->owners()->attach($this->owner->id);
    $ans = collect(app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'])
        ->mapWithKeys(fn ($f) => [$f['key'] => match ($f['type']) {
            'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
        }])->all();
    $this->refs = collect(range(1, 3))->map(fn ($i) => app(Referrals::class)->send($this->a->leader, $this->g, $cities[1], [...$ans, 'client_name' => "Maria Lopez{$i}", 'client_phone' => '+14355550'.(170 + $i)], true, null, true)['referral']);
    // All sent last month; one closed (confirmed) last month.
    $this->last = CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth()->addDays(9);
    DB::table('referrals')->whereIn('id', $this->refs->pluck('id'))->update(['created_at' => $this->last]);
    DB::table('referrals')->where('id', $this->refs[0]->id)->update(['close_status' => 'confirmed', 'close_confirmed_at' => $this->last->addDays(3), 'status' => 'accepted']);
    $this->today = CarbonImmutable::now()->startOfMonth()->addDays(1);
    $this->base = '/app/group/solar-installers-network/social';
    // The artwork needs librsvg; without it a post simply has no images yet, so give it a media key by hand.
    $this->ready = function (SocialPost $p): SocialPost {
        if ($p->fresh()->media_key === null) {
            $p->forceFill(['media_key' => Str::lower(Str::random(32))])->save();
        }

        return $p->fresh();
    };
    $this->connect = function (): void {
        $this->settings->set('social.meta.page_id', '111');
        $this->settings->set('social.meta.page_name', 'Team to Team Referrals');
        $this->settings->set('social.meta.page_token', 'page-token', true);
        $this->settings->set('social.meta.ig_id', '222');
    };
});

it('drafts last month’s top senders and closers once, naming only teams that allow it, and tells the owner', function () {
    expect(Drafts::run($this->today))->toBe(2);
    $senders = SocialPost::where('kind', 'top_senders')->firstOrFail();
    expect($senders->status)->toBe('draft')->and($senders->data['items'][0])->toMatchArray(['name' => 'Lone Star Solar', 'value' => 3, 'unit' => 'referrals sent'])
        ->and($senders->period_key)->toBe($this->last->format('Y-m'))
        ->and($senders->caption)->toContain('Lone Star Solar')->toContain('/groups/solar-installers-network')->not->toContain('Lopez')->not->toContain('$');
    expect(SocialPost::where('kind', 'top_closers')->firstOrFail()->data['items'][0])->toMatchArray(['name' => 'Hurricane Sun', 'value' => 1, 'unit' => 'referral closed']);
    if (PostArt::available()) {
        expect($senders->fresh()->media_key)->not->toBeNull();
        Storage::disk('public')->assertExists($senders->fresh()->path('square'));
        Storage::disk('public')->assertExists($senders->fresh()->path('portrait'));
        Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => $n->type === 'social.draft');
    }
    // Once per network, kind and month.
    expect(Drafts::run($this->today))->toBe(0)->and(SocialPost::count())->toBe(2);
    // Outside the first week, nothing monthly is drafted.
    SocialPost::query()->delete();
    expect(Drafts::run(CarbonImmutable::now()->startOfMonth()->addDays(10)))->toBe(0);
    // A team that turned off public posts is never named: with no one left to name, there's no post.
    DB::table('teams')->where('id', $this->b->id)->update(['social_ok' => false]);
    Drafts::run($this->today);
    expect(SocialPost::where('kind', 'top_closers')->exists())->toBeFalse()->and(SocialPost::where('kind', 'top_senders')->exists())->toBeTrue();
});

it('drafts nothing in restricted industries, and a milestone only for the highest new one', function () {
    $m = Group::where('slug', 'mortgage-lenders-circle')->firstOrFail();
    $m->update(['status' => 'live', 'is_private' => false]);
    expect(Drafts::groups()->pluck('id'))->toContain($this->g->id)->not->toContain($m->id);
    // 26 confirmed closes: one milestone post, for 25 (not 10 as well).
    $row = (array) DB::table('referrals')->where('id', $this->refs[0]->id)->first();
    foreach (range(1, 25) as $i) {
        DB::table('referrals')->insert([...array_diff_key($row, ['id' => 1]), 'ulid' => strtolower((string) Str::ulid()), 'client_token' => Str::random(40), 'consent_token_hash' => null, 'client_rating_token_hash' => null]);
    }
    expect(Drafts::milestone($this->g))->toBeTrue()->and(Drafts::milestone($this->g))->toBeFalse();
    $p = SocialPost::where('kind', 'milestone')->sole();
    expect($p->period_key)->toBe('25')->and($p->data['big'])->toBe(25)->and($p->data['items'])->toBe([])->and($p->caption)->toContain('25 referrals closed');
});

it('lets only the network owner approve, edit or reject, and queues the platforms', function () {
    Drafts::run($this->today);
    $p = ($this->ready)(SocialPost::where('kind', 'top_senders')->firstOrFail());
    $this->actingAs($this->a->leader)->post("{$this->base}/{$p->ulid}/approve")->assertForbidden();
    $this->post('/logout');
    $this->actingAs($this->owner)->get($this->base)->assertInertia(fn ($pg) => $pg->component('app/group/Social')->has('posts', 2)->where('posts.0.status', 'draft'));
    $this->put("{$this->base}/{$p->ulid}", ['caption' => 'short'])->assertSessionHasErrors('caption');
    $this->put("{$this->base}/{$p->ulid}", ['caption' => 'Congratulations to our top senders this month! #TeamToTeamReferrals'])->assertSessionHasNoErrors();
    $this->post("{$this->base}/{$p->ulid}/approve")->assertSessionHasNoErrors();
    $p->refresh();
    expect($p->status)->toBe('approved')->and($p->approved_by)->toBe($this->owner->id)->and($p->caption)->toStartWith('Congratulations')
        ->and($p->targets()->pluck('platform')->sort()->values()->all())->toBe(['facebook', 'instagram']); // no reel, so no YouTube
    // Already approved: can't be approved or rejected again.
    $this->post("{$this->base}/{$p->ulid}/reject")->assertSessionHasErrors('post');
    $other = SocialPost::where('kind', 'top_closers')->firstOrFail();
    $this->post("{$this->base}/{$other->ulid}/reject", ['reason' => 'Not this month'])->assertSessionHasNoErrors();
    expect($other->fresh()->status)->toBe('rejected');
    // A post from another network can't be reached through this one.
    $this->post('/app/group/mortgage-lenders-circle/social/'.$p->ulid.'/approve')->assertForbidden();
});

it('publishes at a steady pace, settles the post and tells the featured team', function () {
    Drafts::run($this->today);
    $review = app(App\Domains\Social\Review::class);
    $posts = SocialPost::orderBy('id')->get()->map(fn ($p) => ($this->ready)($p));
    foreach ($posts as $p) {
        $review->approve($p, $this->owner);
    }
    $publisher = app(Publisher::class);
    // Not connected yet: everything waits.
    expect($publisher->run())->toBe(0);
    ($this->connect)();
    Http::fake([
        'graph.facebook.com/v21.0/111/photos' => Http::response(['id' => '9', 'post_id' => '111_9']),
        'graph.facebook.com/v21.0/222/media' => Http::response(['id' => 'c1']),
        'graph.facebook.com/v21.0/c1*' => Http::response(['status_code' => 'FINISHED']),
        'graph.facebook.com/v21.0/222/media_publish' => Http::response(['id' => 'ig1']),
        'graph.facebook.com/v21.0/ig1*' => Http::response(['permalink' => 'https://www.instagram.com/p/abc/']),
    ]);
    // One post per platform per run, and none while paused.
    $this->settings->set('social.paused', '1');
    expect($publisher->run())->toBe(0);
    $this->settings->set('social.paused', '0');
    expect($publisher->run())->toBe(2);
    $first = $posts[0]->fresh();
    expect($first->status)->toBe('published')->and($first->targets()->where('platform', 'facebook')->value('url'))->toBe('https://www.facebook.com/111_9')
        ->and($first->targets()->where('platform', 'instagram')->value('url'))->toBe('https://www.instagram.com/p/abc/');
    Http::assertSent(fn ($r) => str_contains($r->url(), '/111/photos') && $r['caption'] === $first->caption && str_ends_with((string) $r['url'], '-square.jpg'));
    Notification::assertSentTo($this->a->leader, InAppNotification::class, fn ($n) => $n->type === 'social.featured');
    // The gap between posts holds the second one back…
    expect($publisher->run())->toBe(0)->and($posts[1]->fresh()->status)->toBe('approved');
    // …until enough time has passed.
    $this->travel(121)->minutes();
    expect($publisher->run())->toBe(2)->and($posts[1]->fresh()->status)->toBe('published');
});

it('retries a failing platform, then marks it failed; staff can retry, pause and pull', function () {
    Drafts::run($this->today);
    $p = ($this->ready)(SocialPost::where('kind', 'top_senders')->firstOrFail());
    app(App\Domains\Social\Review::class)->approve($p, $this->owner);
    ($this->connect)();
    $this->settings->set('social.meta.ig_id', null);
    $p->targets()->where('platform', 'instagram')->delete();
    $this->settings->set('social.gap_minutes', '0');
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Bad token']], 400)]);
    $publisher = app(Publisher::class);
    foreach (range(1, 3) as $i) {
        $publisher->run();
    }
    $t = $p->targets()->where('platform', 'facebook')->sole();
    expect($t->status)->toBe('failed')->and($t->attempts)->toBe(3)->and($t->error)->toContain('Bad token')->and($p->fresh()->status)->toBe('failed');

    $staff = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $staff->assignRole(App\Domains\Identity\Authorization\Permissions::SUPER_ADMIN);
    $this->actingAs($staff)->post("/admin/social/posts/{$p->ulid}/retry")->assertSessionHasNoErrors();
    expect($p->fresh()->status)->toBe('approved')->and($t->fresh()->status)->toBe('pending');
    $this->post("/admin/social/posts/{$p->ulid}/pause")->assertSessionHasNoErrors();
    expect($p->fresh()->status)->toBe('paused')->and($publisher->run())->toBe(0);
    $this->post("/admin/social/posts/{$p->ulid}/resume");
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['graph.facebook.com/v21.0/111/photos' => Http::response(['post_id' => '111_5']), 'graph.facebook.com/v21.0/111_5*' => Http::response(['success' => true])]);
    expect($publisher->run())->toBe(1)->and($p->fresh()->status)->toBe('published');
    // Pulling a published post takes it down on Facebook.
    $this->post("/admin/social/posts/{$p->ulid}/pull", ['reason' => 'Team asked'])->assertSessionHas('status', 'social-pull');
    Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/111_5'));
    expect($p->fresh()->status)->toBe('pulled')->and($p->fresh()->note)->toBe('Team asked');
    $this->get('/admin/social')->assertInertia(fn ($pg) => $pg->component('admin/social/Index')->where('accounts.facebook.connected', true)->has('posts', 2));
});

it('connects the Facebook Page and Instagram through Meta sign-in, checking the state', function () {
    $staff = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $staff->assignRole(App\Domains\Identity\Authorization\Permissions::SUPER_ADMIN);
    $this->actingAs($staff)->put('/admin/social/settings', ['paused' => false, 'daily_cap' => 3, 'gap_minutes' => 120, 'meta_app_id' => '123', 'meta_app_secret' => 'shh'])->assertSessionHasNoErrors();
    $this->settings->flush();
    expect($this->settings->masked('social.meta.app_secret'))->toBe('••••••••shh');
    $go = $this->get('/admin/social/connect/meta');
    expect($go->headers->get('Location'))->toStartWith('https://www.facebook.com/v21.0/dialog/oauth')->toContain('instagram_content_publish');
    parse_str((string) parse_url((string) $go->headers->get('Location'), PHP_URL_QUERY), $q);
    $this->get('/admin/social/callback/meta?code=x&state=wrong')->assertSessionHasErrors('connect');
    Http::fake([
        'graph.facebook.com/v21.0/oauth/access_token*' => Http::response(['access_token' => 'tok']),
        'graph.facebook.com/v21.0/me/accounts*' => Http::response(['data' => [['id' => '777', 'name' => 'Team to Team Referrals', 'access_token' => 'pt', 'instagram_business_account' => ['id' => '888', 'username' => 'teamtoteam']]]]),
    ]);
    $this->get('/admin/social/connect/meta');
    $state = session('social_oauth_state');
    $this->get('/admin/social/callback/meta?code=x&state='.$state)->assertRedirect('/admin/social')->assertSessionHas('status', 'social-connected');
    $this->settings->flush();
    expect($this->settings->get('social.meta.page_id'))->toBe('777')->and($this->settings->get('social.meta.page_token'))->toBe('pt')
        ->and(app(App\Domains\Social\Accounts::class)->connected('instagram'))->toBeTrue();
    $this->post('/admin/social/disconnect/meta');
    $this->settings->flush();
    expect(app(App\Domains\Social\Accounts::class)->connected('facebook'))->toBeFalse();
    $this->post('/logout');
    $this->actingAs($this->owner)->get('/admin/social')->assertForbidden();
});

it('renders the artwork and a reel with the brand, the teams and the numbers', function () {
    if (! Reel::available()) {
        $this->markTestSkipped('rsvg-convert or ffmpeg is not installed here.');
    }
    $art = ['kind' => 'top_senders', 'label' => 'November 2026', 'group' => 'Solar Installers Network', 'headline' => 'Top referral senders', 'sub' => 'The teams that sent the most referrals in November',
        'items' => [['name' => 'Lone Star Solar', 'place' => 'Austin, TX', 'value' => 3, 'unit' => 'referrals sent']], 'cta' => 'Claim your city: teamtoteamreferrals.com', 'seed' => 'x'];
    $svg = PostArt::svg('square', $art);
    expect($svg)->toContain('Lone Star Solar')->toContain('Top referral')->toContain('teamtoteamreferrals.com');
    $png = PostArt::png($svg);
    expect(getimagesizefromstring($png))->toMatchArray([0 => 1080, 1 => 1080])
        ->and(getimagesizefromstring(PostArt::jpeg(PostArt::png(PostArt::svg('portrait', $art))))['mime'])->toBe('image/jpeg');
    Reel::$seconds = 2;
    try {
        $mp4 = Reel::render($art);
    } finally {
        Reel::$seconds = 12;
    }
    expect(strlen($mp4))->toBeGreaterThan(10000)->and(substr($mp4, 4, 4))->toBe('ftyp');
});
