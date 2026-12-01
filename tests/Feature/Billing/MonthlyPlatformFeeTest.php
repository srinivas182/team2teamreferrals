<?php

use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Seat;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Referrals\SharingReward;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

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
    $this->travelTo('2027-03-01 08:00:00');
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'free_join' => false, 'small_group_teams' => 0]])->save(); // paid; the defaults otherwise: $49, 60 free days, 1 in 60 days, every 20 days
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
    $this->team = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Hurricane Sun']);
    $this->other = Team::forLeader(User::factory()->create());
    app(Seats::class)->approve(app(Seats::class)->apply($this->g, $this->team, $this->cities[1], 'L', null), null);
    $this->seat = Seat::query()->where('primary_team_id', $this->team->id)->firstOrFail();
    $this->send = fn (string $when) => DB::table('referrals')->insert(['ulid' => strtolower((string) Str::ulid()), 'group_id' => $this->g->id, 'seat_id' => $this->seat->id,
        'sender_team_id' => $this->team->id, 'sender_user_id' => $this->team->leader_id, 'receiver_team_id' => $this->other->id, 'routed_to' => 'holder', 'status' => 'accepted',
        'client_name' => 'C', 'answers' => '{}', 'consent_at' => $when, 'consent_method' => 'sender_attested', 'consent_text' => 'x', 'respond_by' => $when,
        'accepted_at' => $when, 'first_contact_at' => $when, 'created_at' => $when, 'updated_at' => $when]);
    $this->titles = fn () => Notification::sent($this->team->leader, InAppNotification::class)->map(fn ($n) => $n->title)->filter(fn ($t) => str_contains($t, 'platform fee'))->values()->all();
    $this->remind = fn (string $day) => tap($this->travelTo($day.' 09:15:00'), fn () => Artisan::call('t2t:billing:fee-reminders'));
});

it('gives a new team 60 free days and says what keeps the fee at $0', function () {
    expect($this->seat->trial_ends_at->toDateString())->toBe('2027-04-30');
    $st = SharingReward::seatStatus($this->seat->fresh());
    expect($st)->toMatchArray(['feeFree' => true, 'reason' => 'free_days', 'until' => 'Apr 29, 2027', 'fee' => 49, 'needed' => 1, 'windowDays' => 60]);
    // A referral on day 10 covers 60 days from then, past the free days.
    ($this->send)('2027-03-11 10:00:00');
    $this->travelTo('2027-03-12 08:00:00');
    expect(SharingReward::seatStatus($this->seat->fresh()))->toMatchArray(['feeFree' => true, 'reason' => 'referrals', 'until' => 'May 9, 2027', 'sent' => 1, 'needed' => 0]);
    $this->travelTo('2027-05-10 08:00:00');
    expect(SharingReward::seatStatus($this->seat->fresh()))->toMatchArray(['feeFree' => false, 'reason' => 'paying', 'until' => null]);
});

it('reminds the team every 20 days, 7 days before the fee would start, and once when it starts', function () {
    ($this->remind)('2027-03-20');
    expect(($this->titles)())->toBe([]);
    ($this->remind)('2027-03-21'); // 20 days since the team took the seat
    ($this->remind)('2027-03-21'); // a rerun sends nothing twice
    expect(($this->titles)())->toBe(['Referral update for Solar Installers Network: no platform fee until Apr 29, 2027']);
    Notification::assertSentTo($this->team->leader, InAppNotification::class, fn ($n) => str_contains($n->body, 'Send 1 qualified referral by Apr 29, 2027 to keep paying $0.'));
    ($this->remind)('2027-04-10'); // day 40
    ($this->remind)('2027-04-22'); // 7 days before the last free day
    expect(array_slice(($this->titles)(), 1))->toBe(['Referral update for Solar Installers Network: no platform fee until Apr 29, 2027', '7 days left to keep your platform fee at $0 in Solar Installers Network']);
    ($this->remind)('2027-04-30'); // free days over, nothing sent
    ($this->remind)('2027-05-01');
    expect(array_slice(($this->titles)(), 3))->toBe(['Your platform fee in Solar Installers Network has started']);
    Notification::assertSentTo($this->team->leader, InAppNotification::class, fn ($n) => str_contains($n->body, 'the $49 a month platform fee applies from today'));
    // Sending stops the fee; the count starts again from that referral.
    ($this->send)('2027-05-03 10:00:00');
    ($this->remind)('2027-05-04');
    expect(SharingReward::seatStatus($this->seat->fresh())['reason'])->toBe('referrals');
    ($this->remind)('2027-05-23'); // 20 days after the referral
    expect(last(($this->titles)()))->toBe('Referral update for Solar Installers Network: no platform fee until Jul 1, 2027');
    expect(DB::table('fee_reminders')->where('seat_id', $this->seat->id)->count())->toBe(5);
});

