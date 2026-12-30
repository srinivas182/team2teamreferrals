<?php

use App\Domains\Billing\Invoicing;
use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Brokers\BrokerApprovalMail;
use App\Domains\Network\Brokers\BrokerMovedMail;
use App\Domains\Network\Brokers\Brokers;
use App\Domains\Network\Brokers\PlatformTerms;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Settings\Settings;
use App\Domains\Referrals\Referrals;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Notification::fake();
    Mail::fake();
    Illuminate\Support\Facades\Storage::fake('private');
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $this->travelTo('2027-03-01 09:00:00');
    $this->g = Group::query()->whereHas('industry', fn ($q) => $q->where('slug', 'real-estate'))->where('is_launch', true)->firstOrFail();
    $this->g->forceFill(['status' => 'live'])->save(); // only live networks can be claimed
    $this->g->industry->forceFill(['license_required' => false])->save();
    $this->g->forceFill(['rules' => [...$this->g->rules, 'auto_approve' => false]])->save();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get(); // 1 Hurricane, 2 Austin, 3 Houston
    $this->owner = User::factory()->create(['first_name' => 'Jessica', 'last_name' => 'Hale']);
    $this->team = tap(Team::forLeader($this->owner))->update(['name' => 'Red Rock Realty Team']);
    $this->broker = ['brokerage_name' => 'Red Rock Realty', 'broker_name' => 'Chris Dunn', 'broker_email' => 'chris@redrock.example', 'broker_license' => 'UT-778899', 'license_state' => 'UT'];
    $this->admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $this->admin->assignRole(Permissions::SUPER_ADMIN);
    // Apply, then a super admin approves the application.
    $this->claim = function (Team $team, City $city, array $broker = []) {
        $this->actingAs($team->leader)->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $city->id, ...$broker, 'agreement' => 'standard', 'agreement_consent' => true])->assertSessionHasNoErrors();
        $app = (int) DB::table('seat_applications')->where('team_id', $team->id)->latest('id')->value('id');
        app(Seats::class)->approve($app, $this->admin);
    };
    // The broker's link, taken from the email we queued.
    $this->link = function (): string {
        $mail = Mail::queued(BrokerApprovalMail::class)->last();

        return (string) str($mail->link)->after('/broker/');
    };
});

it('asks for the brokerage when applying, emails the broker once the seat is approved, and keeps the team waiting until then', function () {
    $this->actingAs($this->owner)->get("/app/groups/{$this->g->slug}/apply")->assertInertia(fn ($p) => $p->where('broker.onFile', false)->where('billing.needsBroker', true)->where('billing.card', null));
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[0]->id])->assertSessionHasErrors(['brokerage_name', 'broker_email', 'broker_license', 'license_state']);
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[0]->id, ...$this->broker])->assertSessionHasErrors('agreement');
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[0]->id, ...$this->broker, 'agreement' => 'standard', 'agreement_consent' => true])->assertSessionHasNoErrors();
    expect(Brokers::current($this->team)->status)->toBe('draft');
    // The broker's account is made and they're welcomed at once; the approval link waits until the seat is approved.
    Mail::assertNotQueued(BrokerApprovalMail::class);
    Mail::assertQueued(App\Domains\Network\Brokers\BrokerNoticeMail::class, fn ($m) => $m->hasTo('chris@redrock.example') && str_contains($m->lines[1], 'referral form'));
    app(Seats::class)->approve((int) DB::table('seat_applications')->where('team_id', $this->team->id)->value('id'), $this->admin);
    $row = Brokers::current($this->team);
    expect($row->status)->toBe('pending')->and($row->expires_at)->toStartWith('2027-03-08');
    Mail::assertQueued(BrokerApprovalMail::class, fn ($m) => $m->hasTo('chris@redrock.example') && $m->row['brokerage_name'] === 'Red Rock Realty');
    Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => $n->title === 'We’ve asked your broker to approve your team');
    // Nothing is locked while it waits: every page opens, with a reminder; the Brokerage page shows the request.
    $this->actingAs($this->owner)->get('/app')->assertOk()->assertInertia(fn ($p) => $p->where('brokerPending', true));
    $this->get('/app/team')->assertOk();
    $this->get('/app/brokerage')->assertOk()->assertInertia(fn ($p) => $p->component('app/Brokerage')->where('gated', true)->where('brokerage.status', 'pending')->where('brokerage.brokerName', 'Chris Dunn'));
    // Its city's referrals don't go to it yet.
    expect(app(Referrals::class)->route($this->g, $this->cities[0])['team'])->toBeNull();
});

