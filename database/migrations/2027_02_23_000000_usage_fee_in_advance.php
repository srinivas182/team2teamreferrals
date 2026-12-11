<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Platform Usage Fee is billed on the 1st for the month ahead (every network; admins can switch one back).
 * `usage_billed_through` is the last day a seat has been billed for, so no day is billed twice when a network switches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seats', fn (Blueprint $t) => $t->date('usage_billed_through')->nullable()->after('annual_paid_until'));
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode([...$p, 'billing' => 'advance'])]);
        }
    }

    public function down(): void
    {
        Schema::table('seats', fn (Blueprint $t) => $t->dropColumn('usage_billed_through'));
    }
};
