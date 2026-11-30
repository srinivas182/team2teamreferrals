<?php

declare(strict_types=1);

namespace App\Domains\Network\Teams;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Visibility;
use App\Domains\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The team report page (leader and assistants): referrals out and in, where each stands, who has it, and what changed
 * in the last day. Filters: period, network and team member.
 */
final class TeamReportController
{
    public function __invoke(Request $request, TeamReport $report): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $team = Team::of($user);
        abort_unless($team !== null && Visibility::seesAll($team, $user), 403, 'The team report is for your team leader and assistants.');
        $groups = DB::table('groups')->whereIn('id', DB::table('referrals')->where('sender_team_id', $team->id)->orWhere('receiver_team_id', $team->id)->distinct()->pluck('group_id')
            ->merge(DB::table('seats')->where('primary_team_id', $team->id)->pluck('group_id')))->orderBy('name')->get(['id', 'slug', 'name']);
        $members = $team->members()->orderBy('first_name')->get()->push($team->leader)->unique('id')->values();
        $group = $groups->firstWhere('slug', (string) $request->query('network'));
        $member = $members->firstWhere('ulid', (string) $request->query('member'));
        $days = (int) $request->query('days', '30');
        $filters = ['days' => in_array($days, TeamReport::PERIODS, true) ? $days : 30, 'group' => $group?->id, 'member' => $member?->id];

        return Inertia::render('app/TeamReport', [
            'team' => $team->name,
            'report' => $report->build($team, $filters),
            'filters' => ['days' => $filters['days'], 'network' => $group?->slug, 'member' => $member?->ulid],
            'periods' => TeamReport::PERIODS,
            'networks' => $groups->map(fn ($g) => ['slug' => $g->slug, 'name' => $g->name])->values(),
            'members' => $members->map(fn (User $m) => ['id' => $m->ulid, 'name' => $m->name])->values(),
            'seo' => SeoData::private('Team report')->toArray(),
        ]);
    }
}
