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
use stdClass;

/**
 * The team report page (leader and assistants): referrals out and in, where each stands, who has it, and what changed
 * in the last day. Filters: period, network and team member.
 */
final class TeamReportController
{
    public function __invoke(Request $request, TeamReport $report): Response
    {
        [$team, $user, $filters, $groups, $members, $group, $member] = $this->context($request);

        return Inertia::render('app/TeamReport', [
            'team' => $team->name,
            'today' => now()->setTimezone($user->timezone ?: 'UTC')->format('l, j F'),
            'report' => $report->build($team, $filters, $user),
            'filters' => ['days' => $filters['days'], 'network' => $group?->slug, 'member' => $member?->ulid],
            'periods' => TeamReport::PERIODS,
            'networks' => $groups->map(fn ($g) => ['slug' => $g->slug, 'name' => $g->name])->values(),
            'members' => $members->map(fn (User $m) => ['id' => $m->ulid, 'name' => $m->name])->values(),
            'seo' => SeoData::private('Team report')->toArray(),
        ]);
    }

    /** The same report as a CSV file (same filters; never client contact details). */
    public function csv(Request $request, TeamReport $report): \Symfony\Component\HttpFoundation\Response
    {
        [$team, $user, $filters] = $this->context($request);
        $name = 'team-report-'.\Illuminate\Support\Str::slug($team->name).'-'.now()->toDateString().'.csv';

        return response(TeamReport::csv($report->build($team, $filters, $user)), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$name}\""]);
    }

    /**
     * The viewer's team, the filters from the query string, and the networks and members to choose from.
     *
     * @return array{0: Team, 1: User, 2: array{days: int, group: ?int, member: ?int}, 3: \Illuminate\Support\Collection<int, stdClass>, 4: \Illuminate\Support\Collection<int, User>, 5: ?stdClass, 6: ?User}
     */
    private function context(Request $request): array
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
        $filters = ['days' => in_array($days, TeamReport::PERIODS, true) ? $days : 30, 'group' => $group !== null ? (int) $group->id : null, 'member' => $member?->id];

        return [$team, $user, $filters, $groups, $members, $group, $member];
    }
}
