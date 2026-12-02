<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Seo\SeoData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Referral forms: the local referral form for each state (or city) that real estate agreements are signed on.
 * One list of every state, which have a form and which have teams waiting for one, and a one-step upload.
 */
final class AdminReferralFormsController
{
    public function index(): Response
    {
        $industries = DB::table('industries')->where('needs_broker', true)->orderBy('name')->get(['id', 'name']);
        $ids = $industries->pluck('id')->all();
        $forms = DB::table('referral_forms as f')->leftJoin('cities as c', 'c.id', '=', 'f.city_id')->leftJoin('users as u', 'u.id', '=', 'f.uploaded_by')
            ->whereIn('f.industry_id', $ids)->where('f.status', 'active')->orderBy('f.state_code')->orderBy('c.name')
            ->get(['f.id', 'f.industry_id', 'f.state_code', 'f.city_id', 'c.name as city', 'f.version', 'f.brokerage_name', 'f.provided_by', 'f.file_name', 'f.source', 'f.created_at', 'u.first_name', 'u.last_name']);
        // Teams holding a seat in each state, in the networks that sign on these forms.
        $teams = DB::table('seats')->join('groups as g', 'g.id', '=', 'seats.group_id')->whereIn('g.industry_id', $ids)->whereNotNull('seats.primary_team_id')->whereNotNull('seats.state_code')
            ->groupBy('seats.state_code')->selectRaw('seats.state_code as code, count(distinct seats.primary_team_id) as n')->pluck('n', 'code');
        $cities = DB::table('seats')->join('groups as g', 'g.id', '=', 'seats.group_id')->whereIn('g.industry_id', $ids)->whereNotNull('seats.primary_team_id')->where('seats.territory_type', 'city')
            ->distinct()->orderBy('seats.territory_name')->get(['seats.territory_id as id', 'seats.territory_name as name', 'seats.state_code as state']);
        $names = $industries->pluck('name', 'id');

        return Inertia::render('admin/ReferralForms', [
            'industries' => $industries->map(fn ($i) => ['id' => (int) $i->id, 'name' => (string) $i->name])->values(),
            'states' => DB::table('states')->orderBy('name')->get(['code', 'name'])->map(function ($s) use ($forms, $teams, $names) {
                $mine = $forms->where('state_code', $s->code)->groupBy(fn ($f) => $f->city_id === null ? 'state' : 'city:'.$f->city_id);

                return ['code' => (string) $s->code, 'name' => (string) $s->name, 'teams' => (int) ($teams[$s->code] ?? 0),
                    'forms' => $mine->map(function ($set) use ($names) {
                        $f = $set->firstOrFail();

                        return ['ids' => $set->pluck('id')->map(fn ($v) => (int) $v)->values(), 'city' => $f->city, 'version' => (int) $f->version,
                            'brokerage' => (string) $f->brokerage_name, 'providedBy' => $f->provided_by, 'file' => (string) $f->file_name,
                            'source' => (string) $f->source, 'date' => substr((string) $f->created_at, 0, 10), 'by' => trim($f->first_name.' '.$f->last_name) ?: null,
                            'industries' => $set->map(fn ($x) => (string) ($names[$x->industry_id] ?? ''))->values(), 'download' => '/admin/referral-forms/'.$f->id.'.pdf'];
                    })->values()];
            })->values(),
            'cities' => $cities->map(fn ($c) => ['id' => (int) $c->id, 'name' => (string) $c->name, 'state' => (string) $c->state])->values(),
            'seo' => SeoData::private('Referral forms')->toArray(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ids = ReferralForms::industries();
        $v = $request->validate([
            'state' => ['required', 'string', 'size:2', 'exists:states,code'], 'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'brokerage' => ['required', 'string', 'max:160'], 'provided_by' => ['nullable', 'string', 'max:160'],
            'industries' => ['required', 'array', 'min:1'], 'industries.*' => ['integer', Rule::in($ids)], 'file' => ['required', ...ReferralForms::fileRules()],
        ], ['file.required' => 'Choose the referral form (PDF).', 'file.mimes' => 'The form must be a PDF.', 'industries.required' => 'Choose at least one network.']);
        $file = $request->file('file');
        abort_unless($file instanceof \Illuminate\Http\UploadedFile, 422);
        if (! empty($v['city_id']) && DB::table('cities')->join('states', 'states.id', '=', 'cities.state_id')->where('cities.id', $v['city_id'])->value('states.code') !== $v['state']) {
            return back()->withErrors(['city_id' => 'That city isn’t in this state.']);
        }
        ReferralForms::store(array_values(array_map('intval', $v['industries'])), (string) $v['state'], ! empty($v['city_id']) ? (int) $v['city_id'] : null, trim((string) $v['brokerage']),
            isset($v['provided_by']) ? trim((string) $v['provided_by']) : null, $file, 'admin', $request->user()?->getKey());
        activity('admin')->causedBy($request->user())->event('referral-form-uploaded')->withProperties(['state' => $v['state'], 'city' => $v['city_id'] ?? null, 'brokerage' => $v['brokerage']])->log("Uploaded a referral form for {$v['state']}");

        return back()->with('status', 'referral-form-uploaded');
    }

    public function retire(Request $request, int $form): RedirectResponse
    {
        $f = DB::table('referral_forms')->where('id', $form)->first();
        abort_if($f === null, 404);
        // The same upload for each network (same file, place and version) goes together.
        DB::table('referral_forms')->where(['state_code' => $f->state_code, 'city_id' => $f->city_id, 'file_hash' => $f->file_hash, 'status' => 'active'])->update(['status' => 'retired', 'updated_at' => now()]);
        activity('admin')->causedBy($request->user())->event('referral-form-retired')->withProperties(['form' => $form])->log("Retired a referral form for {$f->state_code}");

        return back()->with('status', 'referral-form-retired');
    }

    public function download(int $form): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $f = DB::table('referral_forms')->where('id', $form)->first();
        abort_if($f === null, 404);

        return Storage::disk('private')->download((string) $f->file_path, (string) $f->file_name);
    }
}
