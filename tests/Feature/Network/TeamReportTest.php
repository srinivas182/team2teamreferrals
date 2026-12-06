<?php

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Network\Teams\TeamReportMail;
use App\Domains\Referrals\Pipeline;
use App\Domains\Referrals\Referral;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
    $s = app(Seats::class);
    $mk = fn (string $n) => tap(Team::forLeader(User::factory()->create()))->update(['name' => $n]);
    $this->a = $mk('Sender Solar');
    $this->b = $mk('Holder Solar');
    $s->approve($s->apply($this->g, $this->a, $this->cities[0], 'L', null), null);
    $s->approve($s->apply($this->g, $this->b, $this->cities[1], 'L', null), null);
    $this->owner = User::factory()->create();
    $this->g->owners()->attach($this->owner->id);
    $this->n = 0;
    // Someone sends a referral to a city; optionally the receiving team's leader accepts it.
    $this->send = function (User $from, City $to, ?User $accepter = null): Referral {
        $n = ++$this->n;
        $form = app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'];
        $answers = [];
        foreach ($form as $f) {
            $answers[$f['key']] = match ($f['type']) {
                'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text',
            };
        }
        $this->actingAs($from)->post('/app/send', ['group' => 'solar-installers-network', 'city_id' => $to->id, 'consent' => true,
            'answers' => [...$answers, 'client_name' => "Tom Brennan{$n}", 'client_phone' => '+1435555010'.$n, 'client_email' => "tom{$n}@example.com"]])->assertSessionHasNoErrors();
        $r = Referral::query()->latest('id')->firstOrFail();
        if ($accepter !== null) {
            $this->actingAs($accepter)->post("/app/referrals/{$r->ulid}/accept")->assertSessionHas('status', 'referral-accepted');
        }

        return $r->fresh();
    };
    $join = function (Team $t, string $role, string $first): User {
        $u = User::factory()->create(['first_name' => $first]);
        DB::table('team_members')->insert(['team_id' => $t->id, 'user_id' => $u->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);

        return $u;
    };
    $this->assistant = $join($this->a, 'assistant', 'Asha');
    $this->member = $join($this->a, 'member', 'Milo');
});

it('shows the leader every referral out and in, network by network: who sent it, to whom, who has it and where it stands', function () {
    $won = ($this->send)($this->a->leader, $this->cities[1], $this->b->leader);  // out, accepted by Holder Solar
    $waiting = ($this->send)($this->assistant, $this->cities[1]);               // out, not accepted yet
    ($this->send)($this->b->leader, $this->cities[0]);                          // in, waiting for us
    $first = app(Pipeline::class)->stages($won)[0]['label'];
    $this->actingAs($this->a->leader)->get('/app/team/report')->assertOk()->assertInertia(fn ($p) => $p->component('app/TeamReport')
        ->where('report.kpis.out', 2)->where('report.kpis.outWaiting', 1)->where('report.kpis.in', 1)->where('report.kpis.inWaiting', 1)->where('report.kpis.networks', 1)
        ->where('report.networks.0.name', 'Solar Installers Network')->where('report.networks.0.out.open', 2)->where('report.networks.0.in.open', 1)
        ->where('report.networks.0.out.stages.0', ['label' => 'Waiting to accept', 'tone' => 'waiting', 'count' => 1])
        ->where('report.networks.0.out.stages.1', ['label' => $first, 'tone' => 's1', 'count' => 1])
        // Out: our person, the other team and its person. The viewer's own referrals read "You".
        ->where('report.networks.0.out.rows.0.client', 'Tom Brennan2')->where('report.networks.0.out.rows.0.ourPerson', $this->assistant->name)->where('report.networks.0.out.rows.0.otherTeam', 'Holder Solar')
        ->where('report.networks.0.out.rows.1.ourPerson', 'You')->where('report.networks.0.out.rows.1.otherPerson', $this->b->leader->name)->where('report.networks.0.out.rows.1.stage', $first)
        // In: the client stays short until we accept, like on the referral itself; nobody on our team has it yet.
        ->where('report.networks.0.in.rows.0.client', 'Tom B.')->where('report.networks.0.in.rows.0.otherTeam', 'Holder Solar')->where('report.networks.0.in.rows.0.ourPerson', null)
        ->where('report.changes.0.what', 'sent by '.App\Domains\Network\Teams\TeamReport::short($this->b->leader))->where('report.changes.0.tag', 'in'));
    expect($waiting->status)->toBe('sent');
});

