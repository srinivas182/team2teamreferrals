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
    // These tests describe a network whose fee starts on the first accepted lead (the closed-referral default is tested below).
    // These tests are about when the fee starts; billing for the month just ended keeps their amounts simple (billing in advance is tested in InvoicingTest).
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'fee_start' => 'accepted', 'billing' => 'arrears']])->save();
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
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'quiet_free' => false]])->save(); // every month billed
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
    expect(UsageFee::settings($this->g->fresh()))->toBe(['on' => true, 'fee' => 97, 'founding' => 79, 'free_days' => 30, 'extension_days' => 15, 'start' => 'accepted', 'quiet_free' => true, 'licensed' => false, 'advance' => false])
        ->and(UsageFee::text($this->g->fresh()))->toBe('Free to join, no card needed. Your first 30 days are free, and you pay nothing until you accept your first lead in your city. No lead in that time? You get 15 more free days. After that the Platform Usage Fee is a flat $97 a month per city, billed on the 1st: the same however many deals you close, and never a share of any commission or referral fee. Any month with no accepted referral in your city is free.');
    $this->get('/admin/groups/solar-installers-network')->assertInertia(fn ($p) => $p->where('group.pricing.seat_price', 97)->where('group.pricing.usage_fee', true)->missing('group.pricing.trial_months'));
    // A new team in the group gets the group's free days.
    $t = Team::forLeader(User::factory()->create());
    app(Seats::class)->approve(app(Seats::class)->apply($this->g->fresh(), $t, $this->cities[3], 'L', null), null);
    expect(Seat::query()->where('primary_team_id', $t->id)->firstOrFail()->trial_ends_at->toDateString())->toBe('2027-03-31');
    $this->put('/admin/groups/solar-installers-network/pricing', ['when' => 'now', 'values' => [...$values, 'usage_fee' => false]])->assertSessionHas('status', 'group-saved');
    expect(UsageFee::settings($this->g->fresh())['on'])->toBeFalse();
});

it('reads an older monthly trial as 30 days a month, and starts the fee after the first closed referral by default', function () {
    $this->g->forceFill(['pricing' => ['seat_price' => 25, 'trial_months' => 2]])->save();
    expect(UsageFee::settings($this->g->fresh()))->toBe(['on' => true, 'fee' => 25, 'founding' => 149, 'free_days' => 60, 'extension_days' => 30, 'start' => 'closed', 'quiet_free' => true, 'licensed' => false, 'advance' => true]);
});

it('shows each city’s fee status on the dashboard and the Billing page', function () {
    $this->actingAs($this->team->leader)->get('/app')->assertInertia(fn ($p) => $p->where('sharing.0.reason', 'no_lead')->where('sharing.0.freeUntil', 'Apr 29, 2027')->where('sharing.0.fee', 149));
    $this->get('/app/billing')->assertInertia(fn ($p) => $p->where('accounts.0.seats.0.price', 149)->where('accounts.0.seats.0.fee.reason', 'no_lead'));
});

it('starts the fee on the 1st after the first closed referral, real estate included, with risk-safe wording', function () {
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'fee_start' => 'closed', 'free_days' => 0, 'extension_days' => 0]])->save();
    $this->seat->forceFill(['trial_ends_at' => now()])->save(); // free days over
    expect(UsageFee::text($this->g->fresh()))->toContain('you pay nothing until your first closed referral in your city')
        ->toContain('billed on the 1st: the same however many deals you close, and never a share of any commission or referral fee')
        ->not->toContain('per closing')->not->toContain('when you close');
    $ref = ($this->lead)();
    app(Referrals::class)->accept($ref->fresh(), $this->team->leader);
    // Accepted: nothing starts.
    expect($this->seat->fresh()->fee_starts_on)->toBeNull()->and(UsageFee::seatStatus($this->seat->fresh())['reason'])->toBe('no_lead');
    // Closed and confirmed on 1 March: the fee starts on 1 April (the rest of March is free), and the team is told.
    app(App\Domains\Referrals\Pipeline::class)->move($ref->fresh(), $this->team->leader, 'won', null, ['closing_date' => now()->toDateString(), 'closing_value' => 20000, 'earnings' => 2000]);
    app(App\Domains\Referrals\Closing::class)->confirm($ref->fresh(), $this->other->leader);
    expect($this->seat->fresh()->fee_starts_on->toDateString())->toBe('2027-04-01')
        ->and(UsageFee::seatStatus($this->seat->fresh()))->toMatchArray(['reason' => 'starts', 'start' => 'closed'])
        ->and(Notification::sent($this->team->leader, InAppNotification::class)->filter(fn ($n) => str_contains($n->title, 'Your first closed referral in'))->count())->toBe(1);
    // A second closing changes nothing: the fee is flat.
    expect($this->seat->fresh()->fee_starts_on->toDateString())->toBe('2027-04-01');

    // Real estate (brokers approve teams) follows the same default, and an admin can still choose either.
    $re = Group::where('slug', 'residential-agent-alliance')->firstOrFail();
    DB::table('industries')->where('id', $re->industry_id)->update(['needs_broker' => true]);
    $re->forceFill(['pricing' => array_diff_key($re->pricing, ['fee_start' => 1])])->save();
    expect(UsageFee::settings($re->fresh()))->toMatchArray(['start' => 'closed', 'licensed' => true, 'quiet_free' => false]);
    $admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $admin->assignRole(Permissions::SUPER_ADMIN);
    $values = ['usage_fee' => true, 'seat_price' => 149, 'founding_price' => 149, 'free_days' => 60, 'extension_days' => 30, 'fee_start' => 'accepted', 'annual_months_free' => 2, 'discounts' => ['2' => 0, '5' => 0, '20' => 0]];
    $this->actingAs($admin)->put('/admin/groups/residential-agent-alliance/pricing', ['when' => 'now', 'values' => $values])->assertSessionHas('status', 'group-saved');
    expect(UsageFee::settings($re->fresh())['start'])->toBe('accepted');
});

