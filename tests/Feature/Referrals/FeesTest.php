<?php

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\InAppNotification;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Agreements\Agreements;
use App\Domains\Network\Industries\Templates\IndustryTemplates;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use App\Domains\Referrals\Closing;
use App\Domains\Referrals\Pipeline;
use App\Domains\Referrals\Referral;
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
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
    $this->owner = User::factory()->create();
});

/** Two teams in a network and one accepted referral; returns [referral, sender team, receiver team]. */
function deal($test, string $slug): array
{
    $g = Group::where('slug', $slug)->firstOrFail();
    $g->owners()->syncWithoutDetaching([$test->owner->id]);
    $ag = app(Agreements::class);
    $ag->save($g->industry, $ag->current($g->industry)['clauses'], null);
    $ag->approve($g->industry, null, 'J. Counsel', 'ok');
    $s = app(Seats::class);
    $a = tap(Team::forLeader(User::factory()->create(['first_name' => 'Jordan', 'last_name' => 'Hale'])))->update(['name' => 'Sender Co']);
    $b = tap(Team::forLeader(User::factory()->create(['first_name' => 'Chris', 'last_name' => 'Delgado'])))->update(['name' => 'Receiver Co']);
    $s->approve($s->apply($g, $a, $test->cities[0], 'L', null), null);
    $s->approve($s->apply($g, $b, $test->cities[1], 'L', null), null);
    $ans = [];
    foreach (app(IndustryTemplates::class)->resolve('form', $g->industry, $g->id)['body'] as $f) {
        $ans[$f['key']] = match ($f['type']) {
            'choice' => $f['options'][0], 'multi_choice' => [$f['options'][0]], 'boolean' => true, 'number' => '5', 'date' => now()->addMonth()->toDateString(), default => 'Text'
        };
    }
    $r = app(Referrals::class)->send($a->leader, $g->fresh(), $test->cities[1], [...$ans, 'client_name' => 'Tom Brennan', 'client_phone' => '+14355550100'], true, null)['referral'];

    return [$r, $a, $b, $g];
}

function closeWon(Referral $r, Team $b, Team $a, float $earnings = 5000): void
{
    // B sells a $100,000 home and earns a $5,000 commission.
    app(Pipeline::class)->move($r->fresh(), $b->leader, 'won', null, ['closing_date' => '2026-12-20', 'closing_value' => 100000, 'earnings' => $earnings]);
    app(Closing::class)->confirm($r->fresh(), $a->leader);
}

it('lets owners set a default fee in open industries only, stated in the agreement', function () {
    [$r, $a, $b, $g] = deal($this, 'solar-installers-network');
    $this->actingAs($this->owner)->post('/app/group/solar-installers-network/fee', ['type' => 'percent', 'value' => 95, 'due_days' => 10])->assertSessionHasErrors('value');
    $this->post('/app/group/solar-installers-network/fee', ['type' => 'percent', 'value' => 25, 'due_days' => 10])->assertSessionHas('status', 'fee-default-saved');
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    $text = implode(' ', array_column(json_decode((string) DB::table('referral_agreements')->value('sections'), true), 'text'));
    expect($text)->toContain('pay the referring party 25% of the gross earnings the receiving party receives from this referral (for example, its commission)')->not->toContain('closing value');
    Group::where('slug', 'mortgage-lenders-circle')->firstOrFail()->owners()->attach($this->owner->id);
    $this->post('/app/group/mortgage-lenders-circle/fee', ['type' => 'percent', 'value' => 10, 'due_days' => 10])->assertSessionHasErrors('type');
});

