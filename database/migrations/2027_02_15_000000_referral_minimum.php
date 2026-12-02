<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The monthly referral minimum, and the fee extension in place of the small-group rule:
 *  - seats: when a team's new leads in that group stopped because it sent too few referrals, and the first month it's
 *    checked (the first full calendar month after it took the city);
 *  - seat_waits: senders who saved a referral for a city nobody can take right now, told when someone can;
 *  - missed_referrals: why each lead was missed (minimum, card or payment);
 *  - every group: a minimum of 1 referral a month (0 in restricted industries), and 30 more free days for a team
 *    with no accepted lead in its free days instead of "nobody pays in a small group".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seats', function (Blueprint $t) {
            $t->timestamp('referral_paused_at')->nullable()->after('card_paused_at');
            $t->date('minimum_from')->nullable()->after('referral_paused_at');
        });
        Schema::create('seat_waits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sender_user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('draft_id')->nullable()->constrained('referral_drafts')->nullOnDelete();
            $t->timestamp('notified_at')->nullable();
            $t->timestamps();
            $t->index(['seat_id', 'notified_at']);
        });
        Schema::table('missed_referrals', fn (Blueprint $t) => $t->string('reason', 12)->nullable()->after('client'));
        Schema::table('billing_notices', fn (Blueprint $t) => $t->string('kind', 40)->change());

        // Teams holding a city now are first checked on next month's referrals.
        DB::table('seats')->whereNotNull('primary_team_id')->update(['minimum_from' => now()->addMonthNoOverflow()->startOfMonth()->toDateString()]);
        foreach (DB::table('groups as g')->join('industries as i', 'i.id', '=', 'g.industry_id')->get(['g.id', 'g.rules', 'g.pricing', 'i.tier']) as $g) {
            $rules = (array) json_decode((string) $g->rules, true);
            $rules['min_referrals'] ??= $g->tier === 'A' ? 1 : 0;
            $pricing = (array) json_decode((string) $g->pricing, true);
            unset($pricing['small_group_teams']);
            $pricing['extension_days'] ??= 30;
            DB::table('groups')->where('id', $g->id)->update(['rules' => json_encode($rules), 'pricing' => json_encode($pricing)]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('groups')->get(['id', 'rules', 'pricing']) as $g) {
            $rules = (array) json_decode((string) $g->rules, true);
            unset($rules['min_referrals']);
            $pricing = (array) json_decode((string) $g->pricing, true);
            unset($pricing['extension_days']);
            $pricing['small_group_teams'] = 5;
            DB::table('groups')->where('id', $g->id)->update(['rules' => json_encode($rules), 'pricing' => json_encode($pricing)]);
        }
        Schema::table('billing_notices', fn (Blueprint $t) => $t->string('kind', 24)->change());
        Schema::table('missed_referrals', fn (Blueprint $t) => $t->dropColumn('reason'));
        Schema::dropIfExists('seat_waits');
        Schema::table('seats', fn (Blueprint $t) => $t->dropColumn(['referral_paused_at', 'minimum_from']));
    }
};
