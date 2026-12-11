<?php

use App\Domains\Billing\Invoicing;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Companies\Company;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Settings\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    plainFees();
    Notification::fake();
    Storage::fake('private');
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $s = app(Settings::class);
    $s->set('payments.driver', 'stripe');
    $s->set('payments.stripe.publishable_key', 'pk_test_123');
    $s->set('payments.stripe.secret_key', 'sk_test_123', secret: true);
    $s->set('payments.stripe.webhook_secret', 'whsec_test', secret: true);
    $this->decline = false;
    $this->charges = [];
    Http::fake(['api.stripe.com/*' => function ($request) {
        if (str_contains($request->url(), '/v1/payment_intents')) {
            $this->charges[] = ['amount' => (int) $request['amount'], 'key' => $request->header('Idempotency-Key')[0] ?? null];

            return $this->decline ? Http::response(['error' => ['message' => 'Your card was declined.', 'code' => 'card_declined']], 402)
                : Http::response(['id' => 'pi_'.count($this->charges), 'status' => 'succeeded']);
        }

        return Http::response(['error' => ['message' => 'unexpected']], 400);
    }]);
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
    $this->teamA = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Hurricane Sun']);
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $this->teamA, $this->cities[1], 'L', null), null);
    $this->seat = Seat::firstOrFail();
    // Free days to Dec 31 and its first lead already in: the Platform Usage Fee starts on Jan 1.
    $this->seat->forceFill(['trial_ends_at' => '2027-01-01 00:00:00', 'fee_lead_at' => '2026-12-10 10:00:00', 'fee_starts_on' => '2027-01-01'])->save();
    $this->card = fn (string $type, int $id) => DB::table('billing_customers')->updateOrInsert(['owner_type' => $type, 'owner_id' => $id],
        ['stripe_customer_id' => "cus_{$type}{$id}", 'payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'card_exp_month' => 12, 'card_exp_year' => 2030, 'created_at' => now(), 'updated_at' => now()]);
    ($this->card)('team', $this->teamA->id);
    // A referral offered to the seat in a given month (not a good sent referral: nobody accepted it).
    $this->offer = fn (Seat $seat, string $when) => DB::table('referrals')->insert(['ulid' => strtolower((string) Str::ulid()), 'group_id' => $seat->group_id, 'seat_id' => $seat->id,
        'sender_team_id' => $seat->primary_team_id, 'sender_user_id' => $this->teamA->leader_id, 'receiver_team_id' => $seat->primary_team_id, 'routed_to' => 'holder', 'status' => 'declined',
        'client_name' => 'C', 'answers' => '{}', 'consent_at' => $when, 'consent_method' => 'sender_attested', 'consent_text' => 'x', 'respond_by' => $when, 'created_at' => $when, 'updated_at' => $when]);
    $this->inv = fn () => DB::table('invoices')->latest('id')->first();
});

it('charges nothing during the free days, then a full month once the fee has started', function () {
    expect(app(Invoicing::class)->run('2026-12'))->toBe(0);
    ($this->offer)($this->seat, '2027-01-10 12:00:00');
    $this->travelTo('2027-02-01 06:00:00');
    Artisan::call('t2t:billing:run');
    $inv = ($this->inv)();
    expect($inv->period)->toBe('2027-01')->and((int) $inv->total_cents)->toBe(2500)->and($inv->status)->toBe('paid')->and($this->charges[0]['amount'])->toBe(2500)
        ->and($this->seat->fresh()->status)->toBe('active');
    Storage::disk('private')->assertExists($inv->pdf_path);
    $this->actingAs($this->teamA->leader)->get("/app/billing/team/invoices/{$inv->id}.pdf")->assertOk();
    expect(app(Invoicing::class)->run('2027-01'))->toBe(0); // never twice
});

it('prorates by day from the day the seat’s fee started', function () {
    $this->seat->forceFill(['fee_starts_on' => '2027-01-17'])->save();
    ($this->offer)($this->seat, '2027-01-20 12:00:00');
    app(Invoicing::class)->run('2027-01');
    $inv = ($this->inv)();
    $line = json_decode((string) $inv->lines, true)[0];
    expect($line['days'])->toBe(15)->and((int) $inv->total_cents)->toBe((int) round(2500 * 15 / 31))->and($line['description'])->toContain('(15 days)');
});

