<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brokerage accounts and brokerage-owned referral forms:
 *  - brokerages: one per broker email, with the broker's login; teams link to theirs;
 *  - brokerage_forms: each brokerage's own referral form (versioned), uploaded by its broker or a team owner;
 *    agreements are signed on the receiving team's brokerage form. State and city forms go (and with them the
 *    referral_forms table): forms now come only from brokerages;
 *  - form_requests: a team that wanted to send a referral to a team with no form yet, waiting to be told.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brokerages', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('broker_name', 120);
            $t->string('broker_email', 190)->unique();
            $t->string('broker_license', 60)->nullable();
            $t->string('license_state', 2)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // the broker’s login
            $t->timestamp('form_reminded_at')->nullable();
            $t->timestamps();
        });
        Schema::table('team_brokerages', fn (Blueprint $t) => $t->foreignId('brokerage_id')->nullable()->after('team_id')->constrained()->nullOnDelete());
        Schema::create('brokerage_forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brokerage_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('file_path');
            $t->string('file_name', 190);
            $t->string('file_hash', 64);
            $t->string('status', 10)->default('active');
            $t->string('source', 10)->comment('broker, team or demo');
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['brokerage_id', 'status']);
        });
        Schema::create('form_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sender_team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('receiver_team_id')->constrained('teams')->cascadeOnDelete();
            $t->foreignId('draft_id')->nullable()->constrained('referral_drafts')->nullOnDelete();
            $t->foreignId('referral_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('fulfilled_at')->nullable();
            $t->timestamps();
            $t->index(['receiver_team_id', 'fulfilled_at']);
        });

        // Every brokerage teams have given so far, one per broker email.
        foreach (DB::table('team_brokerages')->orderBy('id')->get() as $row) {
            $email = strtolower((string) $row->broker_email);
            $id = DB::table('brokerages')->where('broker_email', $email)->value('id') ?? DB::table('brokerages')->insertGetId([
                'name' => $row->brokerage_name, 'broker_name' => $row->broker_name, 'broker_email' => $email, 'broker_license' => $row->broker_license,
                'license_state' => $row->license_state, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('team_brokerages')->where('id', $row->id)->update(['brokerage_id' => $id]);
        }
        // Forms brokers gave while approving a team move to their brokerage.
        Schema::table('referral_agreements', fn (Blueprint $t) => $t->foreignId('brokerage_form_id')->nullable()->after('form_id')->constrained('brokerage_forms')->nullOnDelete());
        foreach (DB::table('referral_forms')->where(['status' => 'active', 'source' => 'broker'])->get() as $f) {
            $brokerage = DB::table('team_brokerages')->where('brokerage_name', $f->brokerage_name)->whereNotNull('brokerage_id')->value('brokerage_id');
            if ($brokerage === null || DB::table('brokerage_forms')->where(['brokerage_id' => $brokerage, 'file_hash' => $f->file_hash])->exists()) {
                continue;
            }
            DB::table('brokerage_forms')->insert(['brokerage_id' => $brokerage, 'version' => 1 + (int) DB::table('brokerage_forms')->where('brokerage_id', $brokerage)->max('version'),
                'file_path' => $f->file_path, 'file_name' => $f->file_name, 'file_hash' => $f->file_hash, 'status' => 'active', 'source' => 'broker', 'created_at' => $f->created_at, 'updated_at' => now()]);
        }
        Schema::table('referral_agreements', fn (Blueprint $t) => $t->dropConstrainedForeignId('form_id'));
        Schema::dropIfExists('referral_forms');
    }

    public function down(): void
    {
        Schema::create('referral_forms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $t->string('state_code', 2);
            $t->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $t->unsignedInteger('version');
            $t->string('brokerage_name', 160);
            $t->string('provided_by', 160)->nullable();
            $t->string('file_path');
            $t->string('file_name', 190);
            $t->string('file_hash', 64);
            $t->string('status', 10)->default('active');
            $t->string('source', 10)->default('admin');
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['industry_id', 'state_code', 'city_id', 'status']);
        });
        Schema::table('referral_agreements', function (Blueprint $t) {
            $t->foreignId('form_id')->nullable()->after('flow')->constrained('referral_forms')->nullOnDelete();
        });
        Schema::table('referral_agreements', fn (Blueprint $t) => $t->dropConstrainedForeignId('brokerage_form_id'));
        Schema::dropIfExists('form_requests');
        Schema::dropIfExists('brokerage_forms');
        Schema::table('team_brokerages', fn (Blueprint $t) => $t->dropConstrainedForeignId('brokerage_id'));
        Schema::dropIfExists('brokerages');
    }
};
