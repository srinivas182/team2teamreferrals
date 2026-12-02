<?php

declare(strict_types=1);

namespace App\Domains\Network\Brokers;

use App\Domains\Seo\SeoData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Referral forms (read only): every brokerage, its broker, its teams, its current referral form and how many
 * teams are waiting for one. Forms come only from brokers and team owners; admin doesn't upload them.
 */
final class AdminReferralFormsController
{
    public function index(): Response
    {
        $forms = DB::table('brokerage_forms')->where('status', 'active')->get()->keyBy('brokerage_id');
        $rows = DB::table('brokerages')->orderBy('name')->get()->map(function ($b) use ($forms) {
            $teams = Brokerages::teamRows((int) $b->id)->whereIn('status', ['draft', 'pending', 'approved']);
            $f = $forms->get($b->id);

            return ['id' => (int) $b->id, 'name' => (string) $b->name, 'broker' => (string) $b->broker_name, 'email' => (string) $b->broker_email, 'state' => (string) $b->license_state,
                'hasAccount' => $b->user_id !== null, 'teams' => $teams->pluck('team_name')->values(),
                'waiting' => DB::table('form_requests')->whereIn('receiver_team_id', $teams->pluck('team_id'))->whereNull('fulfilled_at')->distinct()->count('sender_team_id'),
                'form' => $f === null ? null : ['name' => (string) $f->file_name, 'version' => (int) $f->version, 'source' => (string) $f->source, 'date' => substr((string) $f->created_at, 0, 10),
                    'download' => '/admin/referral-forms/'.$f->id.'.pdf']];
        });

        return Inertia::render('admin/ReferralForms', [
            'brokerages' => $rows->values(),
            'seo' => SeoData::private('Referral forms')->toArray(),
        ]);
    }

    public function download(int $form): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $f = DB::table('brokerage_forms')->where('id', $form)->first();
        abort_if($f === null, 404);

        return Storage::disk('private')->download((string) $f->file_path, (string) $f->file_name);
    }
}
