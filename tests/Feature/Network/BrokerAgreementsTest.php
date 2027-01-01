<?php

use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Brokers\BrokerageForms;
use App\Domains\Network\Brokers\BrokerApprovalMail;
use App\Domains\Network\Brokers\BrokerNoticeMail;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Platform\Settings\Settings;
use App\Domains\Referrals\AgreementSignedMail;
use App\Domains\Referrals\BrokerAgreementMail;
use App\Domains\Referrals\Referral;
use App\Domains\Referrals\Referrals;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Notification::fake();
    Mail::fake();
    Storage::fake('private');
    fakeSms();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    app(Settings::class)->set('modules.training', '0');
    $this->travelTo('2027-03-01 09:00:00');
    $this->g = Group::query()->whereHas('industry', fn ($q) => $q->where('slug', 'real-estate'))->where('is_launch', true)->firstOrFail();
    $this->g->forceFill(['status' => 'live'])->save(); // only live networks can be claimed
    $this->g->industry->forceFill(['license_required' => false])->save();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get(); // 1 Hurricane UT, 2 Austin TX, 3 Houston TX
    $this->admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $this->admin->assignRole(Permissions::SUPER_ADMIN);
    // A team claims a city, its broker approves it from the email (giving the local form when the state has none).
    $this->join = function (string $name, City $city, array $broker, bool $giveForm = true): Team {
        $team = tap(Team::forLeader(User::factory()->create()))->update(['name' => $name]);
        $this->actingAs($team->leader)->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $city->id, ...$broker, 'agreement' => 'standard', 'agreement_consent' => true])->assertSessionHasNoErrors();
        app(Seats::class)->approve((int) DB::table('seat_applications')->where('team_id', $team->id)->latest('id')->value('id'), $this->admin);
        $token = (string) str(Mail::queued(BrokerApprovalMail::class)->last()->link)->after('/broker/');
        $this->post('/logout');
        $this->post("/broker/{$token}/approve", ['signed_name' => $broker['broker_name'], 'consent' => true] + ($giveForm ? ['form' => pdfFile($broker['brokerage_name'].'.pdf')] : []))->assertSessionHasNoErrors();

        return $team;
    };
    $this->sender = ($this->join)('Red Rock Realty Team', $this->cities[1], ['brokerage_name' => 'Red Rock Realty', 'broker_name' => 'Chris Dunn', 'broker_email' => 'chris@redrock.example', 'broker_license' => 'UT-1', 'license_state' => 'UT']);
    $this->receiver = ($this->join)('Bayou City Homes', $this->cities[3], ['brokerage_name' => 'Bayou Realty', 'broker_name' => 'Ana Ruiz', 'broker_email' => 'ana@bayou.example', 'broker_license' => 'TX-2', 'license_state' => 'TX']);
    $this->ans = collect(app(IndustryTemplates::class)->resolve('form', $this->g->industry, $this->g->id)['body'])->mapWithKeys(fn ($f) => [$f['key'] => match ($f['type']) {
        'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
    }])->all();
    $this->payload = fn (City $city, array $extra = []) => ['group' => $this->g->slug, 'city_id' => $city->id, 'consent' => true,
        'answers' => [...$this->ans, 'client_name' => 'Tom Brennan', 'client_phone' => '+14355550199', 'client_email' => 'tom@example.com'], ...$extra];
    // Read the agreement, then sign and send.
    $this->send = function (City $city) {
        $p = $this->actingAs($this->sender->leader)->getJson("/app/send/agreement?group={$this->g->slug}&city_id={$city->id}&client_name=Tom%20Brennan")->assertOk()->json();
        $this->post('/app/send', ($this->payload)($city, ['agreement_name' => 'Jordan Hale', 'agreement_consent' => true, 'agreement_hash' => $p['hash']]))->assertSessionHasNoErrors();

        return Referral::query()->latest('id')->firstOrFail();
    };
    $this->ag = fn (Referral $r) => DB::table('referral_agreements')->where('referral_id', $r->id)->first();
    $this->brokerLink = fn (string $email) => (string) str(Mail::queued(BrokerAgreementMail::class, fn ($m) => $m->hasTo($email))->last()->link)->after('/broker/agreement/');
});

