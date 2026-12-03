<?php

declare(strict_types=1);

namespace App\Domains\Social;

use App\Domains\Identity\Http\Middleware\EnsureAccountIsActive;
use App\Domains\Identity\Http\Middleware\EnsureStaff;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/** Celebration posts for the platform's social pages: drafting, owner approval, publishing, admin control. */
final class SocialServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
            Route::get('app/group/{group}/social', [Http\OwnerSocialController::class, 'index'])->name('group.social');
            Route::put('app/group/{group}/social/{post}', [Http\OwnerSocialController::class, 'update'])->name('group.social.update');
            Route::post('app/group/{group}/social/{post}/approve', [Http\OwnerSocialController::class, 'approve'])->middleware('throttle:30,1')->name('group.social.approve');
            Route::post('app/group/{group}/social/{post}/reject', [Http\OwnerSocialController::class, 'reject'])->middleware('throttle:30,1')->name('group.social.reject');
        });
        Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:settings.manage'])
            ->prefix('admin/social')->name('admin.social.')->group(function (): void {
                Route::get('/', [Http\AdminSocialController::class, 'index'])->name('index');
                Route::put('settings', [Http\AdminSocialController::class, 'settings'])->name('settings');
                Route::post('draft-now', [Http\AdminSocialController::class, 'draftNow'])->middleware('throttle:6,1')->name('draft');
                Route::get('connect/{provider}', [Http\AdminSocialController::class, 'connect'])->whereIn('provider', ['meta', 'youtube'])->name('connect');
                Route::get('callback/{provider}', [Http\AdminSocialController::class, 'callback'])->whereIn('provider', ['meta', 'youtube'])->name('callback');
                Route::post('disconnect/{provider}', [Http\AdminSocialController::class, 'disconnect'])->whereIn('provider', ['meta', 'youtube'])->name('disconnect');
                Route::post('posts/{post}/{action}', [Http\AdminSocialController::class, 'act'])->whereIn('action', ['pause', 'resume', 'pull', 'retry'])->name('act');
            });

        $this->callAfterResolving(Schedule::class, function (Schedule $s): void {
            $s->call(fn () => Drafts::run())->dailyAt('14:20')->name('social:draft')->withoutOverlapping()->onOneServer();
            $s->call(fn () => app(Publisher::class)->run())->everyFifteenMinutes()->name('social:publish')->withoutOverlapping()->onOneServer();
        });
    }
}
