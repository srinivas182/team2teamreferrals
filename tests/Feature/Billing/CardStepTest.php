<?php

use App\Domains\Billing\Invoicing;
use App\Domains\Billing\UsageFee;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Settings\Settings;
use App\Domains\Referrals\Referrals;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    withoutBrokerApproval();
    Notification::fake();
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $s = app(Settings::class);
    $s->set('modules.training', '0');
    $s->set('payments.driver', 'stripe');
    $s->set('payments.stripe.publishable_key', 'pk_test_123');
    $s->set('payments.stripe.secret_key', 'sk_test_abc', secret: true);
    Http::fake(['api.stripe.com/*' => fn ($r) => match (true) {
        str_contains($r->url(), '/payment_methods/') => Http::response(['customer' => 'cus_1', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030]]),
        str_contains($r->url(), '/customers') => Http::response(['id' => 'cus_1']),
        default => Http::response(['id' => 'pi_1', 'status' => 'succeeded']),
    }]);
    $this->travelTo('2027-03-01 08:00:00');
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    plainFee($this->g);
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get(); // 1 Hurricane, 2 Austin
    $mk = fn (string $n) => tap(Team::forLeader(User::factory()->create()))->update(['name' => $n]);
    $this->team = $mk('Hurricane Sun');
    $this->backup = $mk('Hurricane Backup');
    $this->sender = $mk('Austin Solar');
    $sv = app(Seats::class);
    $sv->approve($sv->apply($this->g, $this->team, $this->cities[1], 'L', null), null);
    $sv->approve($sv->apply($this->g, $this->backup, $this->cities[1], 'L', null), null);
    $sv->approve($sv->apply($this->g, $this->sender, $this->cities[2], 'L', null), null);
    $this->seat = Seat::query()->where('primary_team_id', $this->team->id)->firstOrFail();
    expect($this->seat->backup_team_id)->toBe($this->backup->id);
    // The free days are over and the first lead is in: the fee started today.
    $this->seat->forceFill(['trial_ends_at' => now()->subDay(), 'fee_lead_at' => now()->subDays(20), 'fee_starts_on' => now()->toDateString()])->save();
    $ans = collect(app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'])->mapWithKeys(fn ($f) => [$f['key'] => match ($f['type']) {
        'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
    }])->all();
    $this->n = 0;
    $this->lead = function () use ($ans) {
        $n = ++$this->n;

        return app(Referrals::class)->send($this->sender->leader, $this->g, $this->cities[1], [...$ans, 'client_name' => "Tom Brennan {$n}", 'client_phone' => '+1435555040'.$n], true, null, true)['referral'];
    };
    $this->check = fn (string $day) => tap($this->travelTo($day.' 09:20:00'), fn () => Artisan::call('t2t:billing:card-check'));
    $this->said = fn (string $needle) => Notification::sent($this->team->leader, InAppNotification::class)->filter(fn ($n) => str_contains($n->title, $needle))->count();
    $this->card = fn () => DB::table('billing_customers')->updateOrInsert(['owner_type' => 'team', 'owner_id' => $this->team->id],
        ['stripe_customer_id' => 'cus_1', 'payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'card_exp_month' => 12, 'card_exp_year' => 2030, 'needs_new_card' => false, 'created_at' => now(), 'updated_at' => now()]);
});

it('reminds every 2 days for the card days, then sends new leads to the backup until a card is added, without locking the team', function () {
    ($this->check)('2027-03-01');
    ($this->check)('2027-03-02');
    ($this->check)('2027-03-03');
    expect(($this->said)('Add a card to keep your'))->toBe(2); // days 0 and 2
    $this->actingAs($this->team->leader)->get('/app')->assertInertia(fn ($p) => $p->where('sharing.0.cardNeeded', true)->where('sharing.0.cardMissing', true)->where('sharing.0.cardBy', 'Mar 8, 2027'));
    expect(($this->lead)()->receiver_team_id)->toBe($this->team->id); // still getting leads during the card days

    ($this->check)('2027-03-08');
    expect($this->seat->fresh()->card_paused_at)->not->toBeNull()->and(($this->said)('New leads for'))->toBe(1);
    $r = ($this->lead)();
    expect($r->receiver_team_id)->toBe($this->backup->id)
        ->and(DB::table('missed_referrals')->where('team_id', $this->team->id)->count())->toBe(1);
    // Not locked: the team still uses the platform and works its clients.
    $this->actingAs($this->team->leader)->get('/app')->assertOk()->assertInertia(fn ($p) => $p->where('sharing.0.cardPaused', true));
    $this->get('/app/send')->assertOk();
    // Nothing is billed for days without a card.
    $this->travelTo('2027-04-01 06:00:00');
    expect(app(Invoicing::class)->run('2027-03'))->toBe(0);
});

it('gives leads back at once when a card is added, and bills the fee from that day', function () {
    ($this->check)('2027-03-08');
    expect($this->seat->fresh()->card_paused_at)->not->toBeNull();
    $this->travelTo('2027-03-10 12:00:00');
    ($this->card)();
    app(UsageFee::class)->cardAdded('team', $this->team->id);
    $seat = $this->seat->fresh();
    expect($seat->card_paused_at)->toBeNull()->and($seat->fee_starts_on->toDateString())->toBe('2027-03-10')->and(($this->said)('are back on'))->toBe(1)
        ->and(($this->lead)()->receiver_team_id)->toBe($this->team->id);
    $this->travelTo('2027-04-01 06:00:00');
    app(Invoicing::class)->run('2027-03');
    expect((int) DB::table('invoices')->value('total_cents'))->toBe((int) round(2500 * 22 / 31)); // Mar 10–31
});

it('adds the card step to the card form: the first card saved resumes leads', function () {
    ($this->check)('2027-03-08');
    app(App\Domains\Billing\BillingAccounts::class)->saveCard('team', $this->team->id, 'pm_1');
    expect($this->seat->fresh()->card_paused_at)->toBeNull();
});

it('releases the city after the release days with no card', function () {
    ($this->check)('2027-03-08');
    ($this->check)('2027-04-06');
    expect($this->seat->fresh()->primary_team_id)->toBe($this->team->id);
    ($this->check)('2027-04-07');
    expect($this->seat->fresh()->primary_team_id)->not->toBe($this->team->id);
});

it('does nothing while payments are off, with a card on file, or before the fee starts', function () {
    app(Settings::class)->set('payments.driver', null);
    ($this->check)('2027-03-20');
    expect($this->seat->fresh()->card_paused_at)->toBeNull()->and(UsageFee::needsCard($this->seat->fresh()))->toBeFalse();
    app(Settings::class)->set('payments.driver', 'stripe');
    ($this->card)();
    ($this->check)('2027-03-21');
    expect($this->seat->fresh()->card_paused_at)->toBeNull();
    DB::table('billing_customers')->delete();
    $this->seat->forceFill(['fee_starts_on' => now()->addDays(10)->toDateString()])->save();
    ($this->check)('2027-03-22');
    expect($this->seat->fresh()->card_paused_at)->toBeNull()->and(($this->said)('Add a card to keep your'))->toBe(0);
    $this->actingAs($this->team->leader)->get('/app')->assertInertia(fn ($p) => $p->where('sharing.0.reason', 'starts')->where('sharing.0.cardMissing', true)->where('sharing.0.cardNeeded', false));
});