it('agrees a different fee for one referral before signing, and regenerates the agreement', function () {
    [$r, $a, $b, $g] = deal($this, 'solar-installers-network');
    $this->actingAs($this->owner)->post('/app/group/solar-installers-network/fee', ['type' => 'percent', 'value' => 25, 'due_days' => 10]);
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    $url = "/app/referrals/{$r->ulid}";
    $this->actingAs($b->leader)->post("{$url}/fee", ['type' => 'flat', 'value' => 750])->assertSessionHas('status', 'fee-proposed');
    $this->post("{$url}/fee/accept")->assertStatus(422); // can't accept your own proposal
    $this->actingAs($a->leader)->post("{$url}/fee/accept")->assertSessionHas('status', 'fee-agreed');
    expect($r->fresh()->fee_type)->toBe('flat')->and((string) DB::table('referral_agreements')->value('sections'))->toContain('$750.00 per referral that closes');

    $this->post("{$url}/sign", ['name' => 'Jordan Hale', 'consent' => true]);
    $this->post("{$url}/fee", ['type' => 'percent', 'value' => 30])->assertSessionHasErrors('value');
});

it('bases the fee on the receiving team’s earnings, and the referring team keeps all of it', function () {
    [$r, $a, $b, $g] = deal($this, 'solar-installers-network');
    // The group's fee: 30% of the receiving team's earnings. The platform takes no share of it.
    $this->actingAs($this->owner)->post('/app/group/solar-installers-network/fee', ['type' => 'percent', 'value' => 30, 'due_days' => 10]);
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    expect(fn () => app(Pipeline::class)->move($r->fresh(), $b->leader, 'won', null, ['closing_date' => '2026-12-20', 'closing_value' => 100000]))->toThrow(Illuminate\Validation\ValidationException::class);
    closeWon($r, $b, $a);
    $fee = DB::table('referral_fees')->first();
    expect((int) $fee->basis_cents)->toBe(500000)->and((int) $fee->amount_cents)->toBe(150000)->and((int) $fee->platform_fee_cents)->toBe(0)
        ->and($fee->platform_fee_status)->toBe('none')->and((int) $fee->payer_team_id)->toBe($b->id)->and($fee->due_on)->toBe(now()->addDays(10)->toDateString());
    Storage::disk('private')->assertExists($fee->statement_path);
    Notification::assertSentTo($b->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'Referral fee due: $1,500.00'));
    Notification::assertSentTo($a->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'Referral fee: $1,500.00') && ! str_contains($n->body, 'Platform fee'));

    $this->actingAs($a->leader)->post("/app/earnings/{$fee->id}/paid")->assertForbidden();
    $this->actingAs($b->leader)->post("/app/earnings/{$fee->id}/paid", ['reference' => 'ACH 4417'])->assertSessionHas('status', 'fee-paid');
    $this->actingAs($a->leader)->post("/app/earnings/{$fee->id}/received")->assertSessionHas('status', 'fee-received');
    expect(DB::table('referral_fees')->value('status'))->toBe('received')->and(DB::table('invoices')->count())->toBe(0); // nothing billed on it
    $this->get('/app/earnings')->assertInertia(fn ($p) => $p->component('app/Earnings')->where('fees.0.incoming', true)->missing('fees.0.platformFee')
        ->where('totals.receivedThisYear', 1500)->missing('totals.platformOwed'));
    $this->get("/app/earnings/{$fee->id}/statement.pdf")->assertOk();
    $this->actingAs(User::factory()->create())->get("/app/earnings/{$fee->id}/statement.pdf")->assertNotFound();
    $csv = $this->actingAs($a->leader)->get('/app/earnings/export.csv?month='.now()->format('Y-m'))->assertOk()->getContent();
    expect($csv)->toContain('Receiving team earnings')->toContain('5000.00,1500.00,')->not->toContain('Platform fee')->toContain('ACH 4417');
});

it('reminds the payer on the due date and a week later, once each', function () {
    [$r, $a, $b] = deal($this, 'solar-installers-network');
    $this->actingAs($this->owner)->post('/app/group/solar-installers-network/fee', ['type' => 'flat', 'value' => 500, 'due_days' => 5]);
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    closeWon($r, $b, $a);
    $count = fn (string $w) => Notification::sent($b->leader, InAppNotification::class)->filter(fn ($n) => str_starts_with($n->title, $w))->count();
    $this->travel(5)->days();
    Artisan::call('t2t:performance');
    Artisan::call('t2t:performance');
    $this->travel(7)->days();
    Artisan::call('t2t:performance');
    expect($count('Due today'))->toBe(1)->and($count('Overdue'))->toBe(1);
});

