<?php

declare(strict_types=1);

namespace App\Domains\Network\Groups\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Groups\OwnerCities;
use App\Domains\Seo\SeoData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The owner's (and assistant's) invite page: every city of the network, open ones first, one click to invite a pro. */
final class OwnerInviteController
{
    public function __invoke(Request $request, Group $group): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($group->isRunBy($user), 403);

        return Inertia::render('app/group/Invite', [
            'group' => ['slug' => $group->slug, 'name' => $group->name],
            'owner' => $group->isOwnedBy($user),
            'cities' => OwnerCities::board($group),
            'inviteNote' => $request->session()->get('inviteNote'),
            'seo' => SeoData::private('Invite pros to cities')->toArray(),
        ]);
    }
}
