<?php

use App\Domains\Identity\Authorization\Permissions;
use App\Domains\Identity\Models\User;

it('moves the single HQ super admin login to the company mailbox, and leaves everyone else alone', function () {
    $admin = User::factory()->create(['email' => 'old-admin@example.test']);
    $admin->assignRole(Permissions::SUPER_ADMIN);
    $member = User::factory()->create();
    (require base_path('database/migrations/2027_03_02_000000_hq_login_email.php'))->up();
    expect($admin->fresh()->email)->toBe('business@mayuraconsultancy.com')->and($admin->fresh()->email_verified_at)->not->toBeNull()
        ->and($member->fresh()->email)->not->toBe('business@mayuraconsultancy.com');
});

it('does nothing when there is more than one super admin', function () {
    $a = User::factory()->create(['email' => 'a@example.test']);
    $b = User::factory()->create(['email' => 'b@example.test']);
    $a->assignRole(Permissions::SUPER_ADMIN);
    $b->assignRole(Permissions::SUPER_ADMIN);
    (require base_path('database/migrations/2027_03_02_000000_hq_login_email.php'))->up();
    expect($a->fresh()->email)->toBe('a@example.test')->and($b->fresh()->email)->toBe('b@example.test');
});