it('makes a broker account when a team applies, welcomes the broker at once, and keeps one brokerage per broker email', function () {
    $b = DB::table('brokerages')->where('broker_email', 'ana@bayou.example')->first();
    expect($b->name)->toBe('Bayou Realty')->and($b->user_id)->not->toBeNull()
        ->and(DB::table('team_brokerages')->where('team_id', $this->receiver->id)->value('brokerage_id'))->toBe($b->id);
    Mail::assertQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && $m->button === 'Set your password' && str_contains($m->link, '/reset-password/'));
    // A second team naming the same broker (any case) joins the same brokerage; the broker is told, with no new account.
    $team = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Austin Homes']);
    $this->actingAs($team->leader)->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, 'brokerage_name' => 'Bayou Realty', 'broker_name' => 'Ana Ruiz',
        'broker_email' => 'ANA@bayou.example', 'broker_license' => 'TX-2', 'license_state' => 'TX'])->assertSessionHasNoErrors();
    expect(DB::table('brokerages')->where('broker_email', 'ana@bayou.example')->count())->toBe(1)
        ->and(DB::table('team_brokerages')->where('team_id', $team->id)->value('brokerage_id'))->toBe($b->id)
        ->and(User::query()->where('email', 'ana@bayou.example')->count())->toBe(1);
    Mail::assertQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && $m->button === 'Open your broker office' && str_contains($m->lines[0], 'Austin Homes'));
    // The broker signs in to their office (not the member portal).
    $broker = User::query()->findOrFail($b->user_id);
    $this->post('/logout');
    $this->post('/login', ['email' => 'ana@bayou.example', 'password' => 'wrong'])->assertSessionHasErrors();
    $broker->forceFill(['password' => 'Broker-pass-123!'])->save();
    $this->post('/login', ['email' => 'ana@bayou.example', 'password' => 'Broker-pass-123!'])->assertRedirect('/broker/office');
    $this->get('/broker/office')->assertOk()->assertInertia(fn ($p) => $p->component('broker/Office')->where('brokerage.name', 'Bayou Realty')
        ->where('teams', fn ($t) => collect($t)->pluck('team')->sort()->values()->all() === ['Austin Homes', 'Bayou City Homes']));
    // Someone who isn't a broker can't open it.
    $this->post('/logout');
    // A team login (not a broker) gets a plain explanation, not "403".
    $this->actingAs($this->sender->leader)->get('/broker/office')->assertOk()->assertInertia(fn ($p) => $p->component('broker/NotBroker')->where('email', $this->sender->leader->email));
    $this->post('/broker/office/form', [])->assertForbidden(); // actions still refused
    // A brokerage carried over with no login: the broker's own verified account is linked on first visit.
    $old = DB::table('brokerages')->insertGetId(['name' => 'Old Oak Realty', 'broker_name' => 'Olive Oak', 'broker_email' => 'olive@oldoak.example', 'broker_license' => 'B-1', 'license_state' => 'TX', 'created_at' => now(), 'updated_at' => now()]);
    $olive = User::factory()->create(['email' => 'olive@oldoak.example']);
    $this->post('/logout');
    $this->actingAs($olive)->get('/broker/office')->assertOk()->assertInertia(fn ($p) => $p->component('broker/Office')->where('brokerage.name', 'Old Oak Realty'));
    expect(DB::table('brokerages')->where('id', $old)->value('user_id'))->toBe($olive->id);
    // One with no account at all gets one (verified), so "Forgot password" works for them.
    DB::table('brokerages')->insert(['name' => 'Pine Realty', 'broker_name' => 'Pat Pine', 'broker_email' => 'pat@pine.example', 'broker_license' => 'B-2', 'license_state' => 'TX', 'created_at' => now(), 'updated_at' => now()]);
    expect(App\Domains\Network\Brokers\Brokerages::giveLogins())->toBe(1)
        ->and(User::query()->where('email', 'pat@pine.example')->whereNotNull('email_verified_at')->exists())->toBeTrue();
});

it('signs on the standard agreement when the receiving brokerage has no form of its own, so a referral never waits, and on the brokerage’s own form once uploaded', function () {
    DB::table('brokerage_forms')->where('source', '!=', 'platform')->delete();
    $this->actingAs($this->sender->leader)->getJson("/app/send/preview?group={$this->g->slug}&city_id={$this->cities[3]->id}")->assertJsonPath('needsForm', false)->assertJsonPath('team', 'Bayou City Homes');
    $this->getJson("/app/send/agreement?group={$this->g->slug}&city_id={$this->cities[3]->id}")->assertOk()->assertJsonPath('form.name', BrokerageForms::standardFileName());
    $r = ($this->send)($this->cities[3]);
    $std = BrokerageForms::standard();
    expect(($this->ag)($r)->brokerage_form_id)->toBe($std->id)->and($std->source)->toBe('platform')->and(Storage::disk('private')->get($std->file_path))->toStartWith('%PDF');
    // Made once; anyone can read it.
    expect(BrokerageForms::standard()->id)->toBe($std->id)->and(DB::table('brokerages')->where('broker_email', BrokerageForms::STANDARD_EMAIL)->count())->toBe(1);
    $this->post('/logout');
    expect($this->get('/referral-agreement.pdf')->assertOk()->headers->get('Content-Type'))->toBe('application/pdf');
    // The receiving team sees it on its Brokerage page, with who accepted it at claim time.
    $this->actingAs($this->receiver->leader)->get('/app/brokerage')->assertInertia(fn ($p) => $p->where('form.name', null)->where('agreement.usesStandard', true)
        ->where('agreement.choice', 'standard')->where('agreement.acceptedBy', $this->receiver->leader->name)->where('agreement.version', BrokerageForms::STANDARD_VERSION));
    // The team owner uploads the brokerage's own form: the broker is told, and new referrals use it.
    $this->post('/app/brokerage/form', ['form' => UploadedFile::fake()->create('x.docx', 10)])->assertSessionHasErrors('form');
    $this->post('/app/brokerage/form', ['form' => pdfFile('bayou.pdf')])->assertSessionHas('status', 'form-uploaded');
    Mail::assertQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && str_contains($m->heading, 'A referral form was uploaded'));
    expect(BrokerageForms::forTeam($this->receiver)->file_name)->toBe('bayou.pdf')->and(DB::table('teams')->where('id', $this->receiver->id)->value('agreement_choice'))->toBe('own');
    $this->get('/app/brokerage/form.pdf')->assertOk();
    $this->post('/logout');
    DB::table('referrals')->where('id', $r->id)->update(['client_name' => 'Earlier Client', 'client_phone' => '+14355550100', 'client_email' => 'earlier@example.com']); // not a duplicate
    $r2 = ($this->send)($this->cities[3]);
    expect(($this->ag)($r2)->brokerage_form_id)->toBe(BrokerageForms::forTeam($this->receiver)->id)
        ->and(($this->ag)($r)->brokerage_form_id)->toBe($std->id); // the earlier referral keeps its agreement
});

