<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

/**
 * Brokerages carried over from before broker accounts had no login, so their broker office answered "no permission".
 * Each gets one: their existing account by email, or a new verified one (they set a password with "Forgot password").
 */
return new class extends Migration
{
    public function up(): void
    {
        App\Domains\Network\Brokers\Brokerages::giveLogins();
    }

    public function down(): void
    {
        // Logins stay: removing them would lock brokers out again.
    }
};
