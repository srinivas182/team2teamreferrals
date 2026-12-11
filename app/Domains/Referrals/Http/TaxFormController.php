<?php

declare(strict_types=1);

namespace App\Domains\Referrals\Http;

use App\Domains\Identity\Models\User;
use App\Domains\Network\Brokers\Brokerages;
use App\Domains\Network\Seats\Models\Team;
use App\Domains\Referrals\Tax\TaxForms;
use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** W-9s: the team's own (other industries), its brokerage's (real estate), the broker's, and opening a payee's W-9. */
final class TaxFormController
{
    public function __construct(private readonly TaxForms $forms) {}

    public function show(Request $request): Response
    {
        $user = $this->user($request);
        $team = Team::of($user) ?? Team::forLeader($user);
        $b = Brokerages::forTeam($team);
        $canAct = in_array($team->roleOf($user), ['leader', 'assistant'], true);

        return Inertia::render('app/TaxForm', [
            'team' => (string) $team->name,
            'canAct' => $canAct,
            'teamForm' => TaxForms::summary(TaxForms::current('team', (int) $team->id)),
            'brokerage' => $b === null ? null : ['name' => (string) $b->name, 'broker' => (string) $b->broker_name, 'form' => TaxForms::summary(TaxForms::current('brokerage', (int) $b->id))],
            'classes' => TaxForms::CLASSES,
            'status' => session('status'),
            'seo' => SeoData::private('Tax form (W-9)')->toArray(),
        ]);
    }

    /** Fill in the team's W-9 (other industries: fees are paid to the team). */
    public function fill(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $team = $this->ownTeam($user);
        $this->forms->fill('team', (int) $team->id, $request->validate(TaxForms::rules()), $user, (string) $request->ip());

        return back()->with('status', 'w9-saved');
    }

    /** Upload a W-9 the team (or, for real estate, its brokerage) already has. */
    public function upload(Request $request, string $owner): RedirectResponse
    {
        $user = $this->user($request);
        $team = $this->ownTeam($user);
        $d = $request->validate(['legal_name' => ['required', 'string', 'max:160'], 'file' => ['required', 'file', 'mimes:pdf', 'max:10240']]);
        if ($owner === 'brokerage') {
            $b = Brokerages::forTeam($team);
            abort_if($b === null, 404);
            $this->forms->upload('brokerage', (int) $b->id, (string) $d['legal_name'], $request->file('file') ?? abort(422), $user);
        } else {
            $this->forms->upload('team', (int) $team->id, (string) $d['legal_name'], $request->file('file') ?? abort(422), $user);
        }

        return back()->with('status', 'w9-saved');
    }

    /** The broker fills in or uploads the brokerage's W-9 from the broker office. */
    public function brokerFill(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $b = Brokerages::forUser($user) ?? abort(403);
        $this->forms->fill('brokerage', (int) $b->id, $request->validate(TaxForms::rules()), $user, (string) $request->ip());

        return redirect()->to('/broker/office?tab=tax')->with('status', 'w9-saved');
    }

    public function brokerUpload(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        $b = Brokerages::forUser($user) ?? abort(403);
        $d = $request->validate(['legal_name' => ['required', 'string', 'max:160'], 'file' => ['required', 'file', 'mimes:pdf', 'max:10240']]);
        $this->forms->upload('brokerage', (int) $b->id, (string) $d['legal_name'], $request->file('file') ?? abort(422), $user);

        return redirect()->to('/broker/office?tab=tax')->with('status', 'w9-saved');
    }

    /** A W-9 PDF, for its owner or a side that pays it fees. */
    public function file(Request $request, int $form): \Illuminate\Http\Response
    {
        $f = $this->forms->open($form, $this->user($request));

        return response((string) $f->bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="W-9 '.str_replace('"', '', (string) $f->legal_name).'.pdf"',
            'Cache-Control' => 'private, no-store']);
    }

    /** Fees the team paid in a year, by payee, with W-9 details (last four digits only). */
    public function yearCsv(Request $request, int $year): \Illuminate\Http\Response
    {
        $user = $this->user($request);
        $team = $this->ownTeam($user);

        return response(TaxForms::yearCsv($team, $year), 200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="referral-fees-paid-'.$year.'.csv"']);
    }

    private function ownTeam(User $user): Team
    {
        $team = Team::of($user);
        abort_unless($team !== null && in_array($team->roleOf($user), ['leader', 'assistant'], true), 403, 'Only the team owner or an assistant can do this.');

        return $team;
    }

    private function user(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
