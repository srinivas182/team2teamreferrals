<?php

use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Push\PushSender;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Network\Seats\Seats;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Notification::fake();
    app()->instance(PushSender::class, new class implements PushSender
    {
        public function send(User $user, string $title, string $body, ?string $url): int
        {
            return 0;
        }
    });
    $this->admin = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $this->admin->assignRole(Permissions::SUPER_ADMIN);
    $this->solar = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
});

it('opens only real estate for launch, and lets admin switch networks live or back to draft in bulk', function () {
    $re = Group::query()->whereHas('industry', fn ($q) => $q->where('slug', 'real-estate'))->where('is_launch', true)->firstOrFail();
    DB::table('industries')->where('id', $re->industry_id)->update(['status' => 'live']);
    Group::query()->where('is_private', false)->update(['status' => 'live']);
    (require base_path('database/migrations/2027_02_26_000000_open_real_estate_only.php'))->up();
    expect(Group::query()->listed()->pluck('industry_id')->unique()->all())->toBe([$re->industry_id])->and($re->fresh()->status)->toBe('live');
    // Members see only those, with categories to filter by.
    $this->actingAs(User::factory()->create())->get('/app/groups')->assertInertia(fn ($p) => $p->where('groups', fn ($g) => collect($g)->pluck('family')->unique()->count() === 1
        && collect($g)->every(fn ($x) => $x['live'])));
    // Admin: back to draft and live again in bulk; an industry that isn't approved can't go live.
    DB::table('industries')->where('id', $this->solar->industry_id)->update(['status' => 'draft']);
    $this->post('/logout');
    $this->actingAs($this->admin)->post('/admin/groups/bulk-status', ['groups' => [$re->slug], 'status' => 'draft'])->assertSessionHas('status', 'bulk-status');
    expect($re->fresh()->status)->toBe('draft');
    $this->post('/admin/groups/bulk-status', ['groups' => [$re->slug, $this->solar->slug], 'status' => 'live'])->assertSessionHas('bulkNote', fn ($n) => str_contains($n, '1 live') && str_contains($n, $this->solar->name));
    expect($re->fresh()->status)->toBe('live')->and($this->solar->fresh()->status)->toBe('draft');
    $this->post('/logout');
    $this->actingAs(User::factory()->create())->post('/admin/groups/bulk-status', ['groups' => [$re->slug], 'status' => 'draft'])->assertForbidden();
});

it('keeps draft networks out of claiming, and gives a link that takes a new pro straight to claiming a city', function () {
    $member = User::factory()->create();
    $this->actingAs($member)->get("/app/groups/{$this->solar->slug}/apply")->assertNotFound();
    $this->post("/app/groups/{$this->solar->slug}/apply", ['city_id' => $this->cities[2]->id, 'license_number' => 'L'])->assertNotFound();
    $this->post('/logout');
    // Staff can open a draft network to try it.
    $this->actingAs($this->admin)->get("/app/groups/{$this->solar->slug}/apply")->assertOk();
    $this->post('/logout');
    // The link: a draft network isn't open; a live one sends a visitor to sign up, then to the claim form, crediting the inviter.
    $this->get('/claim/'.$this->solar->slug)->assertRedirect('/groups');
    $this->solar->update(['status' => 'live']);
    $inviter = Team::forLeader(User::factory()->create());
    $this->get('/claim/'.$this->solar->slug.'?ref='.$inviter->invite_code.'&city='.$this->cities[2]->id)->assertRedirect('/register?network='.$this->solar->slug)
        ->assertSessionHas('invite_code', $inviter->invite_code)->assertSessionHas('url.intended', url('/app/groups/'.$this->solar->slug.'/apply?city='.$this->cities[2]->id));
    $this->actingAs($member)->get('/claim/'.$this->solar->slug)->assertRedirect('/app/groups/'.$this->solar->slug.'/apply');
    // Where it's shared from: the team's Invites page (networks it's in), and the owner's and admin's network pages.
    app(Seats::class)->approve(app(Seats::class)->apply($this->solar, $inviter, $this->cities[1], 'L', null), null);
    $this->post('/logout');
    $this->actingAs($inviter->leader)->get('/app/invites')->assertInertia(fn ($p) => $p->where('claimLinks.0.url', url('/claim/'.$this->solar->slug.'?ref='.$inviter->invite_code)));
    $this->post('/logout');
    $this->actingAs($this->admin)->get('/admin/groups/'.$this->solar->slug)->assertInertia(fn ($p) => $p->where('group.claimLink', url('/claim/'.$this->solar->slug)));
});

it('features premium teams: first in the directory, a profile badge, and first among nearby teams about as close', function () {
    $this->solar->update(['status' => 'live']);
    $mk = function (string $name, int $city) {
        $t = Team::forLeader(User::factory()->create());
        $t->forceFill(['name' => $name, 'profile_public' => true])->save();
        app(Seats::class)->approve(app(Seats::class)->apply($this->solar, $t, $this->cities[$city], 'L', null), null);

        return $t->fresh();
    };
    $a = $mk('Aardvark Solar', 1);
    $z = $mk('Zion Solar', 2);
    DB::table('teams')->where('id', $z->id)->update(['premium_since' => now()]);
    $this->actingAs($a->leader)->get('/app/directory')->assertInertia(fn ($p) => $p->where('teams.0.name', 'Zion Solar')->where('teams.0.featured', true)->where('teams.1.featured', false));
    $this->get('/t/'.$z->slug)->assertInertia(fn ($p) => $p->where('team.featured', true));
    $this->get('/t/'.$a->slug)->assertInertia(fn ($p) => $p->where('team.featured', false));
    // Nearby matches: distance first, in bands; within a band the premium team leads.
    $rows = [['team' => 'Near', 'miles' => 3, 'featured' => false, 'score' => 90], ['team' => 'Prem', 'miles' => 8, 'featured' => true, 'score' => 50], ['team' => 'Far', 'miles' => 40, 'featured' => true, 'score' => 99]];
    expect(array_column(App\Domains\Referrals\Assist\Matches::order($rows), 'team'))->toBe(['Prem', 'Near', 'Far']);
});

it('takes someone who signs up from /register?network= straight to that network’s claim form', function () {
    $this->get('/register?network='.$this->solar->slug)->assertInertia(fn ($p) => $p->where('network', null))->assertSessionMissing('url.intended');
    $this->solar->update(['status' => 'live']);
    $this->get('/register?network='.$this->solar->slug)->assertInertia(fn ($p) => $p->where('network', $this->solar->name));
    $this->post('/register', ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana@example.test', 'phone' => '+15125550142', 'password' => 'a-Strong-pass-2026!', 'password_confirmation' => 'a-Strong-pass-2026!', 'terms' => true])
        ->assertRedirect(url('/app/groups/'.$this->solar->slug.'/apply'));
});

it('publishes default Terms and Privacy pages, and old /legal/ links redirect to them', function () {
    $this->get('/terms')->assertNotFound();
    expect(App\Domains\Content\ContentPack::installLegal())->toBe(2)->and(App\Domains\Content\ContentPack::installLegal())->toBe(0);
    $this->get('/terms')->assertOk();
    $this->get('/privacy')->assertOk();
    $this->get('/legal/terms')->assertRedirect('/terms')->assertStatus(301);
    $this->get('/legal/privacy')->assertRedirect('/privacy')->assertStatus(301);
});
