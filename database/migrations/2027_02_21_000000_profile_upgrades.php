<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Richer public profiles: an intro video, the team's Google reviews, and a "Meet the team" card per member. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $t): void {
            $t->string('intro_video', 255)->nullable()->after('website');
            $t->string('google_place_id', 255)->nullable()->after('intro_video');
            $t->json('google_reviews')->nullable()->after('google_place_id')->comment('Cached rating and a few reviews from Google, refreshed daily');
            $t->timestamp('google_reviews_at')->nullable()->after('google_reviews');
        });
        Schema::table('team_members', function (Blueprint $t): void {
            $t->string('profile_title', 80)->nullable();
            $t->text('profile_bio')->nullable();
            $t->string('profile_photo')->nullable();
            $t->boolean('on_profile')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('team_members', fn (Blueprint $t) => $t->dropColumn(['profile_title', 'profile_bio', 'profile_photo', 'on_profile']));
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn(['intro_video', 'google_place_id', 'google_reviews', 'google_reviews_at']));
    }
};