it('releases referrals that were saved waiting for a form', function () {
    $draft = DB::table('referral_drafts')->insertGetId(['ulid' => strtolower((string) Illuminate\Support\Str::ulid()), 'user_id' => $this->sender->leader->id, 'team_id' => $this->sender->id, 'group_id' => $this->g->id,
        'client_name' => 'Tom Brennan', 'status' => 'pending', 'review' => '{}', 'expires_at' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('form_requests')->insert(['sender_team_id' => $this->sender->id, 'sender_user_id' => $this->sender->leader->id, 'receiver_team_id' => $this->receiver->id, 'draft_id' => $draft, 'created_at' => now(), 'updated_at' => now()]);
    Notification::fake();
    app(BrokerageForms::class)->releaseWaiting();
    expect(DB::table('form_requests')->whereNull('fulfilled_at')->count())->toBe(0);
    Notification::assertSentTo($this->sender->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'You can send your referral to Bayou City Homes now'));
});

it('reminds a brokerage every week only when its team chose to give its own form, and shows admin which have none (read only)', function () {
    DB::table('brokerage_forms')->where('source', '!=', 'platform')->delete();
    Mail::fake();
    Artisan::call('t2t:brokers:tick');
    Mail::assertNotQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && $m->button === 'Upload your referral form'); // on the standard agreement: no nagging
    DB::table('teams')->where('id', $this->receiver->id)->update(['agreement_choice' => 'own']);
    Mail::fake();
    Artisan::call('t2t:brokers:tick');
    Mail::assertQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && $m->button === 'Upload your referral form');
    Notification::assertSentTo($this->receiver->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'Upload your brokerage’s referral form') && str_contains($n->body, 'standard agreement'));
    $count = fn () => Mail::queued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example'))->count();
    $this->travel(3)->days();
    Artisan::call('t2t:brokers:tick');
    expect($count())->toBe(1);
    $this->travel(5)->days();
    Artisan::call('t2t:brokers:tick');
    expect($count())->toBe(2);
    // Admin sees the list; there's no upload.
    $this->actingAs($this->admin)->get('/admin/referral-forms')->assertOk()->assertInertia(fn ($p) => $p->component('admin/ReferralForms')
        ->where('brokerages', fn ($b) => collect($b)->firstWhere('name', 'Bayou Realty')['form'] === null && collect($b)->firstWhere('name', 'Bayou Realty')['teams'] === ['Bayou City Homes']));
    $this->post('/admin/referral-forms', ['file' => pdfFile()])->assertStatus(405);
    $staff = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $this->actingAs($staff)->get('/admin/referral-forms')->assertForbidden();
});

it('lets a broker run everything from the broker office: teams, countersigning, signed copies and the form', function () {
    $ana = User::query()->where('email', 'ana@bayou.example')->firstOrFail();
    $r = ($this->send)($this->cities[3]);
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true])->assertSessionHasNoErrors();
    $a = ($this->ag)($r);
    // Another broker can't sign it.
    $chris = User::query()->where('email', 'chris@redrock.example')->firstOrFail();
    $this->post('/logout');
    $this->actingAs($chris)->post("/broker/office/agreements/{$a->id}", ['action' => 'approve', 'text' => 'Chris Dunn', 'consent' => true])->assertForbidden();
    // Ana sees it waiting and countersigns in the office.
    $this->post('/logout');
    $this->actingAs($ana)->get('/broker/office')->assertInertia(fn ($p) => $p->where('toSign.0.id', $a->id)->where('toSign.0.side', 'receiving_broker')
        ->where('referrals.0.direction', 'in')->where('form.name', 'Bayou Realty.pdf')
        ->where('earnings.byTeam.0.team', 'Bayou City Homes')->where('earnings.expected', 0));
    $this->get("/broker/office/agreements/{$a->id}/form.pdf")->assertOk();
    $this->post("/broker/office/agreements/{$a->id}", ['action' => 'approve', 'text' => 'Ana Ruiz'])->assertSessionHasErrors('consent');
    $this->post("/broker/office/agreements/{$a->id}", ['action' => 'approve', 'text' => 'Ana Ruiz', 'consent' => true])->assertSessionHas('status', 'agreement-countersigned');
    $this->post('/logout');
    $this->actingAs($chris)->post("/broker/office/agreements/{$a->id}", ['action' => 'approve', 'text' => 'Chris Dunn', 'consent' => true])->assertSessionHas('status', 'agreement-countersigned');
    expect(($this->ag)($r)->status)->toBe('signed');
    $this->post('/logout');
    $this->actingAs($ana)->get('/broker/office')->assertInertia(fn ($p) => $p->where('toSign', [])->where('signed.0.id', $a->id));
    $this->get("/broker/office/agreements/{$a->id}/signed.pdf")->assertOk();
    // Replace the form: history keeps both; new agreements use the newest.
    $this->post('/broker/office/form', ['form' => pdfFile('bayou-2027.pdf')])->assertRedirect('/broker/office?tab=form');
    $this->get('/broker/office')->assertInertia(fn ($p) => $p->where('form.version', 2)->where('formHistory', fn ($h) => count($h) === 2));
    $first = DB::table('brokerage_forms')->where(['version' => 1])->whereIn('brokerage_id', DB::table('brokerages')->where('user_id', $ana->id)->pluck('id'))->value('id');
    $this->get("/broker/office/forms/{$first}.pdf")->assertOk();
    $this->post('/logout');
    $this->actingAs($chris)->get("/broker/office/forms/{$first}.pdf")->assertNotFound();
    // Teams: withdraw an approval (referrals to the team pause), and approve a new team directly.
    $row = (int) DB::table('team_brokerages')->where('team_id', $this->receiver->id)->latest('id')->value('id');
    $this->post('/logout');
    $this->actingAs($ana)->post("/broker/office/teams/{$row}", ['action' => 'withdraw', 'text' => 'Left our brokerage'])->assertSessionHas('status', 'broker-team-withdraw');
    expect(App\Domains\Network\Brokers\Brokers::approved($this->receiver))->toBeFalse();
    Notification::assertSentTo($this->receiver->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'withdrew their approval'));
    $team = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Austin Homes']);
    $this->post('/logout');
    $this->actingAs($team->leader)->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, 'brokerage_name' => 'Bayou Realty', 'broker_name' => 'Ana Ruiz',
        'broker_email' => 'ana@bayou.example', 'broker_license' => 'TX-2', 'license_state' => 'TX'])->assertSessionHasNoErrors();
    $row2 = (int) DB::table('team_brokerages')->where('team_id', $team->id)->latest('id')->value('id');
    $this->post('/logout');
    $this->actingAs($chris)->post("/broker/office/teams/{$row2}", ['action' => 'approve', 'text' => 'Chris', 'consent' => true])->assertNotFound();
    $this->post('/logout');
    $this->actingAs($ana)->post("/broker/office/teams/{$row2}", ['action' => 'approve', 'text' => 'Ana Ruiz', 'consent' => true])->assertSessionHas('status', 'broker-team-approve');
    expect(App\Domains\Network\Brokers\Brokers::approved($team))->toBeTrue();
});