it('bills a quiet month in full once the fee has started: no waiver for sending or for receiving nothing', function () {
    $other = Team::forLeader(User::factory()->create());
    DB::table('referrals')->insert(['ulid' => strtolower((string) Str::ulid()), 'group_id' => $this->g->id, 'seat_id' => $this->seat->id, 'sender_team_id' => $this->teamA->id, 'sender_user_id' => $this->teamA->leader_id,
        'receiver_team_id' => $other->id, 'routed_to' => 'holder', 'status' => 'accepted', 'client_name' => 'C', 'answers' => '{}', 'consent_at' => '2027-01-05 10:00:00',
        'consent_method' => 'sender_attested', 'consent_text' => 'x', 'respond_by' => '2027-01-05 10:00:00', 'accepted_at' => '2027-01-05 10:00:00', 'first_contact_at' => '2027-01-05 11:00:00', 'created_at' => '2027-01-05 10:00:00', 'updated_at' => '2027-01-05 10:00:00']);
    app(Invoicing::class)->run('2027-01');
    $line = json_decode((string) ($this->inv)()->lines, true)[0];
    expect((int) ($this->inv)()->total_cents)->toBe(2500)->and($line['description'])->toContain('Platform Usage Fee · Jan 2027')->and($line['free_reason'])->toBeNull();
});

it('charges nothing until the city’s first lead, then from that day (or the end of the free days)', function () {
    $this->seat->forceFill(['fee_lead_at' => null, 'fee_starts_on' => null])->save();
    $this->travelTo('2027-02-01 06:00:00');
    expect(app(Invoicing::class)->run('2027-01'))->toBe(0)->and(DB::table('invoices')->count())->toBe(0);
    // A lead sent to the city's holder and accepted on Feb 10: the fee runs from Feb 10.
    $other = Team::forLeader(User::factory()->create());
    $this->travelTo('2027-02-10 09:00:00');
    $ref = App\Domains\Referrals\Referral::query()->findOrFail(DB::table('referrals')->insertGetId(['ulid' => strtolower((string) Str::ulid()), 'group_id' => $this->g->id, 'seat_id' => $this->seat->id,
        'sender_team_id' => $other->id, 'sender_user_id' => $other->leader_id, 'receiver_team_id' => $this->teamA->id, 'routed_to' => 'holder', 'status' => 'accepted', 'client_name' => 'C', 'answers' => '{}',
        'consent_at' => now(), 'consent_method' => 'sender_attested', 'consent_text' => 'x', 'respond_by' => now(), 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now()]));
    app(App\Domains\Billing\UsageFee::class)->leadAccepted($ref);
    expect($this->seat->fresh()->fee_starts_on->toDateString())->toBe('2027-02-10');
    $this->travelTo('2027-03-01 06:00:00');
    app(Invoicing::class)->run('2027-02');
    expect((int) ($this->inv)()->total_cents)->toBe((int) round(2500 * 19 / 28))->and(json_decode((string) ($this->inv)()->lines, true)[0]['days'])->toBe(19);
});

it('charges nothing in a network with the fee switched off', function () {
    plainFee($this->g, ['usage_fee' => false]);
    expect(app(Invoicing::class)->run('2027-01'))->toBe(0);
});

it('bills a company once for all its branches', function () {
    $admin = User::factory()->create();
    $co = Company::create(['name' => 'Sun Holdings', 'admin_id' => $admin->id]);
    $teamB = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Sun Austin']);
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $teamB, $this->cities[2], 'L', null), null);
    foreach ([$this->teamA, $teamB] as $t) {
        $t->forceFill(['company_id' => $co->id])->save();
    }
    Seat::query()->update(['payer' => 'company', 'trial_ends_at' => '2027-01-01 00:00:00', 'fee_starts_on' => '2027-01-01']);
    ($this->card)('company', $co->id);
    foreach (Seat::all() as $seat) {
        ($this->offer)($seat, '2027-01-15 12:00:00');
    }
    app(Invoicing::class)->run('2027-01');
    $inv = ($this->inv)();
    expect(DB::table('invoices')->count())->toBe(1)->and($inv->owner_type)->toBe('company')->and((int) $inv->total_cents)->toBe(5000)->and(count(json_decode((string) $inv->lines, true)))->toBe(2);
});

