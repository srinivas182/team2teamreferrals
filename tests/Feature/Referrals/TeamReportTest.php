<?php

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Referrals\Closing;
use App\Domains\Referrals\Dashboard\Period;
use App\Domains\Referrals\Dashboard\TeamReport;
use App\Domains\Referrals\Pipeline;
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
    $this->g = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $cities = City::where('is_enabled', true)->orderBy('id')->get();
    $sv = app(Seats::class);
    $mk = function (int $c, string $name) use ($sv, $cities) {
        $t = tap(Team::forLeader(User::factory()->create()))->update(['name' => $name]);
        $sv->approve($sv->apply($this->g, $t, $cities[$c], 'L', null), null);
        DB::table('team_licenses')->insert(['team_id' => $t->id, 'industry_id' => $this->g->industry_id, 'state_id' => DB::table('states')->value('id'), 'number' => 'L'.$t->id, 'status' => 'verified', 'created_at' => now(), 'updated_at' => now()]);

        return $t;
    };
    [$this->a, $this->b, $this->c] = [$mk(2, 'Lone Star Solar'), $mk(1, 'Hurricane Sun'), $mk(3, 'Quiet Panels')];
    $this->owner = User::factory()->create();
    $this->g->owners()->attach($this->owner->id);
    $ans = collect(app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'])
        ->mapWithKeys(fn ($f) => [$f['key'] => match ($f['type']) {
            'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
        }])->all();
    $refs = collect(range(1, 4))->map(fn ($i) => app(Referrals::class)->send($this->a->leader, $this->g, $cities[1], [...$ans, 'client_name' => "Maria Lopez{$i}", 'client_phone' => '+14355550'.(170 + $i)], true, null, true)['referral']);
    foreach ($refs->take(3) as $r) {
        app(Referrals::class)->accept($r->fresh(), $this->b->leader);
    }
    // One closed (confirmed), one lost, one still open; the fourth is marked not a real client and isn't counted.
    app(Pipeline::class)->move($refs[0]->fresh(), $this->b->leader, 'won', null, ['closing_date' => now()->toDateString(), 'closing_value' => 20000, 'earnings' => 2000]);
    app(Closing::class)->confirm($refs[0]->fresh(), $this->a->leader);
    app(Pipeline::class)->move($refs[1]->fresh(), $this->b->leader, 'lost', null, ['lost_reason' => 'Chose another installer']);
    DB::table('referrals')->where('id', $refs[3]->id)->update(['invalid_at' => now()]);
    $this->base = '/app/group/solar-installers-network/team-report';
});

it('counts sent and received per team, with closure rate over finished referrals', function () {
    $rows = collect(TeamReport::rows($this->g, Period::from('this_month')))->keyBy('team');
    expect($rows['Lone Star Solar'])->toMatchArray(['sent' => 3, 'sentClosed' => 1, 'sentOpen' => 1, 'sentRate' => 50, 'received' => 0, 'receivedRate' => null, 'cities' => 1, 'active' => true])
        ->and($rows['Hurricane Sun'])->toMatchArray(['sent' => 0, 'received' => 3, 'receivedClosed' => 1, 'receivedOpen' => 1, 'receivedRate' => 50])
        ->and($rows['Quiet Panels'])->toMatchArray(['sent' => 0, 'received' => 0, 'sentRate' => null])
        ->and(array_column(TeamReport::rows($this->g, Period::from('this_month')), 'team')[0])->toBe('Lone Star Solar');
    // Custom dates before anything happened: every team still listed, all zero.
    $old = TeamReport::rows($this->g, Period::from('custom', '2020-01-01', '2020-01-31'));
    expect(array_sum(array_column($old, 'sent')) + array_sum(array_column($old, 'received')))->toBe(0);
});

it('shows owners every team with search, filters, PDF and CSV', function () {
    $this->actingAs($this->owner)->get($this->base)->assertInertia(fn ($p) => $p->component('app/group/TeamReport')->where('all', true)->has('rows', 3)
        ->where('summary.sent', 3)->where('summary.noSent', 2));
    $this->get($this->base.'?filter=no_sent')->assertInertia(fn ($p) => $p->has('rows', 2));
    $this->get($this->base.'?filter=top_received')->assertInertia(fn ($p) => $p->where('rows.0.team', 'Hurricane Sun'));
    $this->get($this->base.'?q=hurricane')->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.team', 'Hurricane Sun'));
    $this->get($this->base.'?preset=custom&from=2020-01-01&to=2020-01-31')->assertInertia(fn ($p) => $p->where('period.preset', 'custom')->where('summary.sent', 0));
    $pdf = $this->get($this->base.'/export.pdf?filter=all');
    $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');
    $csv = $this->get($this->base.'/export.csv')->streamedContent();
    expect($csv)->toContain('Lone Star Solar')->toContain('Hurricane Sun')->not->toContain('Lopez');
    // The owner's menu shortcut lands here.
    $this->get('/app/owner/team-report')->assertRedirect($this->base);
});

it('shows a team only its own row and rank, and nothing to outsiders', function () {
    $this->actingAs($this->b->leader)->get($this->base)->assertInertia(fn ($p) => $p->where('all', false)->has('rows', 0)->where('summary', null)
        ->where('place.row.team', 'Hurricane Sun')->where('place.row.received', 3)->where('place.rank', null)->where('place.of', 3));
    $this->post('/logout');
    $this->actingAs($this->a->leader)->get($this->base)->assertInertia(fn ($p) => $p->where('place.rank', 1));
    expect($this->get($this->base.'/export.csv')->streamedContent())->toContain('Lone Star Solar')->not->toContain('Hurricane Sun');
    $this->get($this->base.'/export.pdf')->assertOk();
    $this->get('/app/performance')->assertInertia(fn ($p) => $p->where('networks.0.slug', 'solar-installers-network')->where('networks.0.rank', 1));
    $this->post('/logout');
    $this->actingAs(User::factory()->create())->get($this->base)->assertForbidden();
});