it('runs the whole signing: sender signs to send, receiver signs to accept, both brokers countersign, and everyone gets the PDF and the form', function () {
    // The client is told about a possible referral fee.
    $this->actingAs($this->sender->leader)->get('/app/send')->assertInertia(fn ($p) => $p->where('groups.0.signs', true)->where('groups.0.consent', fn ($c) => str_contains($c, 'may receive a referral fee')));
    // Not without signing.
    $this->post('/app/send', ($this->payload)($this->cities[3]))->assertSessionHasErrors('agreement');
    $this->post('/app/send', ($this->payload)($this->cities[3], ['agreement_name' => 'Jordan Hale', 'agreement_consent' => true, 'agreement_hash' => str_repeat('a', 64)]))->assertSessionHasErrors('agreement');
    expect(Referral::query()->count())->toBe(0);
    $p = $this->getJson("/app/send/agreement?group={$this->g->slug}&city_id={$this->cities[3]->id}&client_name=Tom%20Brennan")->assertOk()->json();
    expect($p['sections'][0]['text'])->toContain('Red Rock Realty (broker Chris Dunn')->toContain('Bayou Realty (broker Ana Ruiz')
        ->and($p['sections'][2]['text'])->toContain('the referral form of Bayou Realty (version 1)')->and($p['form']['brokerage'])->toBe('Bayou Realty');
    $this->get($p['form']['url'])->assertOk();

    $r = ($this->send)($this->cities[3]);
    $a = ($this->ag)($r);
    expect($a->flow)->toBe('broker')->and($a->status)->toBe('agents')->and($a->sender_signed_name)->toBe('Jordan Hale')->and($a->receiving_broker_email)->toBe('ana@bayou.example');

    // The receiver must sign to accept.
    $this->actingAs($this->receiver->leader)->get("/app/referrals/{$r->ulid}")->assertInertia(fn ($p) => $p->where('agreement.flow', 'broker')->where('agreement.status', 'agents')->where('referral.client', 'Tom B.'));
    $this->post("/app/referrals/{$r->ulid}/accept")->assertSessionHasErrors('agreement');
    expect($r->fresh()->status)->toBe('sent');
    $this->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true])->assertSessionHasNoErrors();
    expect($r->fresh()->status)->toBe('accepted')->and(($this->ag)($r)->status)->toBe('receiving_broker')->and(($this->ag)($r)->receiver_signed_name)->toBe('Chris Delgado');
    Mail::assertQueued(BrokerAgreementMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && $m->role === 'receiving_broker');

    // Receiving broker countersigns from the email link; then the referring broker.
    $token = ($this->brokerLink)('ana@bayou.example');
    $this->post('/logout');
    $this->get("/broker/agreement/{$token}")->assertOk()->assertInertia(fn ($p) => $p->component('BrokerAgreement')->where('agreement.role', 'receiving')->where('agreement.brokerage', 'Bayou Realty'));
    $this->get("/broker/agreement/{$token}/form.pdf")->assertOk();
    $this->post("/broker/agreement/{$token}/approve", ['signed_name' => 'Ana Ruiz'])->assertSessionHasErrors('consent');
    $this->post("/broker/agreement/{$token}/approve", ['signed_name' => 'Ana Ruiz', 'consent' => true])->assertSessionHas('status', 'agreement-countersigned');
    $this->get("/broker/agreement/{$token}")->assertInertia(fn ($p) => $p->where('agreement', null)); // used
    expect(($this->ag)($r)->status)->toBe('sending_broker');
    $token2 = ($this->brokerLink)('chris@redrock.example');
    $this->post("/broker/agreement/{$token2}/approve", ['signed_name' => 'Chris Dunn', 'consent' => true])->assertSessionHas('status', 'agreement-countersigned');
    $a = ($this->ag)($r);
    expect($a->status)->toBe('signed')->and($a->pdf_path)->not->toBeNull();
    Storage::disk('private')->assertExists($a->pdf_path);
    foreach (['ana@bayou.example', 'chris@redrock.example', $this->sender->leader->email, $this->receiver->leader->email] as $to) {
        Mail::assertQueued(AgreementSignedMail::class, fn ($m) => $m->hasTo($to) && count($m->files) === 2);
    }
    $this->actingAs($this->sender->leader)->get("/app/referrals/{$r->ulid}/agreement.pdf")->assertOk();
    $this->get("/app/referrals/{$r->ulid}/agreement-form.pdf")->assertOk();
});

