<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups\Helpers;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * The people who run a network with its owner: co-owners (full owner powers) and assistants (city board, invitations,
 * applications). Owners and HQ invite them by email; the invitation is accepted by the person it was sent to.
 */
final class NetworkHelpers
{
    public const DAYS = 14;

    public const ROLES = ['co_owner' => 'Co-owner', 'assistant' => 'Network assistant'];

    public function invite(Group $group, string $first, string $last, string $email, string $role, User $by): void
    {
        $email = mb_strtolower(trim($email));
        $existing = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        if ($existing !== null && $group->isRunBy($existing)) {
            throw ValidationException::withMessages(['email' => 'This person already helps run this network.']);
        }
        // A fresh invitation replaces any still waiting for the same address.
        DB::table('group_helper_invites')->where(['group_id' => $group->id, 'status' => 'pending'])->whereRaw('lower(email) = ?', [$email])->update(['status' => 'revoked', 'updated_at' => now()]);
        $token = Str::random(48);
        DB::table('group_helper_invites')->insert(['group_id' => $group->id, 'email' => $email, 'first_name' => mb_substr(trim($first), 0, 60), 'last_name' => mb_substr(trim($last), 0, 60),
            'role' => $role, 'token_hash' => hash('sha256', $token), 'invited_by' => $by->id, 'status' => 'pending', 'expires_at' => now()->addDays(self::DAYS), 'created_at' => now(), 'updated_at' => now()]);
        Mail::to($email)->queue(new NetworkHelperInviteMail([
            'first' => trim($first), 'inviter' => $by->name, 'network' => $group->name, 'role' => $role, 'url' => url('/network-invites/'.$token),
            'expires' => now()->addDays(self::DAYS)->toFormattedDateString(), 'company' => \App\Domains\Content\Tokens::company()['company_legal_name'],
        ]));
        activity('groups')->performedOn($group)->causedBy($by)->event('helper-invited')->withProperties(['role' => $role])->log('Network helper invited');
    }

    public function find(string $token): ?stdClass
    {
        /** @var stdClass|null */
        return DB::table('group_helper_invites')->where('token_hash', hash('sha256', $token))->where('status', 'pending')->where('expires_at', '>', now())->first();
    }

    /** Accept as the person the invitation was sent to; returns the network. */
    public function accept(string $token, User $user): Group
    {
        $invite = $this->find($token);
        if ($invite === null) {
            throw ValidationException::withMessages(['invite' => 'This invitation has expired or was already used.']);
        }
        if (mb_strtolower((string) $user->email) !== mb_strtolower((string) $invite->email)) {
            throw ValidationException::withMessages(['invite' => 'This invitation was sent to '.$invite->email.'. Sign in with that email to accept it.']);
        }
        $group = Group::query()->findOrFail((int) $invite->group_id);
        DB::transaction(function () use ($invite, $group, $user) {
            $role = (string) $invite->role;
            if ($role === 'co_owner') {
                $group->owners()->syncWithoutDetaching([$user->id => ['added_by' => $invite->invited_by]]);
                $group->assistants()->detach($user->id);
            } elseif (! $group->isOwnedBy($user)) {
                $group->assistants()->syncWithoutDetaching([$user->id => ['added_by' => $invite->invited_by]]);
            }
            DB::table('group_helper_invites')->where('id', $invite->id)->update(['status' => 'accepted', 'accepted_at' => now(), 'updated_at' => now()]);
        });
        self::forgetRole($user);
        activity('groups')->performedOn($group)->causedBy($user)->event('helper-joined')->withProperties(['role' => $invite->role])->log('Network helper joined');

        return $group;
    }

    /** Remove a co-owner or assistant. The last owner can't be removed (HQ adds or removes owners from admin). */
    public function remove(Group $group, User $user, User $by): void
    {
        if ($group->isOwnedBy($user)) {
            if ($group->owners()->count() <= 1) {
                throw ValidationException::withMessages(['helper' => 'A network keeps at least one owner.']);
            }
            $group->owners()->detach($user->id);
        }
        $group->assistants()->detach($user->id);
        self::forgetRole($user);
        activity('groups')->performedOn($group)->causedBy($by)->event('helper-removed')->withProperties(['user' => $user->ulid])->log('Network helper removed');
    }

    /**
     * Whether this person runs a network: 'owner' (owner or co-owner), 'assistant', or null. Cached briefly, because
     * every page's menu asks; changes to owners or assistants clear it.
     */
    public static function roleOf(User $user): ?string
    {
        /** @var string $role */
        $role = \Illuminate\Support\Facades\Cache::remember('network-role:'.$user->id, 600, function () use ($user) {
            $r = DB::selectOne('select exists(select 1 from group_owners where user_id = ?) as o, exists(select 1 from group_assistants where user_id = ?) as a', [$user->id, $user->id]);

            return $r !== null && (int) $r->o === 1 ? 'owner' : ($r !== null && (int) $r->a === 1 ? 'assistant' : '');
        });

        return $role !== '' ? $role : null;
    }

    public static function forgetRole(User $user): void
    {
        \Illuminate\Support\Facades\Cache::forget('network-role:'.$user->id);
    }

    public function revoke(Group $group, int $inviteId): void
    {
        DB::table('group_helper_invites')->where(['id' => $inviteId, 'group_id' => $group->id, 'status' => 'pending'])->update(['status' => 'revoked', 'updated_at' => now()]);
    }

    /**
     * @return array{people: list<array{id: string, name: string, email: string, role: string}>, pending: list<array{id: int, name: string, email: string, role: string, expires: string}>}
     */
    public function list(Group $group): array
    {
        $people = [];
        foreach ($group->owners()->orderBy('first_name')->get() as $u) {
            $people[] = ['id' => (string) $u->ulid, 'name' => (string) $u->name, 'email' => (string) $u->email, 'role' => 'owner'];
        }
        foreach ($group->assistants()->orderBy('first_name')->get() as $u) {
            $people[] = ['id' => (string) $u->ulid, 'name' => (string) $u->name, 'email' => (string) $u->email, 'role' => 'assistant'];
        }
        $pending = DB::table('group_helper_invites')->where(['group_id' => $group->id, 'status' => 'pending'])->where('expires_at', '>', now())->orderByDesc('id')->get()
            ->map(fn ($i) => ['id' => (int) $i->id, 'name' => trim($i->first_name.' '.$i->last_name), 'email' => (string) $i->email, 'role' => (string) $i->role, 'expires' => substr((string) $i->expires_at, 0, 10)])->values()->all();

        return ['people' => $people, 'pending' => array_values($pending)];
    }
}
