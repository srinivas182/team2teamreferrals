<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per person, team and local day the 7am team report was emailed, so it's never sent twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_report_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->timestamp('sent_at');
            $t->unique(['user_id', 'team_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_report_sends');
    }
};
