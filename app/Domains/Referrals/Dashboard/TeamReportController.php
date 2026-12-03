<?php

declare(strict_types=1);

namespace App\Domains\Referrals\Dashboard;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Groups\Models\Group;
use App\Domains\Network\Industries\Tier;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A network's Team performance report: a table with search, filters and dates, exported as a branded PDF or CSV.
 * Group owners and platform staff see every team. A member of a team in the network sees only their own team's row,
 * with its rank.
 */
final class TeamReportController
{
    public function page(Request $request, Group $group): Response
    {
        [$all, $team] = $this->access($request, $group);
        $p = $this->period($request);
        $f = $this->filters($request);
        $rows = TeamReport::rows($group, $p);
        $place = $team !== null ? TeamReport::place($group, $p, $team) : null;
        $shown = $all ? TeamReport::filter($rows, $f['filter'], $f['q'], $f['state']) : [];

        return Inertia::render('app/group/TeamReport', [
            'group' => ['slug' => $group->slug, 'name' => $group->name, 'restricted' => $group->industry->tier !== Tier::Open],
            'all' => $all,
            'period' => $p->toArray(), 'presets' => Period::PRESETS,
            'filters' => $f, 'filterOptions' => TeamReport::FILTERS,
            'states' => $all ? $this->states($group) : [],
            'rows' => $shown,
            'summary' => $all ? TeamReport::summary($shown) : null,
            'place' => $place,
            'seo' => SeoData::private($group->name.': team performance')->toArray(),
        ]);
    }

    public function pdf(Request $request, Group $group): HttpResponse
    {
        [$all, $team] = $this->access($request, $group);
        $p = $this->period($request);
        $f = $this->filters($request);
        $rows = TeamReport::rows($group, $p);
        if ($all) {
            $shown = TeamReport::filter($rows, $f['filter'], $f['q'], $f['state']);
            $top = TeamReport::top($rows, $group);
            $place = null;
        } else {
            $place = $team !== null ? TeamReport::place($group, $p, $team) : null;
            $shown = $place !== null ? [$place['row']] : [];
            $top = [];
        }
        $applied = array_filter([
            $f['filter'] !== 'all' ? TeamReport::FILTERS[$f['filter']] : null,
            $f['state'] !== '' ? 'State: '.$f['state'] : null,
            $f['q'] !== '' ? 'Search: “'.$f['q'].'”' : null,
        ]);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.team-report', [
            'group' => $group, 'restricted' => $group->industry->tier !== Tier::Open, 'period' => $p,
            'rows' => $shown, 'summary' => TeamReport::summary($shown), 'top' => $top, 'place' => $place,
            'applied' => array_values($applied), 'team' => $all ? null : $team?->name,
            'logo' => is_file(public_path('brand/email-logo.png')) ? base64_encode((string) file_get_contents(public_path('brand/email-logo.png'))) : null,
        ])->setPaper('a4', 'landscape');
        // Page numbers need the finished layout, so they're stamped after rendering.
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $canvas->page_text($canvas->get_width() - 76, $canvas->get_height() - 22, 'Page {PAGE_NUM} of {PAGE_COUNT}', (string) $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.54, 0.58, 0.68]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$group->slug.'-team-performance-'.$p->from->toDateString().'-to-'.$p->to->toDateString().'.pdf"']);
    }

    public function csv(Request $request, Group $group): StreamedResponse
    {
        [$all, $team] = $this->access($request, $group);
        $p = $this->period($request);
        $f = $this->filters($request);
        $rows = $all ? TeamReport::filter(TeamReport::rows($group, $p), $f['filter'], $f['q'], $f['state'])
            : array_filter([$team !== null ? TeamReport::place($group, $p, $team)['row'] ?? null : null]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['Team', 'Cities', 'Status', 'Sent', 'Sent closed', 'Sent open', 'Sent closure %', 'Received', 'Received closed', 'Received open', 'Received closure %']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['team'], $r['cities'], $r['active'] ? 'Active' : 'Inactive', $r['sent'], $r['sentClosed'], $r['sentOpen'], $r['sentRate'] ?? '',
                    $r['received'], $r['receivedClosed'], $r['receivedOpen'], $r['receivedRate'] ?? '']);
            }
            fclose($out);
        }, $group->slug.'-team-performance-'.$p->from->toDateString().'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Owners and staff see all teams; a member of a team that holds (or held) a city here sees their own row.
     *
     * @return array{0: bool, 1: ?Team}
     */
    private function access(Request $request, Group $group): array
    {
        /** @var User $user */
        $user = $request->user();
        $team = Team::of($user);
        if ($group->isOwnedBy($user) || $user->isStaff()) {
            return [true, $team];
        }
        $inGroup = $team !== null && (DB::table('seats')->where(['group_id' => $group->id, 'primary_team_id' => $team->id])->exists()
            || DB::table('referrals')->where('group_id', $group->id)->where(fn ($q) => $q->where('sender_team_id', $team->id)->orWhere('receiver_team_id', $team->id))->exists());
        abort_unless($inGroup, 403);

        return [false, $team];
    }

    private function period(Request $request): Period
    {
        return Period::from((string) ($request->query('preset') ?: 'this_month'), (string) $request->query('from'), (string) $request->query('to'));
    }

    /** @return array{filter: string, q: string, state: string} */
    private function filters(Request $request): array
    {
        $filter = (string) $request->query('filter', 'all');

        return [
            'filter' => isset(TeamReport::FILTERS[$filter]) ? $filter : 'all',
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80),
            'state' => preg_match('/^[A-Z]{2}$/', (string) $request->query('state', '')) === 1 ? (string) $request->query('state') : '',
        ];
    }

    /** @return list<string> */
    private function states(Group $group): array
    {
        return array_values(DB::table('seats')->where('group_id', $group->id)->whereNotNull('primary_team_id')->whereNotNull('state_code')
            ->distinct()->orderBy('state_code')->pluck('state_code')->map(fn ($v) => (string) $v)->all());
    }
}
