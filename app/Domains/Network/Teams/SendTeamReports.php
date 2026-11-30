<?php

declare(strict_types=1);

namespace App\Domains\Network\Teams;

use App\Domains\Identity\Models\User;
use App\Domains\Messaging\Preferences;
use App\Domains\Network\Seats\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Hourly: at 7am in each leader's and assistant's own time zone, email them the team report (once a day). On by
 * default; each person can switch it off in Notifications. Nothing is sent when the team has no open referrals and
 * nothing changed since yesterday.
 */
final class SendTeamReports extends Command
{
    protected $signature = 't2t:team:daily-report';

    protected $description = 'Email the 7am team report to team leaders and assistants';

    public function handle(TeamReport $report, Preferences $prefs): int
    {
        $now = CarbonImmutable::now();
        $teams = Team::query()->with('leader')->whereExists(fn ($q) => $q->select(DB::raw(1))->from('referrals')
            ->where(fn ($w) => $w->whereColumn('referrals.sender_team_id', 'teams.id')->orWhereColumn('referrals.receiver_team_id', 'teams.id')))->get();
        foreach ($teams as $team) {
            $people = $team->members()->wherePivot('role', 'assistant')->get()->push($team->leader)->filter()->unique('id');
            $due = $people->filter(fn (User $u) => $now->setTimezone($u->timezone ?: 'UTC')->hour === 7
                && ! str_ends_with(strtolower((string) $u->email), '.invalid') && $prefs->allows($u, 'team.daily_report', 'mail'));
            if ($due->isEmpty()) {
                continue;
            }
            foreach ($due as $u) {
                $day = $now->setTimezone($u->timezone ?: 'UTC')->toDateString();
                if (DB::table('team_report_sends')->where(['user_id' => $u->id, 'team_id' => $team->id, 'day' => $day])->exists()) {
                    continue;
                }
                // Built for each person, so their own referrals read "You" and times are in their time zone.
                $built = $report->build($team, ['days' => 30], $u);
                if ($built['kpis']['out'] + $built['kpis']['in'] === 0 && $built['changes'] === []) {
                    continue;
                }
                if (DB::table('team_report_sends')->insertOrIgnore(['user_id' => $u->id, 'team_id' => $team->id, 'day' => $day, 'sent_at' => now()]) !== 1) {
                    continue;
                }
                Mail::to((string) $u->email)->queue(new TeamReportMail($team->name, $now->setTimezone($u->timezone ?: 'UTC')->format('D, j M Y'), $built));
            }
        }

        return self::SUCCESS;
    }
}
