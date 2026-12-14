<?php

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Referrals\Closing;
use App\Domains\Referrals\Pipeline;
use App\Domains\Referrals\ReferralHabits;
use App\Domains\Referrals\Referrals;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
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
    config(['mail.inbound.domain' => 'in.example.com']);
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
    $s = app(Seats::class);
    $this->a = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Red Rock Solar']);
    $this->b = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Hurricane Sun']);
    $s->approve($s->apply($this->g, $this->a, $this->cities[0], 'L', null), null);
    $s->approve($s->apply($this->g, $this->b, $this->cities[1], 'L', null), null);
    $this->ans = [];
    foreach (app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'] as $f) {
        $this->ans[$f['key']] = match ($f['type']) {
            'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
        };
    }
    $this->n = 0;
    $this->deal = function (bool $won = false) {
        $this->n++;
        $r = app(Referrals::class)->send($this->a->leader, $this->g->fresh(), $this->cities[1], [...$this->ans, 'client_name' => "Client {$this->n}", 'client_phone' => '+143555504'.str_pad((string) $this->n, 2, '0', STR_PAD_LEFT)], true, null, true)['referral'];
        app(Referrals::class)->accept($r->fresh(), $this->b->leader);
        if ($won) {
            app(Pipeline::class)->move($r->fresh(), $this->b->leader, 'won', null, ['closing_date' => now()->toDateString(), 'closing_value' => 100000, 'earnings' => 5000]);
            app(Closing::class)->confirm($r->fresh(), $this->a->leader);
        }

        return $r->fresh();
    };
});

it('shows a team what it has sent and earned, its place this month, and its refer-by-email address', function () {
    ($this->deal)();
    ($this->deal)(true);
    $card = ReferralHabits::card($this->a, $this->a->leader);
    expect($card['sentThisMonth'])->toBe(2)->and($card['sentAllTime'])->toBe(2)->and($card['acceptedAllTime'])->toBe(2)
        ->and($card['rank'])->toBe(['group' => $this->g->name, 'place' => 1, 'of' => 2])
        ->and($card['forward'])->toStartWith('intake+'.$this->a->leader->id.'.')->and($card['showFees'])->toBeTrue();
    $fee = DB::table('referral_fees')->where('payee_team_id', $this->a->id)->first();
    if ($fee !== null) {
        expect($card['feesExpected'] + $card['feesReceived'])->toBe((int) $fee->amount_cents);
    }
    // On the dashboard once the team holds a seat; the earnings page has the calculator's default fee.
    $this->actingAs($this->a->leader)->get('/app')->assertInertia(fn ($p) => $p->where('habits.sentAllTime', 2)->where('habits.rank.place', 1));
    $this->get('/app/earnings')->assertInertia(fn ($p) => $p->has('defaultFee'));
    // The receiving team hasn't sent anything: no place on the board yet.
    expect(ReferralHabits::card($this->b, $this->b->leader)['rank'])->toBeNull();
    // A member without a seat sees no card.
    $new = User::factory()->create();
    Team::forLeader($new);
    $this->actingAs($new)->get('/app')->assertInertia(fn ($p) => $p->where('habits', null));
});

it('shows this month’s board live, next to last month’s and all time', function () {
    ($this->deal)();
    $this->actingAs($this->a->leader)->get('/app/leaderboards?scope=network&period=month')->assertInertia(fn ($p) => $p->where('rows.0.name', 'Red Rock Solar')->where('rows.0.sent', 1));
});

it('asks every member once a month who they know, with last month’s count and their forwarding address', function () {
    $this->travelTo(now()->startOfMonth()->addDays(10));
    ($this->deal)();
    $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDays(2)->setTime(15, 10));
    Artisan::call('t2t:referrals:ask');
    Notification::assertSentTo($this->a->leader, InAppNotification::class, fn ($n) => $n->type === 'referral.ask' && str_contains($n->title, 'Who do you know who needs an installer?')
        && str_contains($n->body, 'Your team sent 1 ') && str_contains($n->body, 'intake+'.$this->a->leader->id) && str_ends_with((string) $n->url, '/app/send'));
    Notification::assertSentTo($this->b->leader, InAppNotification::class, fn ($n) => $n->type === 'referral.ask' && str_contains($n->body, 'Your team sent 0 '));
    // Members can turn it off like any other notification.
    expect(App\Domains\Messaging\NotificationCatalogue::TYPES['referral.ask']['locked'])->toBeFalse();
});
