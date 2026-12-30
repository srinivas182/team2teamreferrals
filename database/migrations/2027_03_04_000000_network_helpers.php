<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People who help run a network. Co-owners are owners (group_owners); assistants get their own table so they never
 * pick up owner powers: they see the city board, send invitations and decide applications, nothing else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_assistants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['group_id', 'user_id']);
        });
        Schema::create('group_helper_invites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_id')->constrained()->cascadeOnDelete();
            $t->string('email');
            $t->string('first_name', 60);
            $t->string('last_name', 60);
            $t->string('role', 20); // co_owner | assistant
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 20)->default('pending'); // pending | accepted | revoked
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
            $t->index(['group_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_helper_invites');
        Schema::dropIfExists('group_assistants');
    }
};
