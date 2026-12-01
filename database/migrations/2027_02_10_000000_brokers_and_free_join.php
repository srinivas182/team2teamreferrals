<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Brokers and free joining. Industries can need broker approval (residential and commercial real estate and land
 * start with it on): a team in such a network gives its brokerage and broker, and the broker approves the team by
 * email (signing the master Network Broker Agreement) before the team can use the platform. Each brokerage a team
 * gives is one row in team_brokerages; the newest row is the current one. Every group also gets "free to join" (on):
 * no card and no monthly platform fee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industries', function (Blueprint $t) {
            $t->boolean('needs_broker')->default(false)->after('license_required');
        });
        DB::table('industries')->whereIn('slug', ['real-estate', 'commercial-real-estate', 'land'])->update(['needs_broker' => true]);

        Schema::create('team_brokerages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('brokerage_name', 160);
            $t->string('broker_name', 120);
            $t->string('broker_email', 190);
            $t->string('broker_license', 60);
            $t->char('license_state', 2);
            // draft (not sent yet: the seat isn't approved) | pending (sent, waiting) | approved | declined | expired | replaced
            $t->string('status', 12)->default('draft')->index();
            $t->string('token_hash', 64)->nullable()->unique();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->unsignedTinyInteger('reminders')->default(0);
            $t->unsignedTinyInteger('sends')->default(0);
            $t->timestamp('hold_until')->nullable(); // the team's city is held until then for the broker to approve
            $t->timestamp('decided_at')->nullable();
            $t->string('decline_reason', 500)->nullable();
            $t->string('signed_name', 120)->nullable();
            $t->string('agreement_version', 40)->nullable();
            $t->string('agreement_hash', 64)->nullable();
            $t->string('signed_ip', 45)->nullable();
            $t->string('signed_device', 255)->nullable();
            $t->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['team_id', 'id']);
        });

        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            $p['free_join'] = true;
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode($p)]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('team_brokerages');
        Schema::table('industries', fn (Blueprint $t) => $t->dropColumn('needs_broker'));
        foreach (DB::table('groups')->get(['id', 'pricing']) as $g) {
            $p = (array) json_decode((string) $g->pricing, true);
            unset($p['free_join']);
            DB::table('groups')->where('id', $g->id)->update(['pricing' => json_encode($p)]);
        }
    }
};