it('lets the receiving broker give their own form, which both agents sign again, or reject with a reason', function () {
    $r = ($this->send)($this->cities[3]);
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true])->assertSessionHasNoErrors();
    $token = ($this->brokerLink)('ana@bayou.example');
    $this->post('/logout');
    $this->post("/broker/agreement/{$token}/revise", ['signed_name' => 'Ana Ruiz', 'consent' => true])->assertSessionHasErrors('form');
    $this->post("/broker/agreement/{$token}/revise", ['signed_name' => 'Ana Ruiz', 'consent' => true, 'form' => pdfFile('bayou-own.pdf')])->assertSessionHas('status', 'agreement-revised');
    $a = ($this->ag)($r);
    expect($a->status)->toBe('agents')->and($a->revised_form_name)->toBe('bayou-own.pdf')->and($a->receiving_broker_signed_name)->toBe('Ana Ruiz')
        ->and($a->sender_signed_at)->toBeNull()->and($a->receiver_signed_at)->toBeNull()
        ->and(DB::table('referral_agreement_history')->where(['referral_id' => $r->id, 'reason' => 'broker_revised'])->count())->toBe(1);
    Notification::assertSentTo($this->sender->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'Please sign the revised agreement'));
    // Both sign again; then the referring broker countersigns.
    $this->actingAs($this->sender->leader)->get("/app/referrals/{$r->ulid}")->assertInertia(fn ($p) => $p->where('agreement.canSign', true)->where('agreement.revised', true));
    $this->post("/app/referrals/{$r->ulid}/sign", ['name' => 'Jordan Hale', 'consent' => true])->assertSessionHas('status', 'agreement-signed');
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/sign", ['name' => 'Chris Delgado', 'consent' => true])->assertSessionHas('status', 'agreement-signed');
    expect(($this->ag)($r)->status)->toBe('sending_broker');
    // The referring broker rejects it.
    $token2 = ($this->brokerLink)('chris@redrock.example');
    $this->post('/logout');
    $this->get("/broker/agreement/{$token2}")->assertInertia(fn ($p) => $p->where('agreement.role', 'sending')->where('agreement.revised', true));
    $this->post("/broker/agreement/{$token2}/revise", ['signed_name' => 'X', 'consent' => true, 'form' => pdfFile()])->assertForbidden();
    $this->post("/broker/agreement/{$token2}/reject", ['reason' => 'Our split is 30%, not 25%'])->assertSessionHas('status', 'agreement-rejected');
    expect(($this->ag)($r)->status)->toBe('rejected');
    Notification::assertSentTo($this->receiver->leader, InAppNotification::class, fn ($n) => str_contains($n->body, 'Our split is 30%'));
});

it('redoes the agreement when the referral passes to the backup, and the backup can only accept once the sender confirms', function () {
    $backup = ($this->join)('Houston Backup', $this->cities[3], ['brokerage_name' => 'Gulf Realty', 'broker_name' => 'Lee Wong', 'broker_email' => 'lee@gulf.example', 'broker_license' => 'TX-9', 'license_state' => 'TX'], false);
    $r = ($this->send)($this->cities[3]);
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/decline", ['reason' => 'Fully booked'])->assertSessionHasNoErrors();
    expect($r->fresh()->receiver_team_id)->toBe($backup->id);
    // Gulf Realty has no form of its own: the agreement is redone on the standard one at once (nobody waits); its own form, once uploaded, replaces it.
    expect(($this->ag)($r)->status)->toBe('agents')->and(($this->ag)($r)->brokerage_form_id)->toBe(BrokerageForms::standard()->id);
    $this->actingAs($backup->leader);
    $this->post('/app/brokerage/form', ['form' => pdfFile('gulf.pdf')])->assertSessionHas('status', 'form-uploaded');
    $a = ($this->ag)($r);
    expect($a->status)->toBe('agents');
    expect($a->sender_signed_at)->toBeNull()->and($a->receiving_broker_brokerage)->toBe('Gulf Realty')->and(json_decode((string) $a->sections, true)[0]['text'])->toContain('Gulf Realty');
    $this->actingAs($backup->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Lee', 'agreement_consent' => true])->assertSessionHasErrors('agreement');
    $this->actingAs($this->sender->leader)->post("/app/referrals/{$r->ulid}/sign", ['name' => 'Jordan Hale', 'consent' => true])->assertSessionHas('status', 'agreement-signed');
    $this->actingAs($backup->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Lee', 'agreement_consent' => true])->assertSessionHasNoErrors();
    expect(($this->ag)($r)->status)->toBe('receiving_broker');
    Mail::assertQueued(BrokerAgreementMail::class, fn ($m) => $m->hasTo('lee@gulf.example'));
});

it('reminds a broker on days 3 and 6, then tells both teams', function () {
    $r = ($this->send)($this->cities[3]);
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true]);
    $count = fn () => Mail::queued(BrokerAgreementMail::class, fn ($m) => $m->hasTo('ana@bayou.example'))->count();
    foreach (['2027-03-03' => 1, '2027-03-04' => 2, '2027-03-07' => 3, '2027-03-08' => 3] as $day => $n) {
        $this->travelTo($day.' 10:05:00');
        Artisan::call('t2t:brokers:tick');
        expect($count())->toBe($n, $day);
    }
    $this->travelTo('2027-03-09 10:05:00');
    Artisan::call('t2t:brokers:tick');
    Notification::assertSentTo($this->sender->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'A broker hasn’t signed'));
});

