<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Teams show on the platform-wide leaderboard unless they turn it off (network and team boards always show). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->boolean('on_platform_board')->default(true));
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn('on_platform_board'));
    }
};