it('lets the broker review the team and the Platform Terms (no fees), then approve with a typed signature', function () {
    ($this->claim)($this->team, $this->cities[0], $this->broker);
    $token = ($this->link)();
    $this->post('/logout');
    $this->get("/broker/{$token}")->assertOk()->assertInertia(fn ($p) => $p->component('BrokerApproval')->where('request.summary.team', 'Red Rock Realty Team')
        ->where('request.brokerageName', 'Red Rock Realty')->where('terms.approved', false)->missing('network')
        ->where('agreement.2.title', 'A software provider only')->where('agreement', fn ($a) => ! str_contains(json_encode($a), '%'))->where('version', PlatformTerms::VERSION));
    $this->post("/broker/{$token}/approve", ['signed_name' => ''])->assertSessionHasErrors(['signed_name', 'consent']);
    $this->get("/broker/{$token}")->assertInertia(fn ($p) => $p->where('needsForm', true)); // the form is recommended, not required
    $this->post("/broker/{$token}/approve", ['signed_name' => 'Chris Dunn', 'consent' => true, 'form' => pdfFile('red-rock.pdf')])->assertRedirect("/broker/{$token}")->assertSessionHas('status', 'broker-approved');
    expect(App\Domains\Network\Brokers\BrokerageForms::forTeam($this->team)->file_name)->toBe('red-rock.pdf');
    $row = Brokers::current($this->team);
    expect($row->status)->toBe('approved')->and($row->signed_name)->toBe('Chris Dunn')->and($row->agreement_version)->toBe(PlatformTerms::VERSION)
        ->and($row->agreement_hash)->toBe(PlatformTerms::hash('Red Rock Realty'))->and($row->signed_ip)->not->toBeNull()->and($row->token_hash)->toBeNull();
    Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => $n->title === 'Your broker approved your team');
    // The link is spent; the team is in.
    $this->get("/broker/{$token}")->assertInertia(fn ($p) => $p->where('request', null));
    $this->post("/broker/{$token}/approve", ['signed_name' => 'Chris Dunn', 'consent' => true])->assertStatus(410);
    $this->actingAs($this->owner)->get('/app')->assertOk();
    expect(Brokers::gated($this->team))->toBeFalse()->and(Brokers::blocks($this->team, $this->g))->toBeFalse();
});

it('tells the team when the broker declines, and sends the corrected brokerage again', function () {
    ($this->claim)($this->team, $this->cities[0], $this->broker);
    $this->post('/broker/'.($this->link)().'/decline', ['reason' => 'Not with our brokerage'])->assertSessionHas('status', 'broker-declined');
    expect(Brokers::current($this->team)->status)->toBe('declined');
    Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => $n->title === 'Your broker didn’t approve your team' && str_contains($n->body, 'Not with our brokerage'));
    $this->actingAs($this->owner)->post('/app/brokerage', [...$this->broker, 'brokerage_name' => 'Summit Realty', 'broker_email' => 'ana@summit.example'])->assertSessionHas('status', 'broker-sent');
    expect(Brokers::current($this->team))->status->toBe('pending')->brokerage_name->toBe('Summit Realty');
    Mail::assertQueued(BrokerApprovalMail::class, fn ($m) => $m->hasTo('ana@summit.example'));
    Mail::assertNotQueued(BrokerMovedMail::class); // the first broker never approved, so there's nobody to tell
});

