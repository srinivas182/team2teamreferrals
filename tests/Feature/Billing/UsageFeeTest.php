<?php

use App\Domains\Billing\Invoicing;
use App\Domains\Billing\UsageFee;
use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Referrals\Referrals;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    withoutBrokerApproval();
    app(App\Domains\Platform\Settings\Settings::class)->set('modules.training', '0'); // about billing, not training
    Notification::fake();
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $this->travelTo('2027-03-01 08:00:00');
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get(); // 1 Hurricane, 2 Austin, 3 Houston
    $this->team = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Hurricane Sun']);
    $this->other = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Austin Solar']);
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $this->team, $this->cities[1], 'L', null), null);
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $this->other, $this->cities[2], 'L', null), null);
    $this->seat = Seat::query()->where('primary_team_id', $this->team->id)->firstOrFail();
    $ans = collect(app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'])->mapWithKeys(fn ($f) => [$f['key'] => match ($f['type']) {
        'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
    }])->all();
    // A lead from Austin to our Hurricane seat (sent; accepting it is up to the test).
    $this->lead = fn (string $phone = '+14355550401') => app(Referrals::class)->send($this->other->leader, $this->g, $this->cities[1], [...$ans, 'client_name' => 'Tom Brennan', 'client_phone' => $phone], true, null, true)['referral'];
    $this->started = fn () => Notification::sent($this->team->leader, InAppNotification::class)->filter(fn ($n) => str_contains($n->title, 'Your first lead in'))->values();
});

it('gives a new team 60 free days and charges nothing until it accepts its first lead, however long that takes', function () {
    expect($this->seat->trial_ends_at->toDateString())->toBe('2027-04-30')
        ->and(UsageFee::seatStatus($this->seat->fresh()))->toMatchArray(['reason' => 'no_lead', 'fee' => 149, 'freeUntil' => 'Apr 29, 2027', 'startsOn' => null]);
    // A founding seat: months pass with no lead, and nothing is billed.
    $this->travelTo('2027-08-01 06:00:00');
    app(Invoicing::class)->run('2027-07');
    expect(DB::table('invoices')->count())->toBe(0)->and(UsageFee::seatStatus($this->seat->fresh())['reason'])->toBe('no_lead');
    // Sending referrals changes nothing either: only a lead received and accepted starts the fee.
    app(Referrals::class)->accept(($this->lead)()->fresh(), $this->team->leader);
    expect($this->seat->fresh()->fee_starts_on->toDateString())->toBe('2027-08-01');
});

it('starts the fee after the free days when the first lead comes during them, and tells the team once', function () {
    $this->travelTo('2027-03-20 10:00:00');
    $ref = ($this->lead)();
    expect($this->seat->fresh()->fee_lead_at)->toBeNull(); // offered, not accepted: nothing yet
    app(Referrals::class)->accept($ref->fresh(), $this->team->leader);
    $seat = $this->seat->fresh();
    expect($seat->fee_starts_on->toDateString())->toBe('2027-04-30')->and(UsageFee::seatStatus($seat))->toMatchArray(['reason' => 'starts', 'startsOn' => 'Apr 30, 2027', 'leadOn' => 'Mar 20, 2027'])
        ->and(($this->started)())->toHaveCount(1)->and(($this->started)()[0]->body)->toContain('Your free days run until Apr 29, 2027, then the Platform Usage Fee of $149 a month starts on Apr 30, 2027')
        ->and(($this->started)()[0]->body)->toContain('Please add a card');
    // A second lead changes nothing.
    app(Referrals::class)->accept(($this->lead)('+14355550402')->fresh(), $this->team->leader);
    expect(($this->started)())->toHaveCount(1)->and($this->seat->fresh()->fee_starts_on->toDateString())->toBe('2027-04-30');
    // They add a card. April is free; May is billed in full.
    Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => Illuminate\Support\Facades\Http::response(['id' => 'pi_1', 'status' => 'succeeded'])]);
    DB::table('billing_customers')->insert(['owner_type' => 'team', 'owner_id' => $this->team->id, 'stripe_customer_id' => 'cus_1', 'payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'created_at' => now(), 'updated_at' => now()]);
    $this->travelTo('2027-05-01 06:00:00');
    app(Invoicing::class)->run('2027-04');
    expect((int) DB::table('invoices')->sum('total_cents'))->toBe((int) round(14900 / 30)); // Apr 30 only
    $this->travelTo('2027-06-01 06:00:00');
    app(Invoicing::class)->run('2027-05');
    expect((int) DB::table('invoices')->latest('id')->value('total_cents'))->toBe(14900)
        ->and(UsageFee::seatStatus($this->seat->fresh()))->toMatchArray(['reason' => 'paying', 'startsOn' => 'Apr 30, 2027']);
});

