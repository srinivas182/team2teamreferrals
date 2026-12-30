<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups\Helpers;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Owners (and HQ) add co-owners and network assistants; the invited person accepts from the email. */
final class NetworkHelpersController
{
    public function __construct(private readonly NetworkHelpers $helpers) {}

    public function invite(Request $request, Group $group): RedirectResponse
    {
        $by = $this->manager($request, $group);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'], 'last_name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::in(array_keys(NetworkHelpers::ROLES))],
        ]);
        $this->helpers->invite($group, (string) $data['first_name'], (string) $data['last_name'], (string) $data['email'], (string) $data['role'], $by);

        return back()->with('status', 'helper-invited');
    }

    public function remove(Request $request, Group $group, string $user): RedirectResponse
    {
        $by = $this->manager($request, $group);
        $this->helpers->remove($group, User::query()->where('ulid', $user)->firstOrFail(), $by);

        return back()->with('status', 'helper-removed');
    }

    public function revoke(Request $request, Group $group, int $invite): RedirectResponse
    {
        $this->manager($request, $group);
        $this->helpers->revoke($group, $invite);

        return back()->with('status', 'helper-invite-cancelled');
    }

    public function show(Request $request, string $token): Response
    {
        if ($request->user() === null) {
            $request->session()->put('url.intended', url('/network-invites/'.$token));
        }
        $invite = $this->helpers->find($token);
        $group = $invite !== null ? Group::query()->find((int) $invite->group_id) : null;
        if ($invite !== null && $request->user() === null) {
            $request->session()->put('register_prefill', ['email' => (string) $invite->email, 'first_name' => (string) $invite->first_name, 'last_name' => (string) $invite->last_name]);
        }

        return Inertia::render('NetworkInvitation', [
            'invite' => $invite !== null && $group !== null ? ['token' => $token, 'email' => (string) $invite->email, 'network' => $group->name, 'role' => (string) $invite->role, 'roleName' => NetworkHelpers::ROLES[(string) $invite->role] ?? ''] : null,
            'seo' => (new SeoData(title: 'Help run a network', description: 'Team to Team Referrals', index: false))->toArray(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $group = $this->helpers->accept($token, $user);

        return redirect('/app/group/'.$group->slug)->with('status', 'helper-joined');
    }

    /** Owners and co-owners manage the network's people; so does HQ staff with groups.manage. */
    private function manager(Request $request, Group $group): User
    {
        /** @var User $u */
        $u = $request->user();
        abort_unless($group->isOwnedBy($u) || ($u->isStaff() && $u->can('groups.manage')), 403);

        return $u;
    }
}