it('reminds the broker on days 3 and 6, expires the link on day 7, and lets the owner send it again', function () {
    ($this->claim)($this->team, $this->cities[0], $this->broker);
    $tick = fn (string $day) => tap($this->travelTo($day.' 10:05:00'), fn () => Artisan::call('t2t:brokers:tick'));
    $tick('2027-03-03');
    Mail::assertQueued(BrokerApprovalMail::class, 1);
    $tick('2027-03-04');
    $tick('2027-03-04');
    Mail::assertQueued(BrokerApprovalMail::class, 2);
    expect(Mail::queued(BrokerApprovalMail::class)->last()->reminder)->toBeTrue();
    $tick('2027-03-07');
    Mail::assertQueued(BrokerApprovalMail::class, 3);
    $tick('2027-03-08');
    expect(Brokers::current($this->team)->status)->toBe('expired');
    Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => $n->title === 'Your broker hasn’t replied');
    // Only the owner can send it again; it gets a fresh 7 days.
    $assistant = User::factory()->create();
    DB::table('team_members')->insert(['team_id' => $this->team->id, 'user_id' => $assistant->id, 'role' => 'assistant', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($assistant)->post('/app/brokerage/resend')->assertForbidden();
    $this->actingAs($this->owner)->post('/app/brokerage/resend')->assertSessionHas('status', 'broker-sent');
    expect(Brokers::current($this->team))->status->toBe('pending')->expires_at->toStartWith('2027-03-15');
    $this->post('/app/brokerage/resend')->assertSessionHasErrors('resend'); // just sent
});

it('releases the city after 14 days when a new team’s broker never approves', function () {
    ($this->claim)($this->team, $this->cities[0], $this->broker);
    $seat = Seat::query()->where('primary_team_id', $this->team->id)->firstOrFail();
    $this->travelTo('2027-03-14 10:05:00');
    Artisan::call('t2t:brokers:tick');
    expect($seat->fresh()->primary_team_id)->toBe($this->team->id);
    $this->travelTo('2027-03-15 10:05:00');
    Artisan::call('t2t:brokers:tick');
    expect($seat->fresh()->primary_team_id)->toBeNull();
    Notification::assertSentTo($this->owner, InAppNotification::class, fn ($n) => str_contains($n->title, 'seat was released'));
});

it('handles a brokerage change: the old broker is told, the new one approves, and the team keeps its city meanwhile', function () {
    ($this->claim)($this->team, $this->cities[0], $this->broker);
    $this->post('/broker/'.($this->link)().'/approve', ['signed_name' => 'Chris Dunn', 'consent' => true, 'form' => pdfFile()]);
    $this->actingAs($this->owner)->post('/app/brokerage', $this->broker)->assertSessionHasErrors('broker_email'); // same broker, already approved
    $this->post('/app/brokerage', ['brokerage_name' => 'Summit Realty', 'broker_name' => 'Ana Ruiz', 'broker_email' => 'ana@summit.example', 'broker_license' => 'UT-1', 'license_state' => 'UT'])
        ->assertSessionHas('status', 'broker-sent');
    Mail::assertQueued(BrokerMovedMail::class, fn ($m) => $m->hasTo('chris@redrock.example') && $m->newBrokerage === 'Summit Realty');
    Mail::assertQueued(BrokerApprovalMail::class, fn ($m) => $m->hasTo('ana@summit.example'));
    expect(Brokers::gated($this->team))->toBeTrue();
    $this->get('/app')->assertOk()->assertInertia(fn ($p) => $p->where('brokerPending', true));
    $this->travelTo('2027-04-01 10:05:00');
    Artisan::call('t2t:brokers:tick');
    expect(Seat::query()->where('primary_team_id', $this->team->id)->exists())->toBeTrue(); // never released for a change
});

it('lets a team join without a card, and bills it nothing before its first lead', function () {
    $s = app(Settings::class);
    $s->set('payments.driver', 'stripe');
    $s->set('payments.stripe.publishable_key', 'pk_test_123');
    $s->set('payments.stripe.secret_key', 'sk_test_abc', secret: true);
    $solar = Group::where('slug', 'solar-installers-network')->firstOrFail();
    expect($solar->pricing['usage_fee'])->toBeTrue();
    $t = Team::forLeader(User::factory()->create());
    $this->actingAs($t->leader)->post('/app/groups/solar-installers-network/apply', ['city_id' => $this->cities[1]->id, 'license_number' => 'CSLB-123456'])->assertSessionHasNoErrors();
    $this->travelTo('2027-06-01 06:00:00');
    app(Invoicing::class)->run('2027-05');
    expect(DB::table('invoices')->where(['owner_type' => 'team', 'owner_id' => $t->id])->count())->toBe(0);
    // Not a real estate network: no broker needed.
    expect(Brokers::required($t))->toBeFalse();
});

it('shows admins the Platform Terms and lets only a super admin record the attorney’s approval', function () {
    $this->actingAs($this->admin)->get('/admin/platform-terms')->assertOk()->assertInertia(fn ($p) => $p->component('admin/PlatformTerms')->where('terms.approved', false)
        ->where('industries', ['Commercial real estate', 'Land sales', 'Real estate (residential)'])->where('wording.0.title', 'Parties'));
    $this->post('/admin/platform-terms/approve', ['attorney' => 'Smith & Co'])->assertSessionHasErrors('confirm');
    $this->post('/admin/platform-terms/approve', ['attorney' => 'Smith & Co', 'confirm' => true])->assertSessionHas('status', 'platform-terms-approved');
    expect(PlatformTerms::get())->approved->toBeTrue()->approved_by->toBe('Smith & Co');
    $staff = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $staff->assignRole(Permissions::STAFF);
    $staff->givePermissionTo('industries.manage');
    $this->actingAs($staff)->post('/admin/platform-terms/approve', ['attorney' => 'X', 'confirm' => true])->assertForbidden();
    $this->get('/admin/network-brokerage')->assertNotFound();
});