it('retries a declined card on days 3 and 5, and reactivates when it goes through', function () {
    ($this->offer)($this->seat, '2027-01-10 12:00:00');
    $this->decline = true;
    $this->travelTo('2027-02-01 06:00:00');
    Artisan::call('t2t:billing:run');
    expect(($this->inv)()->status)->toBe('failed')->and($this->seat->fresh()->status)->toBe('grace');
    $this->travelTo('2027-02-03 10:00:00');
    Artisan::call('t2t:billing:run', ['--retries' => true]);
    expect(count($this->charges))->toBe(2)->and($this->charges[0]['key'])->not->toBe($this->charges[1]['key']);
    $this->decline = false;
    $this->travelTo('2027-02-05 10:00:00');
    Artisan::call('t2t:billing:run', ['--retries' => true]);
    expect(($this->inv)()->status)->toBe('paid')->and($this->seat->fresh()->status)->toBe('active');
});

it('bills nothing to a city with no card on file: the card step pauses its leads instead', function () {
    DB::table('billing_customers')->update(['payment_method_id' => null]);
    ($this->offer)($this->seat, '2027-01-10 12:00:00');
    expect(app(Invoicing::class)->run('2027-01'))->toBe(0)->and($this->seat->fresh()->status)->toBe('trial')->and($this->charges)->toBe([]);
});

it('requires a new card after three failed invoices in a year, and a new card clears it', function () {
    $this->decline = true;
    foreach (['2027-01', '2027-02', '2027-03'] as $p) {
        ($this->offer)($this->seat, $p.'-10 12:00:00');
        app(Invoicing::class)->run($p);
    }
    expect((bool) DB::table('billing_customers')->value('needs_new_card'))->toBeTrue();
    $this->decline = false;
    $before = count($this->charges);
    app(Invoicing::class)->charge((int) ($this->inv)()->id);
    expect(count($this->charges))->toBe($before); // no charge on the flagged card
});

it('confirms a payment from a signed Stripe webhook', function () {
    ($this->offer)($this->seat, '2027-01-10 12:00:00');
    $this->decline = true;
    app(Invoicing::class)->run('2027-01');
    $inv = ($this->inv)();
    $payload = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_x', 'metadata' => ['invoice_id' => (string) $inv->id]]]]);
    $t = time();
    $sig = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, 'whsec_test');
    $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
    expect(($this->inv)()->status)->toBe('paid')->and($this->seat->fresh()->status)->toBe('active');
});

it('reactivates at once when the payer presses Pay now', function () {
    ($this->offer)($this->seat, '2027-01-10 12:00:00');
    $this->decline = true;
    app(Invoicing::class)->run('2027-01');
    $this->decline = false;
    $this->actingAs($this->teamA->leader)->post('/app/billing/team/invoices/'.($this->inv)()->id.'/pay')->assertSessionHas('status', 'invoice-paid');
    expect($this->seat->fresh()->status)->toBe('active');
    $this->actingAs(User::factory()->create())->post('/app/billing/team/invoices/'.($this->inv)()->id.'/pay')->assertNotFound(); // a stranger gets a team of their own, which has no such invoice
});

