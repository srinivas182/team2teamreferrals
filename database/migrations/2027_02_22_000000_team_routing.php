<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Routing rules on top of how a team shares referrals: send a referral for one of the team's cities, or of one type
 * (e.g. buyers or sellers), to a chosen member first; and a fallback member who gets it if that person doesn't accept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_routes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->json('seat_ids')->nullable()->comment('The team’s cities (seats) this rule covers; empty = any');
            $t->json('types')->nullable()->comment('"field=option" answers this rule covers; empty = any');
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::table('teams', fn (Blueprint $t) => $t->foreignId('fallback_user_id')->nullable()->after('turn_last_user_id')->constrained('users')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->dropConstrainedForeignId('fallback_user_id'));
        Schema::dropIfExists('team_routes');
    }
};
