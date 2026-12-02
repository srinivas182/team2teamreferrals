<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real estate referral agreements on the receiving side's own form:
 *  - referral_forms: the referral form a local broker gave for a state (or one city), per industry, versioned;
 *  - referral_agreements gains the form it adopts, a revised form a receiving broker may upload, both brokers'
 *    countersignatures (by email link), rejection, and a history of earlier versions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $t->string('state_code', 2);
            $t->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete(); // null = the whole state
            $t->unsignedInteger('version');
            $t->string('brokerage_name', 160)->comment('the brokerage that provided the form');
            $t->string('provided_by', 160)->nullable();
            $t->string('file_path');
            $t->string('file_name', 190);
            $t->string('file_hash', 64);
            $t->string('status', 10)->default('active')->comment('active or retired');
            $t->string('source', 10)->default('admin')->comment('admin or broker');
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['industry_id', 'state_code', 'city_id', 'status']);
        });
        Schema::table('referral_agreements', function (Blueprint $t) {
            $t->string('flow', 10)->default('agents')->after('status')->comment('agents (two team leaders) or broker (real estate: agents and both brokers)');
            $t->foreignId('form_id')->nullable()->after('flow')->constrained('referral_forms')->nullOnDelete();
            $t->string('form_hash', 64)->nullable()->after('form_id');
            $t->string('revised_form_path')->nullable();
            $t->string('revised_form_name', 190)->nullable();
            $t->string('revised_form_hash', 64)->nullable();
            foreach (['receiving_broker', 'sending_broker'] as $b) {
                $t->string("{$b}_name", 160)->nullable();
                $t->string("{$b}_email", 190)->nullable();
                $t->string("{$b}_brokerage", 160)->nullable();
                $t->string("{$b}_token_hash", 64)->nullable();
                $t->timestamp("{$b}_sent_at")->nullable();
                $t->string("{$b}_signed_name", 160)->nullable();
                $t->timestamp("{$b}_signed_at")->nullable();
                $t->string("{$b}_ip", 45)->nullable();
                $t->string("{$b}_device", 255)->nullable();
                $t->unsignedTinyInteger("{$b}_reminders")->default(0);
            }
            $t->string('rejected_by', 20)->nullable();
            $t->string('rejected_reason', 500)->nullable();
            $t->timestamp('rejected_at')->nullable();
        });
        Schema::create('referral_agreement_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('referral_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 40);
            $t->json('snapshot');
            $t->timestamp('created_at');
            $t->index('referral_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_agreement_history');
        Schema::table('referral_agreements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('form_id');
            $cols = ['flow', 'form_hash', 'revised_form_path', 'revised_form_name', 'revised_form_hash', 'rejected_by', 'rejected_reason', 'rejected_at'];
            foreach (['receiving_broker', 'sending_broker'] as $b) {
                array_push($cols, "{$b}_name", "{$b}_email", "{$b}_brokerage", "{$b}_token_hash", "{$b}_sent_at", "{$b}_signed_name", "{$b}_signed_at", "{$b}_ip", "{$b}_device", "{$b}_reminders");
            }
            $t->dropColumn($cols);
        });
        Schema::dropIfExists('referral_forms');
    }
};
