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

it('shows the leader every referral out and in: who sent it, to whom, who has it and where it stands', function () {
    $won = ($this->send)($this->a->leader, $this->cities[1], $this->b->leader);  // out, accepted by Holder Solar
    $waiting = ($this->send)($this->a->leader, $this->cities[1]);               // out, not accepted yet
    $in = ($this->send)($this->b->leader, $this->cities[0]);                    // in, waiting for us
    $first = app(Pipeline::class)->stages($won)[0]['label'];
    $this->actingAs($this->a->leader)->get('/app/team/report')->assertOk()->assertInertia(fn ($p) => $p->component('app/TeamReport')
        ->where('report.out.tiles.open', 2)->where('report.out.tiles.waiting', 1)->where('report.out.tiles.working', 1)
        ->where('report.out.stages.0.label', 'Waiting to accept')->where('report.out.stages.1.label', $first)
        ->where('report.out.rows.0.client', 'Tom Brennan2')->where('report.out.rows.0.stage', 'Waiting to accept')->where('report.out.rows.0.otherTeam', 'Holder Solar')
        ->where('report.out.rows.1.ourPerson', $this->a->leader->name)->where('report.out.rows.1.otherPerson', $this->b->leader->name)->where('report.out.rows.1.stage', $first)
        // In: the client stays short until we accept, like on the referral itself; nobody on our team has it yet.
        ->where('report.in.rows.0.client', 'Tom B.')->where('report.in.rows.0.otherTeam', 'Holder Solar')->where('report.in.rows.0.ourPerson', null)
        ->where('report.changes.0.what', 'Sent by '.$this->b->leader->name)->where('report.changes.0.dir', 'in'));
    expect($waiting->status)->toBe('sent')->and($in->receiver_team_id)->toBe($this->a->id);
});

it('follows stage moves, filters by team member and network, and lists what changed in the last day', function () {
    $r = ($this->send)($this->a->leader, $this->cities[1], $this->b->leader);
    ($this->send)($this->assistant, $this->cities[1]);
    $stages = app(Pipeline::class)->stages($r);
    $next = collect($stages)->firstWhere('kind', 'open') === $stages[0] ? $stages[1] : collect($stages)->firstWhere('kind', 'open');
    app(Pipeline::class)->move($r, $this->b->leader, $next['key'], 'Called them');
    $this->actingAs($this->a->leader)->get('/app/team/report?member='.$this->assistant->ulid)->assertInertia(fn ($p) => $p->where('filters.member', $this->assistant->ulid)
        ->has('report.out.rows', 1)->where('report.out.rows.0.ourPerson', $this->assistant->name));
    $this->get('/app/team/report')->assertInertia(fn ($p) => $p->where('report.out.rows.1.stage', $next['label'])
        ->where('report.changes.0.what', "Moved to {$next['label']} by {$this->b->leader->name}"));
    $this->get('/app/team/report?network=nope&days=7')->assertInertia(fn ($p) => $p->where('filters.network', null)->where('filters.days', 7)->has('report.out.rows', 2));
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
        ->and($html)->toContain('Referrals out (1 open)')->toContain('Referrals in (1 open)')->toContain('Tom B.')->toContain('Waiting to accept')->toContain('Holder Solar')
        ->not->toContain('Tom Brennan')->not->toContain('@example.com')->not->toContain('+1435555');
    // Switched off: no email the next day.
    $this->actingAs($this->assistant)->put('/app/settings/notifications', ['matrix' => ['team.daily_report' => ['mail' => false]]])->assertSessionHasNoErrors();
    $this->travelTo($seven->addDay());
    Artisan::call('t2t:team:daily-report');
    Mail::assertQueued(TeamReportMail::class, 3);
});
