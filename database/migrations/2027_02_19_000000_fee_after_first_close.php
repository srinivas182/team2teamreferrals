<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every network's Platform Usage Fee now starts after a city's first closed referral (on the 1st of the next month),
 * real estate included. Cities whose fee started on an accepted lead but that have no closed referral yet go back
 * to free until they do; cities that already closed one keep (or get) their start date. Invoices already issued
 * stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode([...$p, 'fee_start' => 'closed'])]);
        }
        $won = ['confirmed', 'auto_confirmed'];
        foreach (DB::table('seats')->whereNotNull('primary_team_id')->get(['id', 'primary_team_id', 'fee_lead_at', 'trial_ends_at']) as $seat) {
            $firstClose = DB::table('referrals')->where(['seat_id' => $seat->id, 'receiver_team_id' => $seat->primary_team_id])
                ->whereIn('close_status', $won)->min('close_confirmed_at');
            if ($firstClose === null) {
                if ($seat->fee_lead_at !== null) {
                    DB::table('seats')->where('id', $seat->id)->update(['fee_lead_at' => null, 'fee_starts_on' => null, 'updated_at' => now()]);
                }

                continue;
            }
            if ($seat->fee_lead_at === null) {
                $starts = CarbonImmutable::parse((string) $firstClose)->addMonthNoOverflow()->startOfMonth();
                $trial = $seat->trial_ends_at !== null ? CarbonImmutable::parse((string) $seat->trial_ends_at)->startOfDay() : null;
                $starts = $trial !== null && $trial->greaterThan($starts) ? $trial : $starts;
                DB::table('seats')->where('id', $seat->id)->update(['fee_lead_at' => $firstClose, 'fee_starts_on' => $starts->toDateString(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode([...$p, 'fee_start' => 'accepted'])]);
        }
    }
};