it('gives 30 more free days when no lead was accepted in the free days, and starts the fee when they end', function () {
    $this->travelTo('2027-05-01 09:00:00'); // free days ended Apr 30 with no lead
    Artisan::call('t2t:billing:card-check');
    Artisan::call('t2t:billing:card-check');
    expect(Notification::sent($this->team->leader, InAppNotification::class)->filter(fn ($n) => str_contains($n->title, '30 more free days'))->count())->toBe(1)
        ->and(UsageFee::seatStatus($this->seat->fresh()))->toMatchArray(['reason' => 'no_lead', 'extended' => true, 'freeUntil' => 'May 29, 2027']);
    // A lead accepted in the extension: the fee starts when it ends.
    $this->travelTo('2027-05-10 09:00:00');
    app(Referrals::class)->accept(($this->lead)()->fresh(), $this->team->leader);
    expect($this->seat->fresh()->fee_starts_on->toDateString())->toBe('2027-05-30')
        ->and(UsageFee::text($this->g->fresh()))->toContain('No lead in that time? You get 30 more free days.');
});

it('charges nothing when the network has the fee switched off, and says so (a small network pays like any other)', function () {
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'usage_fee' => false]])->save();
    app(Referrals::class)->accept(($this->lead)()->fresh(), $this->team->leader);
    expect(($this->started)())->toHaveCount(0); // nothing to start telling them about
    expect(UsageFee::seatStatus($this->seat->fresh())['reason'])->toBe('off')->and(UsageFee::text($this->g->fresh()))->toBe('Free to use: this network has no Platform Usage Fee.');
    $this->travelTo('2027-06-01 06:00:00');
    expect(app(Invoicing::class)->run('2027-05'))->toBe(0);
});

it('starts again from nothing for the next team when a seat changes hands', function () {
    app(Referrals::class)->accept(($this->lead)()->fresh(), $this->team->leader);
    expect($this->seat->fresh()->fee_lead_at)->not->toBeNull();
    app(Seats::class)->release($this->seat->fresh(), 'left', null);
    expect($this->seat->fresh())->fee_lead_at->toBeNull()->fee_starts_on->toBeNull();
});

it('lets a super admin set the fee, founding price, free days and small-group number per group, or switch the fee off', function () {
    $admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $admin->assignRole(Permissions::SUPER_ADMIN);
    $values = ['usage_fee' => true, 'seat_price' => 97, 'founding_price' => 79, 'free_days' => 30, 'extension_days' => 15, 'annual_months_free' => 2, 'discounts' => ['2' => 0, '5' => 0, '20' => 0]];
    $this->actingAs($admin)->put('/admin/groups/solar-installers-network/pricing', ['when' => 'now', 'values' => [...$values, 'founding_price' => 120]])->assertSessionHasErrors('founding_price');
    $this->put('/admin/groups/solar-installers-network/pricing', ['when' => 'now', 'values' => $values])->assertSessionHas('status', 'group-saved');
    expect(UsageFee::settings($this->g->fresh()))->toBe(['on' => true, 'fee' => 97, 'founding' => 79, 'free_days' => 30, 'extension_days' => 15])
        ->and(UsageFee::text($this->g->fresh()))->toBe('Free to join, no card needed. Your first 30 days are free, and you pay nothing until you accept your first lead in your city. No lead in that time? You get 15 more free days. After that the Platform Usage Fee is $97 a month per city.');
    $this->get('/admin/groups/solar-installers-network')->assertInertia(fn ($p) => $p->where('group.pricing.seat_price', 97)->where('group.pricing.usage_fee', true)->missing('group.pricing.trial_months'));
    // A new team in the group gets the group's free days.
    $t = Team::forLeader(User::factory()->create());
    app(Seats::class)->approve(app(Seats::class)->apply($this->g->fresh(), $t, $this->cities[3], 'L', null), null);
    expect(Seat::query()->where('primary_team_id', $t->id)->firstOrFail()->trial_ends_at->toDateString())->toBe('2027-03-31');
    $this->put('/admin/groups/solar-installers-network/pricing', ['when' => 'now', 'values' => [...$values, 'usage_fee' => false]])->assertSessionHas('status', 'group-saved');
    expect(UsageFee::settings($this->g->fresh())['on'])->toBeFalse();
});

it('reads an older monthly trial as 30 days a month', function () {
    $this->g->forceFill(['pricing' => ['seat_price' => 25, 'trial_months' => 2]])->save();
    expect(UsageFee::settings($this->g->fresh()))->toBe(['on' => true, 'fee' => 25, 'founding' => 149, 'free_days' => 60, 'extension_days' => 30]);
});

it('shows each city’s fee status on the dashboard and the Billing page', function () {
    $this->actingAs($this->team->leader)->get('/app')->assertInertia(fn ($p) => $p->where('sharing.0.reason', 'no_lead')->where('sharing.0.freeUntil', 'Apr 29, 2027')->where('sharing.0.fee', 149));
    $this->get('/app/billing')->assertInertia(fn ($p) => $p->where('accounts.0.seats.0.price', 149)->where('accounts.0.seats.0.fee.reason', 'no_lead'));
});