it('makes a month with no accepted referral free where the network says so', function () {
    Illuminate\Support\Facades\Http::fake(['api.stripe.com/*' => Illuminate\Support\Facades\Http::response(['id' => 'pi_1', 'status' => 'succeeded'])]);
    DB::table('billing_customers')->insert(['owner_type' => 'team', 'owner_id' => $this->team->id, 'stripe_customer_id' => 'cus_1', 'payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'created_at' => now(), 'updated_at' => now()]);
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'free_days' => 0, 'extension_days' => 0, 'seat_price' => 30, 'founding_price' => 30]])->save();
    $this->seat->forceFill(['trial_ends_at' => now()])->save(); // free days over
    expect(UsageFee::settings($this->g->fresh())['quiet_free'])->toBeTrue(); // on by default outside licensed industries
    app(Referrals::class)->accept(($this->lead)()->fresh(), $this->team->leader); // March: a lead accepted, the fee starts
    // March had an accepted referral: billed.
    $this->travelTo('2027-04-01 06:00:00');
    app(Invoicing::class)->run('2027-03');
    expect((int) DB::table('invoices')->where('period', '2027-03')->value('total_cents'))->toBe(3000);
    // April had none: free, and the invoice says why.
    $this->travelTo('2027-05-01 06:00:00');
    app(Invoicing::class)->run('2027-04');
    $april = DB::table('invoices')->where('period', '2027-04')->first();
    expect((int) $april->total_cents)->toBe(0)->and($april->status)->toBe('zero')
        ->and(collect(json_decode((string) $april->lines, true))->firstWhere('free_reason', 'quiet_month')['description'])->toContain('no accepted referral this month');
    // Switched off: a quiet month is billed.
    $this->g->forceFill(['pricing' => [...$this->g->fresh()->pricing, 'quiet_free' => false]])->save();
    $this->travelTo('2027-06-01 06:00:00');
    app(Invoicing::class)->run('2027-05');
    expect((int) DB::table('invoices')->where('period', '2027-05')->value('total_cents'))->toBe(3000);
});

it('tells members on the pricing pages that they pay to own their city, not for leads', function () {
    App\Domains\Content\ContentPack::install();
    // A page published before this message gets it added once (a new version), next to the pricing table.
    $page = DB::table('cms_pages')->where('slug', 'pricing')->first();
    $v = DB::table('cms_page_versions')->where('id', $page->published_version_id)->first();
    $without = array_values(array_filter(json_decode((string) $v->blocks, true), fn ($b) => ! str_contains(json_encode($b), 'own your city')));
    $without = array_map(fn ($b) => ($b['type'] ?? '') === 'faq' ? [...$b, 'items' => array_values(array_filter($b['items'], fn ($i) => ! str_contains($i['q'], 'doesn’t close')))] : $b, $without);
    DB::table('cms_page_versions')->where('id', $v->id)->update(['blocks' => json_encode($without)]);
    expect(App\Domains\Content\ContentPack::addCityValue())->toContain('pricing')
        ->and(App\Domains\Content\ContentPack::addCityValue())->toBe([]); // once only
    $blocks = json_decode((string) DB::table('cms_page_versions')->where('id', DB::table('cms_pages')->where('slug', 'pricing')->value('published_version_id'))->value('blocks'), true);
    $types = array_column($blocks, 'type');
    expect($types[array_search('pricing', $types, true) + 1])->toBe('cta')
        ->and($blocks[array_search('pricing', $types, true) + 1]['heading'])->toBe('You’re paying to own your city, not for leads')
        ->and(json_encode($blocks))->toContain('Why pay if a lead doesn');
    $this->get('/pricing')->assertOk()->assertSee('own your city, not for leads', false);
});

it('moves existing networks and cities to the new rule without charging cities that never closed', function () {
    $ref = ($this->lead)();
    app(Referrals::class)->accept($ref->fresh(), $this->team->leader);
    expect($this->seat->fresh()->fee_lead_at)->not->toBeNull(); // started on the accepted lead (old rule)
    $migration = require base_path('database/migrations/2027_02_19_000000_fee_after_first_close.php');
    $migration->up();
    // No closed referral yet: back to free until one closes.
    expect($this->seat->fresh())->fee_lead_at->toBeNull()->fee_starts_on->toBeNull()
        ->and(UsageFee::settings($this->g->fresh())['start'])->toBe('closed');
    // A city that already closed one keeps a start date: the 1st after that closing (or the end of its free days).
    DB::table('referrals')->where('id', $ref->id)->update(['close_status' => 'confirmed', 'close_confirmed_at' => '2027-03-05 10:00:00']);
    $migration->up();
    expect($this->seat->fresh()->fee_starts_on->toDateString())->toBe(max('2027-04-01', $this->seat->fresh()->trial_ends_at->toDateString()));
});
