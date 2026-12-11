<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * W-9s for whoever is paid a referral fee: the referring brokerage in real estate (fees go brokerage to brokerage),
 * the referring team elsewhere. The TIN and the signed PDF are encrypted; only the last four digits are kept in clear.
 * `notices_sent` keeps once-only notices (a W-9 request, the year-end summary, the January agreement reminder).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_forms', function (Blueprint $t): void {
            $t->id();
            $t->string('owner_type', 10)->comment('team or brokerage');
            $t->unsignedBigInteger('owner_id');
            $t->string('legal_name', 160);
            $t->string('business_name', 160)->nullable();
            $t->string('tax_class', 20)->nullable()->comment('individual, c_corp, s_corp, partnership, trust, llc_c, llc_s, llc_p, other');
            $t->string('tin_type', 3)->nullable()->comment('ssn or ein');
            $t->text('tin')->nullable()->comment('encrypted');
            $t->string('tin_last4', 4)->nullable();
            $t->string('address', 190)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('state', 2)->nullable();
            $t->string('zip', 10)->nullable();
            $t->boolean('backup_withholding')->default(false);
            $t->string('signed_name', 160)->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->string('signed_ip', 45)->nullable();
            $t->string('file_path');
            $t->string('source', 10)->comment('form (filled in here) or upload');
            $t->string('status', 10)->default('active')->comment('active or replaced');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['owner_type', 'owner_id', 'status']);
        });
        Schema::create('notices_sent', function (Blueprint $t): void {
            $t->id();
            $t->string('kind', 30);
            $t->string('period', 20);
            $t->string('subject', 40);
            $t->timestamp('sent_at');
            $t->unique(['kind', 'period', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices_sent');
        Schema::dropIfExists('tax_forms');
    }
};
