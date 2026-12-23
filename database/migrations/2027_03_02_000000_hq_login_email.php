<?php

declare(strict_types=1);

use App\Domains\Identity\Authorization\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Move the HQ (super admin) login to the company mailbox, as asked by the owner. Only when there is exactly one
 * super admin and no other account already uses the address; the password is then reset from "Forgot password".
 */
return new class extends Migration
{
    private const EMAIL = 'business@mayuraconsultancy.com';

    public function up(): void
    {
        $holders = fn (string $name) => DB::table('model_has_roles as m')->join('roles as r', 'r.id', '=', 'm.role_id')
            ->where('r.name', $name)->where('m.model_type', 'like', '%User')->pluck('m.model_id')->unique()->values();
        $admins = $holders(Permissions::SUPER_ADMIN);
        if ($admins->isEmpty()) {
            $admins = $holders(Permissions::STAFF);
        }
        if ($admins->count() !== 1 || DB::table('users')->where('email', self::EMAIL)->exists()) {
            echo '  HQ login email: not changed ('.$admins->count().' admin accounts, or the address is already in use).'.PHP_EOL;

            return;
        }
        DB::table('users')->where('id', $admins->first())->update(['email' => self::EMAIL, 'email_verified_at' => now(), 'remember_token' => null, 'updated_at' => now()]);
        echo '  HQ login email: changed.'.PHP_EOL;
    }

    public function down(): void
    {
        // Change it back from Admin → Users if needed.
    }
};
