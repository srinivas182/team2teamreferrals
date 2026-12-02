<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When a city stopped getting new leads because its Platform Usage Fee started and no card was added. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seats', fn (Blueprint $t) => $t->timestamp('card_paused_at')->nullable()->after('fee_starts_on'));
    }

    public function down(): void
    {
        Schema::table('seats', fn (Blueprint $t) => $t->dropColumn('card_paused_at'));
    }
};
