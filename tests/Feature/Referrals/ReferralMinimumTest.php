<?php

use App\Domains\Billing\Invoicing;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Referrals\ReferralMinimum;
use App\Domains\Referrals\Referrals;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Notification::fake();
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $this->travelTo('2027-03-10 09:00:00');
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    app(App\Domains\Platform\Settings\Settings::class)->set('modules.training', '0');
    $this->owner = User::factory()->create();
    $this->g->owners()->syncWithoutDetaching([$this->owner->id]);
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get(); // 1 Hurricane, 2 Austin, 3 Houston
    $s = app(Seats::class);
    $this->a = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Hurricane Sun']);
    $this->b = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Austin Solar']);
    $s->approve($s->apply($this->g, $this->a, $this->cities[1], 'L', null), null);
    $s->approve($s->apply($this->g, $this->b, $this->cities[2], 'L', null), null);
    $this->seatA = Seat::query()->where('primary_team_id', $this->a->id)->firstOrFail();
    $this->ans = collect(app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'])->mapWithKeys(fn ($f) => [$f['key'] => match ($f['type']) {
        'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
    }])->all();
    $this->n = 0;
    $this->send = function (Team $from, City $to) {
        $this->n++;

        return app(Referrals::class)->send($from->leader, $this->g->fresh(), $to, [...$this->ans, 'client_name' => "Client {$this->n}", 'client_phone' => '+143555506'.str_pad((string) $this->n, 2, '0', STR_PAD_LEFT)], true, null, true)['referral'];
    };
    $this->titles = fn (User $u) => Notification::sent($u, InAppNotification::class)->map(fn ($n) => $n->title)->values();
});

it('checks a new team from its first full month, reminds it on the 21st and 2 days before the end, then makes it inactive in that network', function () {
    expect($this->seatA->minimum_from->toDateString())->toBe('2027-04-01')->and(ReferralMinimum::required($this->g))->toBe(1);
    // March isn't checked: nobody is reminded or made inactive.
    $this->travelTo('2027-03-21 08:20:00');
    Artisan::call('t2t:referrals:minimum');
    $this->travelTo('2027-04-01 08:20:00');
    Artisan::call('t2t:referrals:minimum');
    expect($this->seatA->fresh()->referral_paused_at)->toBeNull();
    // April: B sends one, A sends none.
    ($this->send)($this->b, $this->cities[1]);
    $this->travelTo('2027-04-21 08:20:00');
    Artisan::call('t2t:referrals:minimum');
    Artisan::call('t2t:referrals:minimum');
    expect($this->titles->__invoke($this->a->leader)->filter(fn ($t) => $t === 'Send 1 more referral in '.$this->g->name.' this month')->count())->toBe(1)
        ->and($this->titles->__invoke($this->b->leader)->filter(fn ($t) => str_contains($t, 'more referral'))->count())->toBe(0);
    $this->travelTo('2027-04-28 08:20:00'); // 30 days in April: 2 days before the end
    Artisan::call('t2t:referrals:minimum');
    Notification::assertSentTo($this->a->leader, InAppNotification::class, fn ($n) => $n->type === 'referral.minimum_last' && str_starts_with($n->title, '2 days left'));
    // A referral B sent A in April that A hasn't accepted yet goes to... nobody (no backup): it's declined and B is told.
    $pending = ($this->send)($this->b, $this->cities[1]);
    $this->travelTo('2027-05-01 08:20:00');
    Artisan::call('t2t:referrals:minimum');
    expect($this->seatA->fresh()->referral_paused_at)->not->toBeNull()->and(Seat::query()->where('primary_team_id', $this->b->id)->first()->referral_paused_at)->toBeNull()
        ->and($pending->fresh()->status)->toBe('declined');
    Notification::assertSentTo($this->a->leader, InAppNotification::class, fn ($n) => $n->title === 'Your team is inactive in '.$this->g->name && str_contains($n->body, 'sent 0 of the 1'));
    Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => str_contains($n->title, 'Hurricane Sun is inactive'));
    // Senders see it, choose a nearby team or save and wait; the lead is listed as missed for A.
    $this->actingAs($this->b->leader)->getJson("/app/send/preview?group={$this->g->slug}&city_id={$this->cities[1]->id}")
        ->assertJsonPath('team', null)->assertJsonPath('holderInactive', 'Hurricane Sun');
    expect(fn () => ($this->send)($this->b, $this->cities[1]))->toThrow(Illuminate\Validation\ValidationException::class);
    $this->post('/app/send/wait', ['group' => $this->g->slug, 'city_id' => $this->cities[1]->id, 'answers' => [...$this->ans, 'client_name' => 'Wendy Wait', 'client_phone' => '+14355550999']])->assertRedirect('/app/drafts');
    expect(DB::table('missed_referrals')->where(['team_id' => $this->a->id, 'reason' => 'minimum'])->count())->toBeGreaterThanOrEqual(1);
    Notification::assertSentTo($this->a->leader, InAppNotification::class, fn ($n) => str_starts_with($n->title, 'You missed a lead in'));
    $this->actingAs($this->a->leader)->get('/app')->assertInertia(fn ($p) => $p->where('minimum.0.inactive', true)->where('missed.0.reason', 'minimum'));
    // The owner sees it and reactivates: checking restarts next month, the waiting sender is told.
    $this->actingAs($this->owner)->get("/app/group/{$this->g->slug}/referrals")->assertInertia(fn ($p) => $p->where('minimum.inactive.0.team', 'Hurricane Sun'));
    $this->post("/app/group/{$this->g->slug}/minimum/{$this->a->id}", ['action' => 'reactivate', 'reason' => 'Promised to send more'])->assertSessionHas('status', 'minimum-reactivate');
    expect($this->seatA->fresh()->referral_paused_at)->toBeNull()->and($this->seatA->fresh()->minimum_from->toDateString())->toBe('2027-06-01');
    Notification::assertSentTo($this->b->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'can take referrals again') && str_contains((string) $n->url, '/app/send?draft='));
    $this->actingAs($this->b->leader)->getJson("/app/send/preview?group={$this->g->slug}&city_id={$this->cities[1]->id}")->assertJsonPath('team', 'Hurricane Sun');
});