it('sends the fee statement brokerage to brokerage, and lets the brokers mark it paid and received', function () {
    app(App\Domains\Referrals\Fees::class)->setGroupDefault($this->g, $this->admin, 'percent', 25, 10);
    $r = ($this->send)($this->cities[3]);
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true])->assertSessionHasNoErrors();
    $a = ($this->ag)($r);
    $ana = User::query()->where('email', 'ana@bayou.example')->firstOrFail();
    $chris = User::query()->where('email', 'chris@redrock.example')->firstOrFail();
    app(App\Domains\Referrals\BrokerAgreements::class)->brokerApproves(app(App\Domains\Referrals\BrokerAgreements::class)->forBroker((int) $a->id, $ana), 'Ana Ruiz', '1.1.1.1', 'x');
    app(App\Domains\Referrals\BrokerAgreements::class)->brokerApproves(app(App\Domains\Referrals\BrokerAgreements::class)->forBroker((int) $a->id, $chris), 'Chris Dunn', '1.1.1.1', 'x');
    app(App\Domains\Referrals\Pipeline::class)->move($r->fresh(), $this->receiver->leader, 'won', null, ['closing_date' => now()->toDateString(), 'closing_value' => 400000, 'earnings' => 12000]);
    app(App\Domains\Referrals\Closing::class)->confirm($r->fresh(), $this->sender->leader);
    $fee = DB::table('referral_fees')->where('referral_id', $r->id)->first();
    expect((int) $fee->amount_cents)->toBe(300000);
    foreach (['ana@bayou.example', 'chris@redrock.example', $this->sender->leader->email, $this->receiver->leader->email] as $to) {
        Mail::assertQueued(App\Domains\Referrals\FeeStatementMail::class, fn ($m) => $m->hasTo($to) && $m->brokers['payer'] === 'Bayou Realty' && $m->brokers['payee'] === 'Red Rock Realty');
    }
    // The referring broker can't mark it paid; the paying broker can, then the referring broker confirms.
    $this->post('/logout');
    $this->actingAs($chris)->post("/broker/office/fees/{$fee->id}/paid")->assertForbidden();
    $this->get("/broker/office/fees/{$fee->id}/statement.pdf")->assertOk();
    $this->post('/logout');
    $this->actingAs($ana)->get('/broker/office')->assertInertia(fn ($p) => $p->where('fees.0.direction', 'pay')->where('fees.0.statement', true));
    $this->post("/broker/office/fees/{$fee->id}/paid", ['reference' => 'Wire 88'])->assertRedirect('/broker/office?tab=fees');
    $this->post('/logout');
    $this->actingAs($chris)->post("/broker/office/fees/{$fee->id}/received")->assertRedirect('/broker/office?tab=fees');
    expect(DB::table('referral_fees')->where('id', $fee->id)->value('status'))->toBe('received')
        ->and(DB::table('referral_fees')->where('id', $fee->id)->value('paid_reference'))->toBe('Wire 88');
    $this->get('/broker/office')->assertInertia(fn ($p) => $p->where('earnings.receivedAll', 300000));
});

it('asks a real estate team to choose its agreement when it claims a city: the standard one, or its brokerage’s own form', function () {
    $brokerFields = ['brokerage_name' => 'Pine Realty', 'broker_name' => 'Pat Lee', 'broker_email' => 'pat@pine.example', 'broker_license' => 'TX-9', 'license_state' => 'TX'];
    $one = Team::forLeader(User::factory()->create());
    $this->actingAs($one->leader)->get("/app/groups/{$this->g->slug}/apply")->assertInertia(fn ($p) => $p->where('agreement.ask', true)->where('agreement.standardUrl', '/referral-agreement.pdf'));
    // A choice is needed; the standard one needs the box ticked; their own needs the PDF.
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, ...$brokerFields])->assertSessionHasErrors('agreement');
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, ...$brokerFields, 'agreement' => 'standard'])->assertSessionHasErrors('agreement_consent');
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, ...$brokerFields, 'agreement' => 'own'])->assertSessionHasErrors('agreement_file');
    $this->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, ...$brokerFields, 'agreement' => 'own', 'agreement_file' => pdfFile('pine.pdf')])->assertSessionHasNoErrors();
    expect(DB::table('teams')->where('id', $one->id)->value('agreement_choice'))->toBe('own')->and(BrokerageForms::forTeam($one)->file_name)->toBe('pine.pdf')
        ->and(DB::table('seat_applications')->where('team_id', $one->id)->exists())->toBeTrue();
    // Once chosen (or with a brokerage form on file) it isn't asked again.
    $this->get("/app/groups/{$this->g->slug}/apply")->assertInertia(fn ($p) => $p->where('agreement.ask', false)->where('agreement.ownOnFile', true));
    // A team that skipped the choice before this change can agree on its Brokerage page; until then the standard one applies anyway.
    DB::table('teams')->where('id', $this->sender->id)->update(['agreement_choice' => null, 'agreement_accepted_at' => null, 'agreement_accepted_by' => null]);
    DB::table('brokerage_forms')->where('source', '!=', 'platform')->delete();
    $this->post('/logout');
    $this->actingAs($this->sender->leader)->get('/app/brokerage')->assertInertia(fn ($p) => $p->where('agreement.choice', null)->where('agreement.usesStandard', true));
    $this->post('/app/brokerage/standard', [])->assertSessionHasErrors('consent');
    $this->post('/app/brokerage/standard', ['consent' => true])->assertSessionHas('status', 'standard-agreement-accepted');
    expect(DB::table('teams')->where('id', $this->sender->id)->value('agreement_version'))->toBe(BrokerageForms::STANDARD_VERSION)
        ->and(DB::table('activity_log')->where('event', 'agreement-choice')->count())->toBeGreaterThanOrEqual(3);
});

