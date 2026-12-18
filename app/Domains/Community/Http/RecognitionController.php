<?php

declare(strict_types=1);

namespace App\Domains\Community\Http;

use App\Domains\Community\Badges\Badges;
use App\Domains\Community\Badges\Board;
use App\Domains\Community\Badges\Leaderboards;
use App\Domains\Community\Directory\Specialties;
use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Member directory, badge rules, and network leaderboards. */
final class RecognitionController
{
    /** Teams in the networks this member belongs to, searchable by city, specialty, language and badge. */
    public function directory(Request $request): Response
    {
        $groups = $this->groups($this->user($request));
        $f = $request->validate(['city' => ['nullable', 'string', 'max:80'], 'group' => ['nullable', 'string'], 'specialty' => ['nullable', 'string', 'max:40'], 'language' => ['nullable', 'string', 'max:40'], 'badge' => ['nullable', 'string']]);
        $groupIds = $groups->when($f['group'] ?? null, fn ($c, $slug) => $c->where('slug', $slug))->pluck('id');
        $seats = DB::table('seats')->join('groups', 'groups.id', '=', 'seats.group_id')->whereIn('seats.group_id', $groupIds)->whereNotNull('seats.primary_team_id')
            ->when($f['city'] ?? null, fn ($q, $c) => $q->where('seats.territory_name', 'like', '%'.$c.'%'))->get(['seats.primary_team_id', 'seats.territory_name', 'groups.name']);
        // Premium teams are featured first; then by name.
        $teams = Team::query()->whereIn('id', $seats->pluck('primary_team_id')->unique())->orderByRaw('case when premium_since is null then 1 else 0 end')->orderBy('name')->limit(200)->get()
            ->map(fn (Team $t) => ['name' => $t->name, 'slug' => $t->slug, 'featured' => $t->premium_since !== null, 'cities' => $seats->where('primary_team_id', $t->id)->pluck('territory_name')->unique()->values(),
                'groups' => $seats->where('primary_team_id', $t->id)->pluck('name')->unique()->values(),
                'specialties' => json_decode((string) DB::table('teams')->where('id', $t->id)->value('specialties'), true) ?: [],
                'languages' => json_decode((string) DB::table('teams')->where('id', $t->id)->value('languages'), true) ?: [], 'badges' => Badges::of($t), 'trust' => \App\Domains\Referrals\Trust\TrustScore::stored($t->id)['score'] ?? null])
            ->filter(fn ($t) => empty($f['specialty']) || in_array($f['specialty'], $t['specialties'], true))
            ->filter(fn ($t) => empty($f['language']) || in_array($f['language'], $t['languages'], true))
            ->filter(fn ($t) => empty($f['badge']) || collect($t['badges'])->contains('key', $f['badge']))->values();

        return Inertia::render('app/Directory', [
            'teams' => $teams, 'filters' => $f, 'groups' => $groups->map(fn (Group $g) => ['slug' => $g->slug, 'name' => $g->name])->values(),
            'specialties' => array_values(array_unique(array_merge(...array_map(fn ($fam) => Specialties::forFamily((string) $fam), $groups->map(fn (Group $g) => $g->industry->family)->unique()->all() ?: [null])))),
            'languages' => Specialties::LANGUAGES, 'badges' => collect(Badges::ALL)->map(fn ($b, $k) => ['key' => $k, 'name' => $b['name']])->values(),
            'seo' => SeoData::private('Directory')->toArray(),
        ]);
    }

    /** How every badge is earned and kept, and the ones this team holds now. */
    public function badges(Request $request): Response
    {
        $team = Team::of($this->user($request)) ?? Team::forLeader($this->user($request));

        return Inertia::render('app/Badges', [
            'badges' => collect(Badges::ALL)->map(fn ($b, $k) => ['key' => $k, ...$b])->values(), 'mine' => Badges::of($team), 'windowDays' => Badges::WINDOW_DAYS,
            'seo' => SeoData::private('Badges')->toArray(),
        ]);
    }

    /**
     * Leaderboards: today, this week, this month, this quarter (and all time), for the member's team, a network, or
     * every network. Staff see every network; network owners their own. See Board.
     */
    public function leaderboards(Request $request): Response
    {
        $user = $this->user($request);
        $staff = $user->hasRole(\App\Domains\Identity\Authorization\Permissions::SUPER_ADMIN);
        $team = Team::of($user);
        $groups = $staff ? Group::query()->with('industry')->orderBy('name')->get() : $this->groups($user);
        $group = $groups->firstWhere('slug', (string) $request->query('group')) ?? $groups->first();
        $period = array_key_exists((string) $request->query('period'), Board::PERIODS) ? (string) $request->query('period') : 'week';
        $scopes = array_keys(array_filter(['team' => $team !== null, 'network' => $group !== null, 'platform' => true]));
        $scope = in_array((string) $request->query('scope'), $scopes, true) ? (string) $request->query('scope') : $scopes[0];
        $tz = (string) ($user->timezone ?: 'America/New_York');
        $serviceOnly = $scope === 'network' && $group !== null && Leaderboards::serviceOnly($group);
        [$from, $to] = Board::range($period, $tz);
        $rows = match (true) {
            $scope === 'team' && $team !== null => Board::members($team, $period, $tz),
            $serviceOnly => Leaderboards::rows($group, $period === 'all' ? null : $from, $to),
            default => Board::teams($scope === 'network' ? $group : null, $period, $tz, 1000),
        };
        $me = $scope === 'team' ? $user->id : $team?->id;

        return Inertia::render('app/Leaderboards', [
            'scope' => $scope, 'scopes' => array_map(fn ($k) => ['key' => $k, 'label' => Board::SCOPES[$k]], $scopes),
            'period' => $period, 'periods' => Board::PERIODS,
            'groups' => $groups->map(fn (Group $g) => ['slug' => $g->slug, 'name' => $g->name])->values(),
            'group' => $group ? ['slug' => $group->slug, 'name' => $group->name, 'serviceOnly' => Leaderboards::serviceOnly($group)] : null,
            'rows' => array_slice($rows, 0, 50),
            'me' => $me !== null && ! $serviceOnly ? ['id' => $me, ...Board::standing(Board::asBoard($rows), $me)] : null,
            'team' => $team ? ['name' => $team->name, 'onPlatform' => (bool) DB::table('teams')->where('id', $team->id)->value('on_platform_board'), 'canEdit' => $team->roleOf($user) === 'leader'] : null,
            'seo' => SeoData::private('Leaderboards')->toArray(),
        ]);
    }

    /** The team leader chooses whether the team shows on the platform-wide board. */
    public function platformBoard(Request $request): \Illuminate\Http\RedirectResponse
    {
        $user = $this->user($request);
        $team = Team::of($user);
        abort_unless($team !== null && $team->roleOf($user) === 'leader', 403);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        DB::table('teams')->where('id', $team->id)->update(['on_platform_board' => $on, 'updated_at' => now()]);
        activity('team')->causedBy($user)->performedOn($team)->event('platform-board')->withProperties(['on' => $on])->log($on ? 'Shown on the platform leaderboard' : 'Hidden from the platform leaderboard');

        return back();
    }

    /** @return \Illuminate\Support\Collection<int, Group> */
    private function groups(User $user): \Illuminate\Support\Collection
    {
        $team = Team::of($user);
        $ids = DB::table('seats')->where('primary_team_id', $team !== null ? $team->id : 0)->pluck('group_id')->merge(DB::table('group_owners')->where('user_id', $user->id)->pluck('group_id'))->unique();

        return Group::query()->with('industry')->whereIn('id', $ids)->orderBy('name')->get();
    }

    private function user(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