it('emails the statement to both teams, and escalates an unpaid fee at 14 and 30 days', function () {
    Illuminate\Support\Facades\Mail::fake();
    [$r, $a, $b, $g] = deal($this, 'solar-installers-network');
    $this->actingAs($this->owner)->post('/app/group/solar-installers-network/fee', ['type' => 'flat', 'value' => 500, 'due_days' => 5]);
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    closeWon($r, $b, $a);
    foreach ([[$b->leader->email, 'payer'], [$a->leader->email, 'payee']] as [$to, $side]) {
        Illuminate\Support\Facades\Mail::assertQueued(App\Domains\Referrals\FeeStatementMail::class, fn ($m) => $m->hasTo($to) && $m->side === $side && $m->amountCents === 50000 && count($m->attachments()) === 1);
    }
    $titles = fn ($u) => Notification::sent($u, InAppNotification::class)->map(fn ($n) => $n->title);
    // A missed run doesn't send two at once: day 20 sends only the 14-day step.
    $this->travel(5 + 20)->days();
    Artisan::call('t2t:performance');
    expect($titles($b->leader)->filter(fn ($t) => str_starts_with($t, '20 days overdue'))->count())->toBe(1)
        ->and($titles($b->leader)->filter(fn ($t) => str_starts_with($t, 'Overdue:'))->count())->toBe(0)
        ->and($titles($a->leader)->filter(fn ($t) => str_starts_with($t, 'Still unpaid'))->count())->toBe(1)
        ->and($titles($this->owner)->filter(fn ($t) => str_contains($t, 'overdue'))->count())->toBe(0);
    $this->travel(10)->days();
    Artisan::call('t2t:performance');
    Artisan::call('t2t:performance');
    expect($titles($b->leader)->filter(fn ($t) => str_starts_with($t, '30 days overdue'))->count())->toBe(1)
        ->and($titles($this->owner)->filter(fn ($t) => str_contains($t, 'A referral fee is 30 days overdue'))->count())->toBe(1);
});

it('never creates fees in restricted industries', function () {
    [$r, $a, $b] = deal($this, 'mortgage-lenders-circle');
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    closeWon($r, $b, $a);
    expect(DB::table('referral_fees')->count())->toBe(0);
    $this->actingAs($a->leader)->get("/app/referrals/{$r->ulid}")->assertInertia(fn ($p) => $p->where('fee', null));
});

