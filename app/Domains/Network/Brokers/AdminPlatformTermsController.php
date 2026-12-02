<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: the Platform Terms brokers accept (with attorney approval), and where broker approvals stand. */
final class AdminPlatformTermsController
{
    public function show(): Response
    {
        return Inertia::render('admin/PlatformTerms', [
            'terms' => PlatformTerms::get(),
            'wording' => PlatformTerms::terms(),
            'version' => PlatformTerms::VERSION,
            'industries' => DB::table('industries')->where('needs_broker', true)->orderBy('name')->pluck('name')->values(),
            'stats' => DB::table('team_brokerages')->whereIn('id', DB::table('team_brokerages')->selectRaw('max(id)')->groupBy('team_id'))
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'seo' => SeoData::private('Platform terms')->toArray(),
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('super_admin') === true, 403, 'Only a super admin can record the attorney’s approval.');
        $v = $request->validate(['attorney' => ['required', 'string', 'max:160'], 'confirm' => ['accepted']], ['attorney.required' => 'Enter the attorney or firm who approved it.']);
        PlatformTerms::approve(trim((string) $v['attorney']), $request->user()->id);
        activity('admin')->causedBy($request->user())->event('platform-terms-approved')->withProperties(['version' => PlatformTerms::VERSION, 'attorney' => $v['attorney']])
            ->log('Platform Terms '.PlatformTerms::VERSION.' marked approved by '.$v['attorney']);

        return back()->with('status', 'platform-terms-approved');
    }
}