it('follows stage moves, filters by team member and network, and lists what changed in the last day', function () {
    $r = ($this->send)($this->a->leader, $this->cities[1], $this->b->leader);
    ($this->send)($this->assistant, $this->cities[1]);
    $stages = app(Pipeline::class)->stages($r);
    $next = $stages[1];
    app(Pipeline::class)->move($r, $this->b->leader, $next['key'], 'Called them');
    $this->actingAs($this->a->leader)->get('/app/team/report?member='.$this->assistant->ulid)->assertInertia(fn ($p) => $p->where('filters.member', $this->assistant->ulid)
        ->has('report.networks.0.out.rows', 1)->where('report.networks.0.out.rows.0.ourPerson', $this->assistant->name));
    $short = App\Domains\Network\Teams\TeamReport::short($this->b->leader);
    $this->get('/app/team/report')->assertInertia(fn ($p) => $p->where('report.networks.0.out.rows.1.stage', $next['label'])->where('report.networks.0.out.rows.1.tone', 's2')
        ->where('report.changes.0.what', "moved to {$next['label']} by {$short}")->where('report.changes.0.where', 'Holder Solar · Solar Installers Network'));
    $this->get('/app/team/report?network=nope&days=7')->assertInertia(fn ($p) => $p->where('filters.network', null)->where('filters.days', 7)->has('report.networks.0.out.rows', 2));
    $this->get('/app/team/report?network=roofing-pros-network')->assertInertia(fn ($p) => $p->where('filters.network', null));
});

it('exports the same report as a CSV, without contact details', function () {
    ($this->send)($this->a->leader, $this->cities[1], $this->b->leader);
    ($this->send)($this->b->leader, $this->cities[0]);
    $csv = $this->actingAs($this->a->leader)->get('/app/team/report.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
    $lines = array_map('str_getcsv', array_filter(explode("\n", (string) $csv)));
    expect($lines[0])->toBe(['Direction', 'Network', 'Client', 'City', 'Our team member', 'Other team', 'Their team member', 'Status', 'Days in status', 'Sent', 'Needs attention'])
        ->and(count($lines))->toBe(3)->and($lines[1][0])->toBe('Out')->and($lines[1][2])->toBe('Tom Brennan1')->and($lines[2][0])->toBe('In')->and($lines[2][2])->toBe('Tom B.')
        ->and((string) $csv)->not->toContain('@example.com')->not->toContain('+1435555');
    $this->actingAs($this->member)->get('/app/team/report.csv')->assertForbidden();
});

it('is for the leader and assistants only', function () {
    $this->actingAs($this->assistant)->get('/app/team/report')->assertOk();
    $this->actingAs($this->member)->get('/app/team/report')->assertForbidden();
});

it('emails the leader and assistants at 7am their time, once a day, unless they switch it off', function () {
    Mail::fake();
    ($this->send)($this->a->leader, $this->cities[1], $this->b->leader);
    ($this->send)($this->b->leader, $this->cities[0]);
    foreach ([$this->a->leader, $this->assistant, $this->member] as $u) {
        $u->forceFill(['timezone' => 'America/Chicago'])->save();
    }
    $seven = now()->toImmutable()->setTimezone('America/Chicago')->addDay()->setTime(7, 2)->utc();
    $this->travelTo($seven->subHour());
    Artisan::call('t2t:team:daily-report');
    Mail::assertNothingQueued();
    $this->travelTo($seven);
    Artisan::call('t2t:team:daily-report');
    Artisan::call('t2t:team:daily-report');
    Mail::assertQueued(TeamReportMail::class, 2);
    Mail::assertQueued(TeamReportMail::class, fn ($m) => $m->hasTo($this->a->leader->email));
    Mail::assertQueued(TeamReportMail::class, fn ($m) => $m->hasTo($this->assistant->email));
    Mail::assertNotQueued(TeamReportMail::class, fn ($m) => $m->hasTo($this->member->email));
    $mail = Mail::queued(TeamReportMail::class)->first();
    $html = $mail->render();
    expect($mail->envelope()->subject)->toStartWith('Team report for Sender Solar: 1 out, 1 in')
        ->and($html)->toContain('Daily team report')->toContain('Solar Installers Network')->toContain('↗ Sent')->toContain('↙ Received')->toContain('Tom B.')->toContain('Waiting to accept')->toContain('Holder Solar')
        ->not->toContain('Tom Brennan')->not->toContain('@example.com')->not->toContain('+1435555');
    // Switched off: no email the next day.
    $this->actingAs($this->assistant)->put('/app/settings/notifications', ['matrix' => ['team.daily_report' => ['mail' => false]]])->assertSessionHasNoErrors();
    $this->travelTo($seven->addDay());
    Artisan::call('t2t:team:daily-report');
    Mail::assertQueued(TeamReportMail::class, 3);
});

it('keeps a CSV cell from running as a spreadsheet formula', function () {
    $row = ['client' => '=HYPERLINK("x")', 'city' => 'Austin, TX', 'ourPerson' => '+Asha', 'otherTeam' => '@Team', 'otherPerson' => '-1', 'stage' => 'New', 'days' => 2, 'sent' => '1 Dec', 'flags' => []];
    $csv = App\Domains\Network\Teams\TeamReport::csv(['kpis' => [], 'attention' => [], 'changes' => [], 'networks' => [['name' => 'Solar', 'out' => ['rows' => [$row]], 'in' => ['rows' => []]]]]);
    expect(str_getcsv(explode("\n", $csv)[1]))->toBe(['Out', 'Solar', '\'=HYPERLINK("x")', 'Austin, TX', "'+Asha", "'@Team", "'-1", 'New', '2', '1 Dec', '']);
});
