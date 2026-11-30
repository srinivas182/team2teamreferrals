<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The platform fee model: each group gets free days, a look-back window, a minimum of qualified referrals, a reminder
 * interval and a small-group number in its pricing (replacing the monthly trial), the default fee moves to $49, and
 * fee reminders are recorded so each is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); // status | last_chance | started
            $t->string('key', 40);  // what it was about (e.g. the covered-until date), so it isn't repeated
            $t->timestamp('sent_at');
            $t->unique(['seat_id', 'kind', 'key']);
        });
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            $p['free_days'] ??= 60;
            unset($p['trial_months']);
            $p += ['window_days' => 60, 'min_referrals' => 1, 'reminder_days' => 20, 'small_group_teams' => 5];
            if ((int) ($p['seat_price'] ?? 25) === 25) {
                $p['seat_price'] = 49;
                $p['founding_price'] = 49;
            }
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode($p)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_reminders');
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            $p['trial_months'] = max(0, (int) round(((int) ($p['free_days'] ?? 30)) / 30));
            unset($p['free_days'], $p['window_days'], $p['min_referrals'], $p['reminder_days'], $p['small_group_teams']);
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode($p)]);
        }
    }
};