it('sends new leads to the backup while inactive, keeps accepted ones, and lets the owner release the city', function () {
    $c = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Backup Bros']);
    $s = app(Seats::class);
    $s->approve($s->apply($this->g, $c, $this->cities[1], 'L', null), null); // becomes A's backup
    expect($this->seatA->fresh()->backup_team_id)->toBe($c->id);
    $kept = ($this->send)($this->b, $this->cities[1]);
    app(Referrals::class)->accept($kept->fresh(), $this->a->leader);
    $this->travelTo('2027-04-15 10:00:00');
    ($this->send)($c, $this->cities[2]); // C and B each send in April; A sends nothing
    ($this->send)($this->b, $this->cities[1]);
    $this->travelTo('2027-05-01 08:20:00');
    Artisan::call('t2t:referrals:minimum');
    expect($this->seatA->fresh()->referral_paused_at)->not->toBeNull()->and($kept->fresh()->status)->toBe('accepted');
    $this->actingAs($this->b->leader)->getJson("/app/send/preview?group={$this->g->slug}&city_id={$this->cities[1]->id}")
        ->assertJsonPath('team', 'Backup Bros')->assertJsonPath('holderInactive', 'Hurricane Sun');
    $new = ($this->send)($this->b, $this->cities[1]);
    expect($new->receiver_team_id)->toBe($c->id);
    // A can still send while inactive.
    expect(($this->send)($this->a, $this->cities[2])->receiver_team_id)->toBe($this->b->id);
    // Release: another team can claim the city.
    $this->actingAs($this->owner)->post("/app/group/{$this->g->slug}/minimum/{$this->a->id}", ['action' => 'release', 'reason' => 'Didn’t send for months'])->assertSessionHas('status', 'minimum-release');
    expect($this->seatA->fresh()->primary_team_id)->not->toBe($this->a->id);
});

it('pauses the usage fee for the days a team is inactive, never applies in restricted networks, and can be turned off', function () {
    plainFee($this->g);
    $this->travelTo('2027-05-01 08:20:00');
    DB::table('seats')->where('id', $this->seatA->id)->update(['fee_lead_at' => '2027-03-15', 'fee_starts_on' => '2027-03-15']);
    Artisan::call('t2t:referrals:minimum');
    $this->travelTo('2027-05-11 10:00:00');
    $this->actingAs($this->owner)->post("/app/group/{$this->g->slug}/minimum/{$this->a->id}", ['action' => 'reactivate', 'reason' => 'Good reason'])->assertSessionHasNoErrors();
    expect(Invoicing::pausedDays($this->seatA->fresh(), Carbon\CarbonImmutable::parse('2027-05-01'), Carbon\CarbonImmutable::parse('2027-05-31 23:59:59')))->toBe(10);
    // 0 turns it off.
    $this->g->forceFill(['rules' => [...$this->g->rules, 'min_referrals' => 0]])->save();
    expect(ReferralMinimum::required($this->g->fresh()))->toBe(0);
    // Restricted networks never have a minimum.
    $restricted = Group::query()->whereHas('industry', fn ($q) => $q->where('tier', 'B'))->first();
    if ($restricted !== null) {
        $restricted->forceFill(['rules' => [...$restricted->rules, 'min_referrals' => 3]])->save();
        expect(ReferralMinimum::required($restricted->fresh()))->toBe(0);
    }
});