it('collects the referring brokerage’s W-9 in real estate, from the broker or the team owner, and shows it to the paying broker', function () {
    app(App\Domains\Referrals\Fees::class)->setGroupDefault($this->g, $this->admin, 'percent', 25, 10);
    $r = ($this->send)($this->cities[3]);
    $this->actingAs($this->receiver->leader)->post("/app/referrals/{$r->ulid}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true])->assertSessionHasNoErrors();
    // Fees go brokerage to brokerage: the referring broker is asked for the brokerage's W-9, and its team owner is told.
    Mail::assertQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('chris@redrock.example') && str_contains($m->heading, 'W-9') && str_contains($m->link, 'tab=tax'));
    Notification::assertSentTo($this->sender->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'your brokerage’s W-9'));
    $chris = User::query()->where('email', 'chris@redrock.example')->firstOrFail();
    $ana = User::query()->where('email', 'ana@bayou.example')->firstOrFail();
    $a = ($this->ag)($r);
    app(App\Domains\Referrals\BrokerAgreements::class)->brokerApproves(app(App\Domains\Referrals\BrokerAgreements::class)->forBroker((int) $a->id, $ana), 'Ana Ruiz', '1.1.1.1', 'x');
    app(App\Domains\Referrals\BrokerAgreements::class)->brokerApproves(app(App\Domains\Referrals\BrokerAgreements::class)->forBroker((int) $a->id, $chris), 'Chris Dunn', '1.1.1.1', 'x');
    app(App\Domains\Referrals\Pipeline::class)->move($r->fresh(), $this->receiver->leader, 'won', null, ['closing_date' => now()->toDateString(), 'closing_value' => 400000, 'earnings' => 12000]);
    app(App\Domains\Referrals\Closing::class)->confirm($r->fresh(), $this->sender->leader);
    // The paying broker sees there's no W-9 yet.
    $this->post('/logout');
    $this->actingAs($ana)->get('/broker/office')->assertInertia(fn ($p) => $p->where('fees.0.direction', 'pay')->where('fees.0.w9', 0));
    // The referring broker fills it in from the broker office.
    $this->post('/logout');
    $this->actingAs($chris)->get('/broker/office?tab=tax')->assertInertia(fn ($p) => $p->where('tax.form', null));
    $this->post('/broker/office/tax-form', ['legal_name' => 'Red Rock Realty LLC', 'tax_class' => 'llc_p', 'tin_type' => 'ein', 'tin' => '98-7654321', 'address' => '9 Main', 'city' => 'St George',
        'state' => 'UT', 'zip' => '84770', 'signed_name' => 'Chris Dunn', 'certify' => true])->assertRedirect('/broker/office?tab=tax');
    $w9 = DB::table('tax_forms')->where(['owner_type' => 'brokerage', 'status' => 'active'])->firstOrFail();
    $this->get('/app/tax-form')->assertStatus(200);
    $this->post('/logout');
    $this->actingAs($ana)->get('/broker/office')->assertInertia(fn ($p) => $p->where('fees.0.w9', (int) $w9->id));
    $this->get("/app/tax-forms/{$w9->id}.pdf")->assertOk();
    // The referring team owner sees the brokerage's W-9 and can upload a replacement; the paying team owner can open it.
    $this->post('/logout');
    $this->actingAs($this->sender->leader)->get('/app/tax-form')->assertInertia(fn ($p) => $p->where('brokerage.name', 'Red Rock Realty')->where('brokerage.form.tin', '**-***4321'));
    $this->post('/app/tax-form/brokerage/upload', ['legal_name' => 'Red Rock Realty LLC', 'file' => pdfFile('rr-w9.pdf')])->assertSessionHas('status', 'w9-saved');
    $this->post('/logout');
    $new = DB::table('tax_forms')->where(['owner_type' => 'brokerage', 'status' => 'active'])->value('id');
    $this->actingAs($this->receiver->leader)->get("/app/tax-forms/{$new}.pdf")->assertOk();
});

