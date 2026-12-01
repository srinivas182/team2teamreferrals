<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Super admin: the network brokerage's details, the fees, and the master Network Broker Agreement (with attorney approval). */
final class AdminNetworkBrokerageController
{
    public function show(): Response
    {
        return Inertia::render('admin/NetworkBrokerage', [
            'network' => NetworkBrokerage::get(),
            'agreement' => NetworkBrokerage::agreement(),
            'version' => NetworkBrokerage::AGREEMENT_VERSION,
            'industries' => DB::table('industries')->where('needs_broker', true)->orderBy('name')->pluck('name')->values(),
            'stats' => DB::table('team_brokerages')->whereIn('id', DB::table('team_brokerages')->selectRaw('max(id)')->groupBy('team_id'))
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'seo' => SeoData::private('Network brokerage')->toArray(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'state' => ['required', 'string', 'size:2', 'exists:states,code'],
            'broker_name' => ['nullable', 'string', 'max:120'], 'broker_email' => ['nullable', 'email:rfc', 'max:190'], 'license' => ['nullable', 'string', 'max:60'],
            'network_fee' => ['required', 'integer', 'min:0', 'max:50'], 'referral_fee' => ['required', 'integer', 'min:0', 'max:90'],
        ]);
        abort_if((int) $v['network_fee'] + (int) $v['referral_fee'] >= 100, 422, 'The two fees must leave something for the receiving brokerage.');
        NetworkBrokerage::save(array_map(fn ($x) => $x ?? '', $v), $request->user()?->id);

        return back()->with('status', 'network-saved');
    }

    public function approveAgreement(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('super_admin') === true, 403, 'Only a super admin can record the attorney’s approval.');
        $v = $request->validate(['attorney' => ['required', 'string', 'max:160'], 'confirm' => ['accepted']], ['attorney.required' => 'Enter the attorney or firm who approved it.']);
        NetworkBrokerage::approveAgreement(trim((string) $v['attorney']), $request->user()->id);
        activity('admin')->causedBy($request->user())->event('network-agreement-approved')->withProperties(['version' => NetworkBrokerage::AGREEMENT_VERSION, 'attorney' => $v['attorney']])
            ->log('Master Network Broker Agreement '.NetworkBrokerage::AGREEMENT_VERSION.' marked approved by '.$v['attorney']);

        return back()->with('status', 'network-agreement-approved');
    }
}
