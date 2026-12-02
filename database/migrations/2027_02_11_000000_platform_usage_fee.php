<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Platform Usage Fee replaces the fee waiver and the per-referral platform fee:
 *  - each seat records its first accepted lead and the day its fee starts;
 *  - every group charges the fee ($149 a month per city, founding price the same until a group sets one, 60 free days) and drops the waiver keys;
 *  - per-referral platform fee rules, fee reminders and the waiver's collection switch go;
 *  - fee waiver pauses become referral quality reviews (dismissed or removed by the group owner).
 */
return new class extends Migration
{
    private const OLD_KEYS = ['free_join', 'window_days', 'min_referrals', 'reminder_days', 'sharing_reward'];

    public function up(): void
    {
        Schema::table('seats', function (Blueprint $t) {
            $t->timestamp('fee_lead_at')->nullable()->after('trial_ends_at');
            $t->date('fee_starts_on')->nullable()->after('fee_lead_at');
        });
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = array_diff_key((array) json_decode((string) $g->pricing, true), array_flip(self::OLD_KEYS));
            $p = ['usage_fee' => true, 'seat_price' => 149, 'founding_price' => 149] + $p;
            $p['free_days'] ??= 60;
            $p['small_group_teams'] ??= 5;
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode($p)]);
        }
        Schema::dropIfExists('fee_reminders');
        Schema::dropIfExists('platform_fee_rules');
        DB::table('settings')->whereIn('key', ['billing.platform_fee_collection', 'compliance.platform_fee_unlocked', 'network.brokerage.network_fee', 'network.brokerage.referral_fee'])->delete();

        Schema::rename('sharing_reward_pauses', 'quality_reviews');
        Schema::table('quality_reviews', fn (Blueprint $t) => $t->renameColumn('paused_at', 'flagged_at'));
        DB::table('quality_reviews')->whereIn('resolution', ['lifted', 'kept'])->update(['resolution' => 'dismissed']);
    }

    public function down(): void
    {
        Schema::table('quality_reviews', fn (Blueprint $t) => $t->renameColumn('flagged_at', 'paused_at'));
        Schema::rename('quality_reviews', 'sharing_reward_pauses');
        DB::table('sharing_reward_pauses')->where('resolution', 'dismissed')->update(['resolution' => 'lifted']);
        DB::table('sharing_reward_pauses')->where('resolution', 'removed')->update(['resolution' => 'kept']);

        Schema::create('platform_fee_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('group_id')->nullable();
            $table->string('mode', 10)->default('none');
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedInteger('flat_cents')->nullable();
            $table->json('flat_by_temperature')->nullable();
            $table->string('charge_at', 12)->default('closing');
            $table->boolean('enabled')->default(false);
            $table->timestamp('enabled_at')->nullable();
            $table->foreignId('enabled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['industry_id', 'group_id']);
        });
        Schema::create('fee_reminders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('seat_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);
            $t->string('key', 40);
            $t->timestamp('sent_at');
            $t->unique(['seat_id', 'kind', 'key']);
        });
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            $p['free_join'] = ! ($p['usage_fee'] ?? true);
            unset($p['usage_fee']);
            $p += ['window_days' => 60, 'min_referrals' => 1, 'reminder_days' => 20, 'sharing_reward' => false];
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode($p)]);
        }
        Schema::table('seats', fn (Blueprint $t) => $t->dropColumn(['fee_lead_at', 'fee_starts_on']));
    }
};