it('uses each group’s own reminder interval, and stays quiet for small groups, yearly plans and paused teams', function () {
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'reminder_days' => 10]])->save();
    ($this->remind)('2027-03-11');
    expect(($this->titles)())->toHaveCount(1);
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'small_group_teams' => 5]])->save();
    expect(SharingReward::seatStatus($this->seat->fresh())['reason'])->toBe('small_group');
    ($this->remind)('2027-03-21');
    expect(($this->titles)())->toHaveCount(1);
    $this->g->forceFill(['pricing' => [...$this->g->pricing, 'small_group_teams' => 0]])->save();
    $this->seat->forceFill(['billing_cycle' => 'annual'])->save();
    expect(SharingReward::seatStatus($this->seat->fresh())['reason'])->toBe('annual');
    ($this->remind)('2027-03-31');
    expect(($this->titles)())->toHaveCount(1);
});

it('lets a super admin set the fee, free days, minimum, look-back and reminder days per group', function () {
    $admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $admin->assignRole(Permissions::SUPER_ADMIN);
    $values = ['seat_price' => 97, 'founding_price' => 97, 'free_days' => 30, 'window_days' => 45, 'min_referrals' => 2, 'reminder_days' => 15, 'small_group_teams' => 3,
        'sharing_reward' => true, 'annual_months_free' => 2, 'discounts' => ['2' => 0, '5' => 0, '20' => 0]];
    $this->actingAs($admin)->put('/admin/groups/solar-installers-network/pricing', ['when' => 'now', 'values' => [...$values, 'window_days' => 3]])->assertSessionHasErrors('window_days');
    $this->put('/admin/groups/solar-installers-network/pricing', ['when' => 'now', 'values' => $values])->assertSessionHas('status', 'group-saved');
    expect(SharingReward::settings($this->g->fresh()))->toBe(['free_join' => false, 'fee' => 97, 'free_days' => 30, 'window_days' => 45, 'min_referrals' => 2, 'reminder_days' => 15, 'small_group_teams' => 3])
        ->and(SharingReward::text($this->g->fresh()))->toBe('No platform fee while you share: send at least 2 referrals in any 45 days that the other team accepts and contacts, and you pay nothing. Otherwise the platform fee is $97 a month, charged only for the days you weren’t covered.');
    $this->get('/admin/groups/solar-installers-network')->assertInertia(fn ($p) => $p->where('group.pricing.min_referrals', 2)->missing('group.pricing.trial_months'));
    // A new team in the group gets the group's free days.
    $t = Team::forLeader(User::factory()->create());
    app(Seats::class)->approve(app(Seats::class)->apply($this->g->fresh(), $t, $this->cities[2], 'L', null), null);
    expect(Seat::query()->where('primary_team_id', $t->id)->firstOrFail()->trial_ends_at->toDateString())->toBe('2027-03-31');
});

it('reads an older monthly trial as 30 days a month', function () {
    $this->g->forceFill(['pricing' => ['seat_price' => 25, 'trial_months' => 2]])->save();
    expect(SharingReward::settings($this->g->fresh()))->toBe(['free_join' => false, 'fee' => 25, 'free_days' => 60, 'window_days' => 60, 'min_referrals' => 1, 'reminder_days' => 20, 'small_group_teams' => 5]);
});

it('never waives the fee for sending in Tier B, but still gives free days and the small-group rule', function () {
    $mortgage = Group::query()->whereHas('industry', fn ($q) => $q->where('slug', 'mortgage'))->firstOrFail();
    expect(SharingReward::on($mortgage))->toBeFalse()->and(SharingReward::smallGroup($mortgage))->toBeTrue();
});

it('shows each seat’s fee status on the dashboard and the Billing page', function () {
    $this->actingAs($this->team->leader)->get('/app')->assertInertia(fn ($p) => $p->where('sharing.0.reason', 'free_days')->where('sharing.0.until', 'Apr 29, 2027')->where('sharing.0.fee', 49));
    $this->get('/app/billing')->assertInertia(fn ($p) => $p->where('accounts.0.seats.0.price', 49)->where('accounts.0.seats.0.fee.reason', 'free_days')->where('accounts.0.seats.0.fee.feeFree', true));
});
