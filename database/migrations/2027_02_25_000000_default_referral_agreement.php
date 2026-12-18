<?php

declare(strict_types=1);

use App\Domains\Network\Brokers\BrokerageForms;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real estate referrals are signed on Team to Team's standard broker-to-broker agreement unless the receiving
 * brokerage has its own form, so no referral waits for a form. Each team records its choice when it claims a city:
 * the standard agreement (accepted by whom, when, which version) or its brokerage's own form. Referrals saved while
 * waiting for a form are released.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $t): void {
            $t->string('agreement_choice', 10)->nullable()->comment('standard or own');
            $t->unsignedSmallInteger('agreement_version')->nullable()->comment('Version of the standard agreement accepted');
            $t->timestamp('agreement_accepted_at')->nullable();
            $t->foreignId('agreement_accepted_by')->nullable()->constrained('users')->nullOnDelete();
        });
        app(BrokerageForms::class)->releaseWaiting();
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('agreement_accepted_by');
            $t->dropColumn(['agreement_choice', 'agreement_version', 'agreement_accepted_at']);
        });
    }
};
