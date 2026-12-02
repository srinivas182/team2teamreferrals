<?php

use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Brokers\BrokerApprovalMail;
use App\Domains\Network\Brokers\ReferralForms;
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
    $this->g->industry->forceFill(['license_required' => false])->save();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get(); // 1 Hurricane UT, 2 Austin TX, 3 Houston TX
    $this->admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $this->admin->assignRole(Permissions::SUPER_ADMIN);
    // A team claims a city, its broker approves it from the email (giving the local form when the state has none).
    $this->join = function (string $name, City $city, array $broker, bool $giveForm = true): Team {
        $team = tap(Team::forLeader(User::factory()->create()))->update(['name' => $name]);
        $this->actingAs($team->leader)->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $city->id, ...$broker])->assertSessionHasNoErrors();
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

it('takes each broker’s local form when they approve a team, and keeps a city closed until its state has one', function () {
    // Both brokers gave their form: Utah and Texas are open, in every real estate network.
    expect(DB::table('referral_forms')->where(['state_code' => 'TX', 'status' => 'active', 'source' => 'broker'])->count())->toBe(count(ReferralForms::industries()))
        ->and(DB::table('referral_forms')->where(['state_code' => 'UT', 'brokerage_name' => 'Red Rock Realty'])->exists())->toBeTrue();
    // A broker in a state with no form must give one to approve.
    DB::table('referral_forms')->where('state_code', 'TX')->update(['status' => 'retired']);
    $team = tap(Team::forLeader(User::factory()->create()))->update(['name' => 'Austin Homes']);
    $this->actingAs($team->leader)->post("/app/groups/{$this->g->slug}/apply", ['city_id' => $this->cities[2]->id, 'brokerage_name' => 'Hill Country Realty', 'broker_name' => 'Sam Lee',
        'broker_email' => 'sam@hill.example', 'broker_license' => 'TX-3', 'license_state' => 'TX'])->assertSessionHasNoErrors();
    app(Seats::class)->approve((int) DB::table('seat_applications')->where('team_id', $team->id)->latest('id')->value('id'), $this->admin);
    $token = (string) str(Mail::queued(BrokerApprovalMail::class)->last()->link)->after('/broker/');
    $this->post('/logout');
    $this->get("/broker/{$token}")->assertInertia(fn ($p) => $p->where('formsNeeded', ['Texas']));
    $this->post("/broker/{$token}/approve", ['signed_name' => 'Sam Lee', 'consent' => true])->assertSessionHasErrors('form');
    // Meanwhile Houston (Texas) is closed for referrals.
    $this->actingAs($this->sender->leader)->post('/app/send', ($this->payload)($this->cities[3], ['agreement_name' => 'J', 'agreement_consent' => true, 'agreement_hash' => str_repeat('a', 64)]))
        ->assertSessionHasErrors('city_id');
    expect(session('errors')->first('city_id'))->toContain('isn’t open for referrals yet');
});

it('lets an admin upload a state or city form in one step, see which states are waiting, and retire one', function () {
    DB::table('referral_forms')->where('state_code', 'TX')->update(['status' => 'retired']);
    $this->actingAs($this->admin)->get('/admin/referral-forms')->assertOk()->assertInertia(fn ($p) => $p->component('admin/ReferralForms')
        ->where('states', fn ($s) => collect($s)->firstWhere('code', 'TX')['teams'] === 1 && collect($s)->firstWhere('code', 'TX')['forms'] === [])
        ->where('cities', fn ($c) => collect($c)->contains('state', 'TX')));
    $this->post('/admin/referral-forms', ['state' => 'TX', 'brokerage' => 'Texas REALTORS form', 'industries' => ReferralForms::industries(), 'file' => UploadedFile::fake()->create('x.docx', 10)])
        ->assertSessionHasErrors('file');
    $this->post('/admin/referral-forms', ['state' => 'TX', 'brokerage' => 'Texas REALTORS form', 'industries' => ReferralForms::industries(), 'file' => pdfFile('tx.pdf')])
        ->assertSessionHas('status', 'referral-form-uploaded');
    $this->post('/admin/referral-forms', ['state' => 'TX', 'city_id' => $this->cities[3]->id, 'brokerage' => 'Houston Board form', 'industries' => ReferralForms::industries(), 'file' => pdfFile('hou.pdf')])
        ->assertSessionHas('status', 'referral-form-uploaded');
    $this->post('/admin/referral-forms', ['state' => 'UT', 'city_id' => $this->cities[3]->id, 'brokerage' => 'x', 'industries' => ReferralForms::industries(), 'file' => pdfFile()])->assertSessionHasErrors('city_id');
    $seat = Referral::query()->getModel()->newQuery()->getConnection()->table('seats')->where(['group_id' => $this->g->id, 'primary_team_id' => $this->receiver->id])->first();
    $form = ReferralForms::for($this->g->industry, App\Domains\Network\Seats\Models\Seat::query()->findOrFail($seat->id));
    expect($form->brokerage_name)->toBe('Houston Board form'); // the city's own form wins
    $this->post("/admin/referral-forms/{$form->id}/retire")->assertSessionHas('status', 'referral-form-retired');
    expect(ReferralForms::for($this->g->industry, App\Domains\Network\Seats\Models\Seat::query()->findOrFail($seat->id))->brokerage_name)->toBe('Texas REALTORS form');
    $staff = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $this->actingAs($staff)->get('/admin/referral-forms')->assertForbidden();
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
        ->and($p['sections'][2]['text'])->toContain('the Texas referral form provided by Bayou Realty')->and($p['form']['brokerage'])->toBe('Bayou Realty');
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
    $a = ($this->ag)($r);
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