it('asks real estate teams and their brokers each January whether their referral form is up to date, once', function () {
    $this->travelTo((now()->year + 1).'-01-02 10:05:00');
    Mail::fake();
    Notification::fake();
    Artisan::call('t2t:brokers:tick');
    Artisan::call('t2t:brokers:tick');
    Mail::assertQueued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && str_contains($m->heading, 'referral form up to date') && str_contains($m->link, 'tab=form'));
    expect(Mail::queued(BrokerNoticeMail::class, fn ($m) => $m->hasTo('ana@bayou.example') && str_contains($m->heading, 'up to date'))->count())->toBe(1);
    Notification::assertSentToTimes($this->receiver->leader, InAppNotification::class, 1);
    Notification::assertSentTo($this->sender->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'referral form up to date') && str_contains((string) $n->url, '/app/brokerage'));
});

it('lets the sender ask for a fee inside the network range, and the teams agree a different % before the receiver signs', function () {
    $rules = $this->g->rules ?? [];
    $this->g->forceFill(['rules' => [...$rules, 'referral_fee' => ['type' => 'percent', 'value' => 2500], 'fee_range' => ['min' => 500, 'max' => 5000]]])->save();
    $city = $this->cities[3];
    // Outside the range is refused; inside it is asked for, and the agreement says so.
    $p = $this->actingAs($this->sender->leader)->getJson("/app/send/agreement?group={$this->g->slug}&city_id={$city->id}&client_name=Tom%20Brennan&fee_percent=60")->json();
    $this->post('/app/send', ($this->payload)($city, ['fee_percent' => 60, 'agreement_name' => 'Jordan Hale', 'agreement_consent' => true, 'agreement_hash' => $p['hash'] ?? 'x']))->assertSessionHasErrors('fee_percent');
    $p = $this->getJson("/app/send/agreement?group={$this->g->slug}&city_id={$city->id}&client_name=Tom%20Brennan&fee_percent=30")->assertOk()->json();
    $this->post('/app/send', ($this->payload)($city, ['fee_percent' => 30, 'agreement_name' => 'Jordan Hale', 'agreement_consent' => true, 'agreement_hash' => $p['hash']]))->assertSessionHasNoErrors();
    $r = Referral::query()->latest('id')->firstOrFail();
    expect($r->fee_type)->toBe('percent')->and($r->fee_value)->toBe(3000)->and((string) ($this->ag)($r)->sections)->toContain('30%')->and(($this->ag)($r)->sender_signed_at)->not->toBeNull();
    $url = "/app/referrals/{$r->ulid}";
    $this->post('/logout');
    // The receiver sees the requested fee and can ask for another one: the sender is emailed.
    $this->actingAs($this->receiver->leader)->get($url)->assertInertia(fn ($pg) => $pg->where('fee.label', '30%')->where('fee.canChange', true)->where('fee.range.min', 500));
    $this->post("{$url}/fee", ['type' => 'percent', 'value' => 2, 'note' => 'x'])->assertSessionHasErrors('value');
    $this->post("{$url}/fee", ['type' => 'percent', 'value' => 20, 'note' => 'Lower price point'])->assertSessionHas('status', 'fee-proposed');
    Mail::assertQueued(App\Domains\Referrals\FeeProposalMail::class, fn ($m) => $m->hasTo($this->sender->leader->email) && $m->d['kind'] === 'proposed' && $m->d['to'] === '20%' && $m->d['note'] === 'Lower price point');
    $this->post("{$url}/fee/accept")->assertStatus(422); // not your own proposal
    $this->post('/logout');
    // The sender accepts: the agreement is rewritten at 20%, and their signature stands.
    $this->actingAs($this->sender->leader)->get($url)->assertInertia(fn ($pg) => $pg->where('fee.proposal.label', '20%')->where('fee.proposal.mine', false)->where('fee.proposal.note', 'Lower price point'));
    $this->post("{$url}/fee/accept")->assertSessionHas('status', 'fee-agreed');
    $a = ($this->ag)($r);
    expect($r->fresh()->fee_value)->toBe(2000)->and($r->fresh()->fee_proposal)->toBeNull()->and((string) $a->sections)->toContain('20%')->not->toContain('30%')
        ->and($a->sender_signed_at)->not->toBeNull()->and($a->receiver_signed_at)->toBeNull()->and($r->fresh()->status)->toBe('sent');
    Mail::assertQueued(App\Domains\Referrals\FeeProposalMail::class, fn ($m) => $m->hasTo($this->receiver->leader->email) && $m->d['kind'] === 'agreed');
    // A proposal the other side won't take is kept as it was.
    $this->post("{$url}/fee", ['type' => 'percent', 'value' => 25])->assertSessionHas('status', 'fee-proposed');
    $this->post('/logout');
    $this->actingAs($this->receiver->leader)->post("{$url}/fee/decline")->assertSessionHas('status', 'fee-kept');
    expect($r->fresh()->fee_value)->toBe(2000)->and($r->fresh()->fee_proposal)->toBeNull();
    $this->get($url)->assertInertia(fn ($pg) => $pg->where('fee.label', '20%')->where('fee.history', fn ($h) => collect($h)->pluck('type')->all() === ['sent', 'fee_proposed', 'fee_agreed', 'fee_proposed', 'fee_kept']));
    // The receiver signs and accepts at 20%; the fee can't change after that.
    $this->post("{$url}/accept", ['agreement_name' => 'Chris Delgado', 'agreement_consent' => true])->assertSessionHasNoErrors();
    expect(($this->ag)($r)->receiver_signed_at)->not->toBeNull()->and($r->fresh()->receiver_team_id)->toBe($this->receiver->id);
    $this->post("{$url}/fee", ['type' => 'percent', 'value' => 30])->assertSessionHasErrors('value');
});
