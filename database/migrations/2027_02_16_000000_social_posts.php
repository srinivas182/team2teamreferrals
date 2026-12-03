<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Celebration posts for the platform's social pages: drafted from a network's results, approved by its owner,
 * then published to Facebook, Instagram and YouTube. Teams can opt out of being named in public posts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_posts', function (Blueprint $t) {
            $t->id();
            $t->ulid('ulid')->unique();
            $t->foreignId('group_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20)->comment('top_senders, top_closers, milestone');
            $t->string('period_key', 20)->comment('2026-11 for a month, or the milestone number');
            $t->string('headline', 120);
            $t->json('data')->comment('What the images show: teams and numbers, never client details or fees');
            $t->text('caption');
            $t->string('status', 12)->default('draft')->comment('draft, approved, rejected, published, failed, paused, pulled, expired');
            $t->string('media_key', 40)->nullable()->comment('Rendered files live under social/{media_key}-*');
            $t->boolean('has_video')->default(false);
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete(); // who rejected, paused or pulled it
            $t->string('note', 300)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['group_id', 'kind', 'period_key']);
            $t->index(['status', 'approved_at']);
        });
        Schema::create('social_post_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('social_post_id')->constrained()->cascadeOnDelete();
            $t->string('platform', 12)->comment('facebook, instagram, youtube');
            $t->string('status', 12)->default('pending')->comment('pending, published, failed, skipped');
            $t->string('external_id', 120)->nullable();
            $t->string('url', 300)->nullable();
            $t->string('error', 500)->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['social_post_id', 'platform']);
            $t->index(['platform', 'published_at']);
        });
        Schema::table('teams', function (Blueprint $t) {
            $t->boolean('social_ok')->default(true)->comment('May be named in the platform’s public celebration posts');
        });
    }

    public function down(): void
    {
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn('social_ok'));
        Schema::dropIfExists('social_post_targets');
        Schema::dropIfExists('social_posts');
    }
};