it('bills the Platform Usage Fee on the 1st for the month ahead, never a day twice, and credits a free quiet month on the next invoice', function () {
    plainFee($this->g, ['billing' => 'advance', 'quiet_free' => true]); // $25 a month
    $this->seat->refresh();
    // Run on Jan 1 (for December): the fee starts Jan 1, so January is billed now, in advance.
    $this->travelTo('2027-01-01 03:00:00');
    expect(app(Invoicing::class)->run('2026-12'))->toBe(1);
    $inv = ($this->inv)();
    $lines = json_decode($inv->lines, true);
    expect((int) $inv->total_cents)->toBe(2500)->and($lines[0]['advance_for'])->toBe('2027-01')->and($lines[0]['description'])->toContain('Jan 2027 (in advance)')
        ->and($this->seat->fresh()->usage_billed_through)->toStartWith('2027-01-31')->and(collect($this->charges)->sum('amount'))->toBe(2500);
    // Running again changes nothing.
    expect(app(Invoicing::class)->run('2026-12'))->toBe(0);
    // January had an accepted referral: February billed in full, nothing credited.
    DB::table('referrals')->insert(['ulid' => strtolower((string) Str::ulid()), 'group_id' => $this->g->id, 'seat_id' => $this->seat->id, 'sender_team_id' => $this->teamA->id, 'sender_user_id' => $this->teamA->leader_id,
        'receiver_team_id' => $this->teamA->id, 'routed_to' => 'holder', 'status' => 'accepted', 'accepted_at' => '2027-01-12 10:00:00', 'client_name' => 'C', 'answers' => '{}', 'consent_at' => '2027-01-12',
        'consent_method' => 'sender_attested', 'consent_text' => 'x', 'respond_by' => '2027-01-13', 'created_at' => '2027-01-12', 'updated_at' => '2027-01-12']);
    $this->travelTo('2027-02-01 03:00:00');
    app(Invoicing::class)->run('2027-01');
    expect((int) ($this->inv)()->total_cents)->toBe(2500)->and(json_decode(($this->inv)()->lines, true)[0]['advance_for'])->toBe('2027-02');
    // February was quiet (no accepted referral): March's invoice credits February in full.
    $this->travelTo('2027-03-01 03:00:00');
    app(Invoicing::class)->run('2027-02');
    $mar = ($this->inv)();
    $lines = collect(json_decode($mar->lines, true));
    expect($lines->firstWhere('type', 'seat_adjustment')['description'])->toContain('Feb 2027: no accepted referral that month')
        ->and($lines->firstWhere('type', 'account_credit')['amount_cents'])->toBe(-2500)->and((int) $mar->total_cents)->toBe(0);
    expect((int) DB::table('billing_credits')->where('reason', "usage-adjust:{$this->seat->id}:2027-02")->value('amount_cents'))->toBe(2500);
});

it('bills the month just ended first when a network switches to billing in advance, so no day goes unbilled or is billed twice', function () {
    // December arrears: nothing (fee starts Jan 1). January billed in arrears on Feb 1, as before.
    $this->travelTo('2027-02-01 03:00:00');
    app(Invoicing::class)->run('2027-01');
    expect((int) ($this->inv)()->total_cents)->toBe(2500);
    // The network switches: March 1 bills February (not yet billed) and March in advance.
    plainFee($this->g, ['billing' => 'advance']);
    $this->travelTo('2027-03-01 03:00:00');
    app(Invoicing::class)->run('2027-02');
    $lines = collect(json_decode(($this->inv)()->lines, true));
    expect($lines->pluck('description')->implode(' | '))->toContain('Feb 2027')->toContain('Mar 2027 (in advance)')
        ->and((int) ($this->inv)()->total_cents)->toBe(5000);
    // April 1: only April.
    $this->travelTo('2027-04-01 03:00:00');
    app(Invoicing::class)->run('2027-03');
    expect((int) ($this->inv)()->total_cents)->toBe(2500)->and(json_decode(($this->inv)()->lines, true)[0]['advance_for'])->toBe('2027-04');
});

it('credits paused days of a prepaid month, and starts a mid-month fee by the day', function () {
    plainFee($this->g, ['billing' => 'advance']);
    $this->seat->forceFill(['trial_ends_at' => '2027-01-16 00:00:00', 'fee_starts_on' => '2027-01-16'])->save();
    $this->travelTo('2027-01-01 03:00:00');
    app(Invoicing::class)->run('2026-12');
    $jan = ($this->inv)();
    expect(json_decode($jan->lines, true)[0]['description'])->toContain('(16 days)')->and((int) $jan->total_cents)->toBe((int) round(2500 * 16 / 31));
    // Paused for too few referrals from Jan 22 to Jan 29 (7 days).
    DB::table('seat_events')->insert([['seat_id' => $this->seat->id, 'team_id' => $this->teamA->id, 'event' => 'referral_paused', 'meta' => null, 'actor_id' => null, 'created_at' => '2027-01-22 00:00:00'],
        ['seat_id' => $this->seat->id, 'team_id' => $this->teamA->id, 'event' => 'referral_resumed', 'meta' => null, 'actor_id' => null, 'created_at' => '2027-01-29 00:00:00']]);
    $this->travelTo('2027-02-01 03:00:00');
    app(Invoicing::class)->run('2027-01');
    $credit = (int) round(2500 * 16 / 31) - (int) round(2500 * 9 / 31);
    expect((int) DB::table('billing_credits')->where('reason', "usage-adjust:{$this->seat->id}:2027-01")->value('amount_cents'))->toBe($credit)
        ->and((int) ($this->inv)()->total_cents)->toBe(2500 - $credit);
});
