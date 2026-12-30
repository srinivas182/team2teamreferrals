<?php

use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Helpers\NetworkHelperInviteMail;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Locations\Models\City;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Artisan::call('t2t:locations:import', ['--path' => base_path('tests/fixtures/locations')]);
    Artisan::call('t2t:catalogue:sync');
    Mail::fake();
    Notification::fake();
    $this->group = Group::where('slug', 'solar-installers-network')->firstOrFail();
    $this->owner = User::factory()->create();
    $this->group->owners()->attach($this->owner->id);
    $this->cities = City::where('is_enabled', true)->orderBy('id')->get();
});

/** Invite by email as the owner, then return the accept path from the email. */
function inviteHelper(object $t, string $email, string $role): string
{
    $t->actingAs($t->owner)->post('/app/group/solar-installers-network/helpers', ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => $email, 'role' => $role])
        ->assertSessionHas('status', 'helper-invited');
    $mail = Mail::queued(NetworkHelperInviteMail::class)->last();
    expect($mail->hasTo($email))->toBeTrue();
    $t->post('/logout');

    return (string) parse_url($mail->d['url'], PHP_URL_PATH);
}

it('lets an owner add a network assistant who runs the city board, invitations and applications, and nothing more', function () {
    $path = inviteHelper($this, 'ana@example.test', 'assistant');
    expect(Mail::queued(NetworkHelperInviteMail::class)->last()->render())->toContain('Hi Ana,')->toContain('network assistant');
    // Sign-up starts filled in; accepting needs the invited email.
    $this->get($path)->assertInertia(fn ($p) => $p->component('NetworkInvitation')->where('invite.roleName', 'Network assistant'));
    $this->get('/register')->assertInertia(fn ($p) => $p->where('prefill.email', 'ana@example.test')->where('prefill.first_name', 'Ana'));
    $this->actingAs(User::factory()->create())->post($path.'/accept')->assertSessionHasErrors('invite');
    $ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->actingAs($ana)->post($path.'/accept')->assertRedirect('/app/group/solar-installers-network');
    expect($this->group->isAssistedBy($ana))->toBeTrue()->and($this->group->isOwnedBy($ana))->toBeFalse();
    // What an assistant can do…
    $this->get('/app/group/solar-installers-network')->assertOk()->assertInertia(fn ($p) => $p->where('access', 'assistant')->where('helpers', null)->where('auth.user.network', 'assistant'));
    $this->get('/app/group/solar-installers-network/applications')->assertOk();
    $this->get('/app/group/solar-installers-network/seat-map')->assertOk();
    $this->post('/app/group/solar-installers-network/invites', ['rows' => [['first_name' => 'Ben', 'last_name' => 'Lee', 'email' => 'ben@example.test', 'city_id' => $this->cities[0]->id]]])
        ->assertSessionHas('inviteNote', '1 invitation(s) sent.');
    Notification::assertSentOnDemand(App\Domains\Network\Seats\SeatInviteNotification::class, fn ($n) => $n->inviter === $ana->name);
    $this->get('/app/owner')->assertRedirect('/app/group/solar-installers-network');
    // …and what stays with owners.
    $this->put('/app/group/solar-installers-network/cities', ['limited' => true, 'cities' => []])->assertForbidden();
    $this->get('/app/group/solar-installers-network/referrals')->assertForbidden();
    $this->post('/app/group/solar-installers-network/helpers', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'x@example.test', 'role' => 'assistant'])->assertForbidden();
    $this->get('/app/owner/reports')->assertForbidden();
    // The used invitation is gone.
    $this->post($path.'/accept')->assertSessionHasErrors('invite');
});

it('makes a co-owner a full owner, lists the people, and lets owners remove them but never the last owner', function () {
    $path = inviteHelper($this, 'cy@example.test', 'co_owner');
    $cy = User::factory()->create(['email' => 'cy@example.test']);
    $this->actingAs($cy)->post($path.'/accept');
    expect($this->group->isOwnedBy($cy))->toBeTrue();
    $this->get('/app/group/solar-installers-network')->assertInertia(fn ($p) => $p->where('access', 'owner')->has('helpers.people', 2));
    // A pending invitation shows, and can be cancelled.
    $this->post('/app/group/solar-installers-network/helpers', ['first_name' => 'Dee', 'last_name' => 'Ng', 'email' => 'dee@example.test', 'role' => 'assistant']);
    $id = (int) DB::table('group_helper_invites')->where('email', 'dee@example.test')->value('id');
    $this->get('/app/group/solar-installers-network')->assertInertia(fn ($p) => $p->where('helpers.pending.0.email', 'dee@example.test'));
    $this->delete("/app/group/solar-installers-network/helper-invites/{$id}")->assertSessionHas('status', 'helper-invite-cancelled');
    // Already running the network: no second invitation.
    $this->post('/app/group/solar-installers-network/helpers', ['first_name' => 'O', 'last_name' => 'W', 'email' => $this->owner->email, 'role' => 'assistant'])->assertSessionHasErrors('email');
    $this->delete("/app/group/solar-installers-network/helpers/{$this->owner->ulid}")->assertSessionHas('status', 'helper-removed');
    expect($this->group->isOwnedBy($this->owner))->toBeFalse();
    $this->delete("/app/group/solar-installers-network/helpers/{$cy->ulid}")->assertSessionHasErrors('helper');
});

it('lets HQ add and remove network helpers, and keeps others out', function () {
    $hq = User::factory()->create(['two_factor_secret' => encrypt('S'), 'two_factor_confirmed_at' => now()]);
    $hq->assignRole(Permissions::SUPER_ADMIN);
    $this->actingAs($hq)->post('/app/group/solar-installers-network/helpers', ['first_name' => 'Eve', 'last_name' => 'Ho', 'email' => 'eve@example.test', 'role' => 'assistant'])->assertSessionHas('status', 'helper-invited');
    $this->get('/admin/groups/solar-installers-network')->assertInertia(fn ($p) => $p->where('helpers.pending.0.email', 'eve@example.test'));
    $this->post('/logout');
    $this->actingAs(User::factory()->create())->post('/app/group/solar-installers-network/helpers', ['first_name' => 'Z', 'last_name' => 'Z', 'email' => 'z@example.test', 'role' => 'co_owner'])->assertForbidden();
    $this->get('/app/group/solar-installers-network')->assertForbidden();
});

it('gives owners and assistants an invite page with the city list, reached from the owner menu', function () {
    App\Domains\Network\Groups\GroupCities::save($this->group, true, [$this->cities[0]->id, $this->cities[1]->id]);
    $this->actingAs($this->owner)->get('/app/owner/invite')->assertRedirect('/app/group/solar-installers-network/invite');
    $this->get('/app/group/solar-installers-network/invite')->assertOk()
        ->assertInertia(fn ($p) => $p->component('app/group/Invite')->where('owner', true)->where('cities.counts.open', 2)->where('auth.user.network', 'owner'));
    $path = inviteHelper($this, 'ana@example.test', 'assistant');
    $ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->actingAs($ana)->post($path.'/accept');
    $this->get('/app/owner/invite')->assertRedirect('/app/group/solar-installers-network/invite');
    $this->get('/app/group/solar-installers-network/invite')->assertOk()->assertInertia(fn ($p) => $p->where('owner', false));
    $this->post('/logout');
    $this->actingAs(User::factory()->create())->get('/app/group/solar-installers-network/invite')->assertForbidden();
});