it('asks the referring team for its W-9 ahead of time, keeps the TIN encrypted, and shows it only to the paying side', function () {
    [$r, $a, $b, $g] = deal($this, 'solar-installers-network');
    $this->actingAs($this->owner)->post('/app/group/solar-installers-network/fee', ['type' => 'percent', 'value' => 30, 'due_days' => 10]);
    // Accepting a referral with a fee asks the referring team for its W-9 in advance.
    app(Referrals::class)->accept($r->fresh(), $b->leader);
    Notification::assertSentTo($a->leader, InAppNotification::class, fn ($n) => str_contains($n->title, 'W-9') && str_contains((string) $n->url, '/app/tax-form'));
    $this->actingAs($a->leader)->get('/app/tax-form')->assertOk()->assertInertia(fn ($p) => $p->component('app/TaxForm')->where('teamForm', null)->where('brokerage', null)->where('canAct', true));
    // Fill in: validation, then a signed substitute W-9.
    $w9 = ['legal_name' => 'Sender Co LLC', 'tax_class' => 'llc_s', 'tin_type' => 'ein', 'tin' => '12-3456789', 'address' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'signed_name' => 'Jordan Hale'];
    $this->post('/app/tax-form', [...$w9, 'tin' => '12-34'])->assertSessionHasErrors(['tin', 'certify']);
    $this->post('/app/tax-form', [...$w9, 'certify' => true])->assertSessionHas('status', 'w9-saved');
    $row = DB::table('tax_forms')->first();
    expect($row->owner_type)->toBe('team')->and((int) $row->owner_id)->toBe($a->id)->and($row->tin)->not->toContain('3456789')->and($row->tin_last4)->toBe('6789')
        ->and(Illuminate\Support\Facades\Crypt::decryptString($row->tin))->toBe('123456789')
        ->and(Storage::disk('private')->get($row->file_path))->not->toStartWith('%PDF');
    $this->get('/app/tax-form')->assertInertia(fn ($p) => $p->where('teamForm.tin', '**-***6789')->where('teamForm.legalName', 'Sender Co LLC'));
    expect($this->get("/app/tax-forms/{$row->id}.pdf")->assertOk()->headers->get('Content-Type'))->toBe('application/pdf');
    // The paying team sees it once a fee exists; anyone else gets nothing.
    $this->post('/logout');
    $this->actingAs($b->leader)->get("/app/tax-forms/{$row->id}.pdf")->assertNotFound();
    closeWon($r, $b, $a);
    $fee = DB::table('referral_fees')->first();
    $this->get('/app/earnings')->assertInertia(fn ($p) => $p->where('fees.0.w9', (int) $row->id));
    $this->get("/app/tax-forms/{$row->id}.pdf")->assertOk();
    expect(DB::table('activity_log')->where('event', 'w9-opened')->count())->toBe(2);
    $this->post('/logout');
    $this->actingAs(User::factory()->create())->get("/app/tax-forms/{$row->id}.pdf")->assertNotFound();
    // A new W-9 replaces the old one.
    $this->post('/logout');
    $this->actingAs($a->leader)->post('/app/tax-form/team/upload', ['legal_name' => 'Sender Co LLC', 'file' => pdfFile('w9.pdf')])->assertSessionHas('status', 'w9-saved');
    expect(DB::table('tax_forms')->where('status', 'active')->count())->toBe(1)->and(DB::table('tax_forms')->where('status', 'active')->value('source'))->toBe('upload');
    // Year end: the payer gets a summary by payee, the payee what it was paid; each once.
    $this->post('/logout');
    $this->actingAs($b->leader)->post("/app/earnings/{$fee->id}/paid", ['reference' => 'ACH 1']);
    $year = (int) now()->year;
    $this->travelTo(($year + 1).'-01-05 10:05:00');
    Notification::fake();
    Artisan::call('t2t:brokers:tick');
    Artisan::call('t2t:brokers:tick');
    Notification::assertSentToTimes($b->leader, InAppNotification::class, 1);
    Notification::assertSentTo($b->leader, InAppNotification::class, fn ($n) => str_contains($n->title, "Your {$year} referral fees paid") && str_contains($n->body, 'Sender Co: $1,500.00, W-9 on file.') && str_contains($n->body, '1099-NEC'));
    Notification::assertSentTo($a->leader, InAppNotification::class, fn ($n) => str_contains($n->title, "Your {$year} referral fees received: \$1,500.00"));
    $this->actingAs($b->leader)->get('/app/earnings')->assertInertia(fn ($p) => $p->where('paidYears', [$year]));
    $csv = $this->get("/app/earnings/paid-{$year}.csv")->assertOk()->getContent();
    expect($csv)->toContain('"Sender Co",Team,"Sender Co LLC",,,1,1500.00,No')->not->toContain('123456789');
});

it('uses the 2026 1099 threshold of $2,000', function () {
    expect(App\Domains\Referrals\Tax\TaxForms::thresholdCents(2025))->toBe(60000)->and(App\Domains\Referrals\Tax\TaxForms::thresholdCents(2026))->toBe(200000)
        ->and(App\Domains\Referrals\Tax\TaxForms::thresholdNote(2026))->toContain('$2,000');
});
