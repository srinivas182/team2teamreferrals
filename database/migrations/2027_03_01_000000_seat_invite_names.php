<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The invited pro's name, for a personal email and a pre-filled sign-up. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_invites', function (Blueprint $t) {
            $t->string('first_name', 60)->nullable()->after('email');
            $t->string('last_name', 60)->nullable()->after('first_name');
        });
    }

    public function down(): void
    {
        Schema::table('seat_invites', fn (Blueprint $t) => $t->dropColumn(['first_name', 'last_name']));
    }
};
