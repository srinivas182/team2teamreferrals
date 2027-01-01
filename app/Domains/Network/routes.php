<?php

use App\Domains\Identity\Http\Middleware\EnsureAccountIsActive;
use App\Domains\Identity\Http\Middleware\EnsureStaff;
use App\Domains\Network\Industries\Http\AdminAgreementController;
use App\Domains\Network\Industries\Http\AdminIndustriesController;
use App\Domains\Network\Industries\Http\AdminIndustryMessagesController;
use App\Domains\Network\Industries\Http\AdminIndustryTemplatesController;
use App\Domains\Network\Industries\Http\AdminLaunchController;
use App\Domains\Network\Locations\Http\AdminLocationsController;
use App\Domains\Network\Locations\Http\LocationLookupController;
use Illuminate\Support\Facades\Route;

Route::get('locations/cities', [LocationLookupController::class, 'cities'])->middleware('throttle:120,1')->name('locations.cities');

Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:locations.manage'])
    ->prefix('admin/locations')->name('admin.locations.')->group(function (): void {
        Route::get('/', [AdminLocationsController::class, 'index'])->name('index');
        Route::patch('states/{state}', [AdminLocationsController::class, 'toggleState'])->name('states.toggle');
        Route::patch('cities/{city}', [AdminLocationsController::class, 'updateCity'])->name('cities.update');
        Route::post('cities/{city}/aliases', [AdminLocationsController::class, 'addAlias'])->name('cities.aliases.store');
        Route::delete('aliases/{alias}', [AdminLocationsController::class, 'removeAlias'])->name('aliases.destroy');
        Route::post('cities/{city}/merge', [AdminLocationsController::class, 'merge'])->name('cities.merge');
    });

Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:industries.manage'])
    ->prefix('admin/industries')->name('admin.industries.')->group(function (): void {
        Route::get('/', [AdminIndustriesController::class, 'index'])->name('index');
        Route::get('launch', AdminLaunchController::class)->name('launch');
        Route::get('counsel-pack/tier-{tier}.pdf', [AdminAgreementController::class, 'tierPack'])->whereIn('tier', ['a', 'b', 'c'])->name('counsel-pack.tier');
        Route::post('/', [AdminIndustriesController::class, 'store'])->name('store');
        Route::get('licensing.csv', [AdminIndustriesController::class, 'exportAllLicensing'])->name('licensing.export-all');
        Route::post('licensing/import', [AdminIndustriesController::class, 'importLicensing'])->name('licensing.import');
        Route::get('{industry}', [AdminIndustriesController::class, 'show'])->name('show');
        Route::put('{industry}', [AdminIndustriesController::class, 'update'])->name('update');
        Route::put('{industry}/licensing/{state}', [AdminIndustriesController::class, 'saveLicensing'])->name('licensing.save');
        Route::get('{industry}/licensing.csv', [AdminIndustriesController::class, 'exportLicensing'])->name('licensing.export');
        Route::post('{industry}/approve', [AdminIndustriesController::class, 'approve'])->name('approve');
        Route::post('{industry}/revoke', [AdminIndustriesController::class, 'revoke'])->name('revoke');
        Route::post('{industry}/status', [AdminIndustriesController::class, 'status'])->name('status');
        Route::get('{industry}/messages', [AdminIndustryMessagesController::class, 'show'])->name('messages.show');
        Route::post('{industry}/messages', [AdminIndustryMessagesController::class, 'save'])->name('messages.save');
        Route::post('{industry}/messages/reset', [AdminIndustryMessagesController::class, 'reset'])->name('messages.reset');
        Route::post('{industry}/messages/{template}/activate', [AdminIndustryMessagesController::class, 'activate'])->name('messages.activate');
        Route::post('{industry}/client-texting', [App\Domains\Referrals\Http\GroupWordingController::class, 'texting'])->name('client-texting');
        Route::get('{industry}/training', [App\Domains\Network\Training\AdminTrainingController::class, 'show'])->name('training.show');
        Route::put('{industry}/training', [App\Domains\Network\Training\AdminTrainingController::class, 'save'])->name('training.save');
        Route::get('{industry}/agreement', [AdminAgreementController::class, 'show'])->name('agreement.show');
        Route::put('{industry}/agreement', [AdminAgreementController::class, 'save'])->name('agreement.save');
        Route::delete('{industry}/agreement', [AdminAgreementController::class, 'reset'])->name('agreement.reset');
        Route::post('{industry}/agreement/approve', [AdminAgreementController::class, 'approve'])->name('agreement.approve');
        Route::get('{industry}/agreement/preview.pdf', [AdminAgreementController::class, 'pdf'])->name('agreement.pdf');
        Route::get('{industry}/agreement/counsel-pack.pdf', [AdminAgreementController::class, 'counselPack'])->name('agreement.counsel-pack');
        Route::put('{industry}/agreement/addenda/{state}', [AdminAgreementController::class, 'saveAddendum'])->name('agreement.addendum');
        Route::get('{industry}/{kind}', [AdminIndustryTemplatesController::class, 'show'])->whereIn('kind', ['form', 'stages'])->name('templates.show');
        Route::put('{industry}/{kind}', [AdminIndustryTemplatesController::class, 'save'])->whereIn('kind', ['form', 'stages'])->name('templates.save');
        Route::delete('{industry}/{kind}', [AdminIndustryTemplatesController::class, 'reset'])->whereIn('kind', ['form', 'stages'])->name('templates.reset');
    });

// Admin → Groups.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:groups.manage'])
    ->prefix('admin/groups')->name('admin.groups.')->group(function (): void {
        Route::get('/', App\Domains\Network\Groups\Http\AdminGroupsController::class)->name('index');
        Route::get('overflow', [App\Domains\Network\Groups\Http\AdminNetworkGrowthController::class, 'overflow'])->name('overflow');
        Route::post('overflow', [App\Domains\Network\Groups\Http\AdminNetworkGrowthController::class, 'openNext'])->name('open-next');
        Route::post('private', [App\Domains\Network\Groups\Http\AdminNetworkGrowthController::class, 'createPrivate'])->name('private');
        Route::post('bulk-pricing', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'bulkPricing'])->name('bulk-pricing');
        Route::post('bulk-status', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'bulkStatus'])->name('bulk-status');
        Route::get('{group}/agreement', [AdminAgreementController::class, 'groupShow'])->name('agreement.show');
        Route::put('{group}/agreement', [AdminAgreementController::class, 'groupSave'])->name('agreement.save');
        Route::delete('{group}/agreement', [AdminAgreementController::class, 'groupReset'])->name('agreement.reset');
        Route::post('{group}/agreement/approve', [AdminAgreementController::class, 'groupApprove'])->name('agreement.approve');
        Route::get('{group}/{kind}', [AdminIndustryTemplatesController::class, 'groupShow'])->whereIn('kind', ['form', 'stages'])->name('templates.show');
        Route::put('{group}/{kind}', [AdminIndustryTemplatesController::class, 'groupSave'])->whereIn('kind', ['form', 'stages'])->name('templates.save');
        Route::delete('{group}/{kind}', [AdminIndustryTemplatesController::class, 'groupReset'])->whereIn('kind', ['form', 'stages'])->name('templates.reset');
        Route::get('{group}', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'show'])->name('show');
        Route::post('{group}', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'updateDetails'])->name('details');
        Route::put('{group}/{section}', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'updateSettings'])->whereIn('section', ['pricing', 'rules'])->name('settings');
        Route::delete('{group}/scheduled/{change}', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'cancelScheduled'])->whereNumber('change')->name('scheduled.cancel');
        Route::post('{group}/owners', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'addOwner'])->name('owners.add');
        Route::delete('{group}/owners/{user}', [App\Domains\Network\Groups\Http\AdminGroupsController::class, 'removeOwner'])->name('owners.remove');
    });

// Group owners: their own group's overview.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])
    ->get('app/group/{group}', App\Domains\Network\Groups\Http\OwnerGroupController::class)->name('app.group');
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])
    ->get('app/group/{group}/invite', App\Domains\Network\Groups\Http\OwnerInviteController::class)->name('app.group.invite');

// The people who run a network: co-owners and network assistants, invited by email.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::post('app/group/{group}/helpers', [App\Domains\Network\Groups\Helpers\NetworkHelpersController::class, 'invite'])->middleware('throttle:30,60')->name('group.helpers.invite');
    Route::delete('app/group/{group}/helpers/{user}', [App\Domains\Network\Groups\Helpers\NetworkHelpersController::class, 'remove'])->where('user', '[0-9A-Za-z]{26}')->name('group.helpers.remove');
    Route::delete('app/group/{group}/helper-invites/{invite}', [App\Domains\Network\Groups\Helpers\NetworkHelpersController::class, 'revoke'])->whereNumber('invite')->name('group.helpers.revoke');
    Route::post('network-invites/{token}/accept', [App\Domains\Network\Groups\Helpers\NetworkHelpersController::class, 'accept'])->where('token', '[A-Za-z0-9]{48}')->name('group.helpers.accept');
});
Route::middleware(['web', 'noindex:always'])->get('network-invites/{token}', [App\Domains\Network\Groups\Helpers\NetworkHelpersController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('group.helpers.show');

// Seats: members apply and answer offers; owners and staff decide applications.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::post('invites/{token}/accept', [App\Domains\Network\Seats\Http\SeatController::class, 'acceptInvitation'])->name('seats.invite.accept');
    Route::get('app/groups/{group}/apply', [App\Domains\Network\Seats\Http\SeatController::class, 'applyForm'])->name('seats.apply.form');
    Route::post('app/groups/{group}/apply', [App\Domains\Network\Seats\Http\SeatController::class, 'apply'])->middleware('throttle:20,60')->name('seats.apply');
    Route::get('app/seats/offers/{offer}', [App\Domains\Network\Seats\Http\SeatController::class, 'offer'])->whereNumber('offer')->name('seats.offer');
    Route::post('app/seats/offers/{offer}/accept', [App\Domains\Network\Seats\Http\SeatController::class, 'accept'])->whereNumber('offer')->name('seats.offer.accept');
    Route::post('app/seats/offers/{offer}/decline', [App\Domains\Network\Seats\Http\SeatController::class, 'decline'])->whereNumber('offer')->name('seats.offer.decline');
    // The admin copies also need staff and the permission at the route (the controller checks again: owner, or staff with it).
    foreach (['admin/groups' => 'admin', 'app/group' => 'owner'] as $prefix => $who) {
        Route::middleware($who === 'admin' ? [EnsureStaff::class, 'can:groups.manage'] : [])->group(function () use ($prefix, $who): void {
            Route::get("{$prefix}/{group}/applications", [App\Domains\Network\Seats\Http\SeatController::class, 'applications'])->name("seats.applications.{$who}");
            Route::post("{$prefix}/{group}/applications/{application}/approve", [App\Domains\Network\Seats\Http\SeatController::class, 'approve'])->whereNumber('application')->name("seats.approve.{$who}");
            Route::post("{$prefix}/{group}/applications/{application}/decline", [App\Domains\Network\Seats\Http\SeatController::class, 'declineApplication'])->whereNumber('application')->name("seats.decline.{$who}");
            Route::get("{$prefix}/{group}/cities", [App\Domains\Network\Groups\Http\GroupCitiesController::class, 'show'])->name("groups.cities.{$who}");
            Route::put("{$prefix}/{group}/cities", [App\Domains\Network\Groups\Http\GroupCitiesController::class, 'save'])->name("groups.cities.save.{$who}");
            Route::get("{$prefix}/{group}/cities/state/{code}", [App\Domains\Network\Groups\Http\GroupCitiesController::class, 'state'])->where('code', '[A-Za-z]{2}')->name("groups.cities.state.{$who}");
            Route::get("{$prefix}/{group}/referrals", [App\Domains\Network\Groups\Http\GroupReferralsController::class, 'index'])->name("groups.referrals.{$who}");
            Route::post("{$prefix}/{group}/not-real/{referral}", [App\Domains\Network\Groups\Http\GroupReferralsController::class, 'decideNotReal'])->name("groups.not-real.{$who}");
            Route::post("{$prefix}/{group}/quality-review/{team}", [App\Domains\Network\Groups\Http\GroupReferralsController::class, 'qualityReview'])->whereNumber('team')->name("groups.quality-review.{$who}");
            Route::post("{$prefix}/{group}/minimum/{team}", [App\Domains\Network\Groups\Http\GroupReferralsController::class, 'minimumDecision'])->whereNumber('team')->name("groups.minimum.{$who}");
            Route::get("{$prefix}/{group}/referrals.csv", [App\Domains\Network\Groups\Http\GroupReferralsController::class, 'csv'])->name("groups.referrals.csv.{$who}");
            Route::get("{$prefix}/{group}/seat-map", [App\Domains\Network\Seats\Http\SeatController::class, 'map'])->name("seats.map.{$who}");
            Route::post("{$prefix}/{group}/invites", [App\Domains\Network\Seats\Http\SeatController::class, 'invite'])->middleware('throttle:20,60')->name("seats.invite.{$who}");
            Route::post("{$prefix}/{group}/invites/preview", [App\Domains\Network\Seats\Http\SeatController::class, 'previewInvites'])->middleware('throttle:60,60')->name("seats.invite-preview.{$who}");
        });
    }
});

// Invitation landing page: public, so a new pro can see the offer before creating an account.
Route::middleware(['web', 'noindex:always'])->get('invites/{token}', [App\Domains\Network\Seats\Http\SeatController::class, 'invitation'])->name('seats.invite.show');

// Teams: profile, members and invitations.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/team', [App\Domains\Network\Teams\TeamController::class, 'show'])->name('team.show');
    Route::post('app/team', [App\Domains\Network\Teams\TeamController::class, 'update'])->name('team.update');
    Route::post('app/team/google/search', [App\Domains\Network\Teams\TeamController::class, 'googleSearch'])->middleware('throttle:20,10')->name('team.google.search');
    Route::post('app/team/members/{member}/profile', [App\Domains\Network\Teams\TeamController::class, 'memberProfile'])->middleware('throttle:30,10')->name('team.member.profile');
    Route::post('app/team/sharing', [App\Domains\Network\Teams\TeamController::class, 'sharing'])->name('team.sharing');
    Route::post('app/team/routing', [App\Domains\Network\Teams\TeamController::class, 'routing'])->name('team.routing');
    Route::post('app/team/invites', [App\Domains\Network\Teams\TeamController::class, 'invite'])->middleware('throttle:20,60')->name('team.invite');
    Route::delete('app/team/invites/{invite}', [App\Domains\Network\Teams\TeamController::class, 'revokeInvite'])->whereNumber('invite')->name('team.invite.revoke');
    Route::delete('app/team/members/{member}', [App\Domains\Network\Teams\TeamController::class, 'removeMember'])->name('team.member.remove');
    Route::post('team-invites/{token}/accept', [App\Domains\Network\Teams\TeamController::class, 'accept'])->name('team.invite.accept');
});
Route::middleware(['web', 'noindex:always'])->get('team-invites/{token}', [App\Domains\Network\Teams\TeamController::class, 'invitation'])->name('team.invite.show');

// Licenses: teams add them; staff verify them.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/profile', [App\Domains\Network\Licenses\LicenseController::class, 'mine'])->name('licenses.mine');
    Route::post('app/licenses', [App\Domains\Network\Licenses\LicenseController::class, 'store'])->middleware('throttle:30,60')->name('licenses.store');
    Route::delete('app/licenses/{license}', [App\Domains\Network\Licenses\LicenseController::class, 'destroy'])->whereNumber('license')->name('licenses.destroy');
});
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:licenses.verify'])->group(function (): void {
    Route::get('admin/licenses', [App\Domains\Network\Licenses\LicenseController::class, 'queue'])->name('admin.licenses');
    Route::post('admin/licenses/{license}', [App\Domains\Network\Licenses\LicenseController::class, 'decide'])->whereNumber('license')->name('admin.licenses.decide');
});

// Members: find a network; preview the team's public profile.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/groups', [App\Domains\Network\Onboarding\MemberGroupsController::class, 'index'])->name('member.groups');
    Route::get('app/groups/mine', [App\Domains\Network\Onboarding\MemberGroupsController::class, 'mine'])->name('member.groups.mine');
    Route::get('app/team/preview', [App\Domains\Network\Onboarding\MemberGroupsController::class, 'preview'])->name('team.preview');
});

// Companies: dashboard, who pays, branch invitations.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/company', [App\Domains\Network\Companies\CompanyController::class, 'show'])->name('company.show');
    Route::post('app/company', [App\Domains\Network\Companies\CompanyController::class, 'store'])->name('company.store');
    Route::post('app/company/seats/{seat}/payer', [App\Domains\Network\Companies\CompanyController::class, 'payer'])->whereNumber('seat')->name('company.payer');
    Route::post('app/company/invites', [App\Domains\Network\Companies\CompanyController::class, 'invite'])->middleware('throttle:20,60')->name('company.invite');
    Route::post('company-invites/{token}/accept', [App\Domains\Network\Companies\CompanyController::class, 'accept'])->name('company.invite.accept');
});
Route::middleware(['web', 'noindex:always'])->get('company-invites/{token}', [App\Domains\Network\Companies\CompanyController::class, 'invitation'])->name('company.invite.show');

// Pre-launch "Reserve your city" (switch: Admin → System → Modules → Pre-launch reservations).
Route::middleware(['web', 'module:prelaunch'])->group(function (): void {
    Route::get('reserve', [App\Domains\Network\Prelaunch\ReserveController::class, 'page'])->name('reserve');
    Route::get('reserve/c/{shareId}/{size}.png', [App\Domains\Network\Prelaunch\ReserveController::class, 'image'])->where('shareId', '[0-9A-Za-z]{26}')->whereIn('size', ['og', 'square', 'story'])->middleware('throttle:120,1')->name('reserve.share.image');
    Route::get('reserve/c/{shareId}', [App\Domains\Network\Prelaunch\ReserveController::class, 'share'])->where('shareId', '[0-9A-Za-z]{26}')->name('reserve.share');
    Route::get('reserve/check', [App\Domains\Network\Prelaunch\ReserveController::class, 'check'])->middleware('throttle:60,1')->name('reserve.check');
    Route::post('reserve', [App\Domains\Network\Prelaunch\ReserveController::class, 'store'])->middleware('throttle:10,60')->name('reserve.store');
    Route::get('reserve/confirm/{token}', [App\Domains\Network\Prelaunch\ReserveController::class, 'confirm'])->middleware('noindex:always')->name('reserve.confirm');
    Route::post('reserve/claim/{token}', [App\Domains\Network\Prelaunch\ReserveController::class, 'claim'])->middleware(['auth', 'verified'])->name('reserve.claim');
    Route::get('reserve/claim/{token}', fn (string $token) => redirect('/reserve/confirm/'.$token))->middleware(['auth']);
});

// Training: lessons and quiz for members; the group switch for owners.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/training', [App\Domains\Network\Training\TrainingController::class, 'index'])->middleware('module:training')->name('training.index');
    Route::get('app/training/{industry}', [App\Domains\Network\Training\TrainingController::class, 'show'])->middleware('module:training')->name('training.show');
    Route::post('app/training/{industry}/lessons/{index}', [App\Domains\Network\Training\TrainingController::class, 'lesson'])->whereNumber('index')->middleware('module:training')->name('training.lesson');
    Route::post('app/training/{industry}/quiz', [App\Domains\Network\Training\TrainingController::class, 'submit'])->middleware('throttle:20,60')->middleware('module:training')->name('training.submit');
    Route::post('app/group/{group}/training', [App\Domains\Network\Training\TrainingController::class, 'ownerSwitch'])->name('training.switch');
    Route::get('app/training/{industry}/certificate.pdf', [App\Domains\Network\Training\TrainingController::class, 'certificate'])->middleware('module:training')->name('training.certificate');
    Route::get('app/training/{industry}/refresher', [App\Domains\Network\Training\TrainingController::class, 'refresher'])->middleware('module:training')->name('training.refresher');
    Route::post('app/team/members/{member}/remind-training', [App\Domains\Network\Training\TrainingController::class, 'remind'])->middleware('throttle:20,60')->name('training.remind');
});

// Referrals: send, inbox, sent, detail, accept and decline.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/send', [App\Domains\Referrals\Http\ReferralController::class, 'create'])->name('referrals.create');
    Route::get('app/send/preview', [App\Domains\Referrals\Http\ReferralController::class, 'preview'])->middleware('throttle:60,1')->name('referrals.preview');
    Route::get('app/send/agreement', [App\Domains\Referrals\Http\ReferralController::class, 'agreementPreview'])->middleware('throttle:60,1')->name('referrals.agreement-preview');
    Route::get('app/brokerage-forms/{form}.pdf', [App\Domains\Referrals\Http\ReferralController::class, 'referralForm'])->whereNumber('form')->name('brokerage-forms.download');
    Route::post('app/send/wait', [App\Domains\Referrals\Http\ReferralController::class, 'wait'])->middleware('throttle:20,60')->name('referrals.wait');
    Route::post('app/send/form-request', [App\Domains\Referrals\Http\ReferralController::class, 'formRequest'])->middleware('throttle:20,60')->name('referrals.form-request');
    Route::post('app/send', [App\Domains\Referrals\Http\ReferralController::class, 'store'])->middleware('throttle:30,60')->name('referrals.store');
    Route::get('app/inbox', [App\Domains\Referrals\Http\ReferralController::class, 'inbox'])->name('referrals.inbox');
    Route::get('app/sent', [App\Domains\Referrals\Http\ReferralController::class, 'sent'])->name('referrals.sent');
    Route::get('app/referrals/{referral}', [App\Domains\Referrals\Http\ReferralController::class, 'show'])->name('referrals.show');
    Route::post('app/referrals/{referral}/accept', [App\Domains\Referrals\Http\ReferralController::class, 'accept'])->name('referrals.accept');
    Route::post('app/referrals/{referral}/assign', [App\Domains\Referrals\Http\ReferralController::class, 'assign'])->name('referrals.assign');
    Route::post('app/referrals/{referral}/not-real', [App\Domains\Referrals\Http\ReferralController::class, 'notReal'])->name('referrals.not-real');
    Route::post('app/referrals/{referral}/not-real/dispute', [App\Domains\Referrals\Http\ReferralController::class, 'disputeNotReal'])->name('referrals.not-real.dispute');
    Route::get('app/team/performance', [App\Domains\Network\Teams\TeamPerformanceController::class, '__invoke'])->name('team.performance');
    Route::get('app/team/report', [App\Domains\Network\Teams\TeamReportController::class, '__invoke'])->name('team.report');
    Route::get('app/team/report.csv', [App\Domains\Network\Teams\TeamReportController::class, 'csv'])->middleware('throttle:30,60')->name('team.report.csv');
    Route::get('app/referrals/{referral}/files/{attachment}', [App\Domains\Referrals\Http\ReferralController::class, 'attachment'])->middleware('signed')->whereNumber('attachment')->name('referrals.attachment');
    Route::post('app/referrals/{referral}/close/confirm', [App\Domains\Referrals\Http\ReferralController::class, 'confirmClose'])->name('referrals.close.confirm');
    Route::post('app/referrals/{referral}/close/dispute', [App\Domains\Referrals\Http\ReferralController::class, 'disputeClose'])->name('referrals.close.dispute');
    Route::post('app/referrals/{referral}/rate', [App\Domains\Referrals\Http\ReferralController::class, 'rate'])->name('referrals.rate');
    Route::post('app/referrals/{referral}/thanks', [App\Domains\Referrals\Http\ReferralController::class, 'thank'])->name('referrals.thanks');
    Route::post('app/referrals/{referral}/thanks/public', [App\Domains\Referrals\Http\ReferralController::class, 'thanksPublic'])->name('referrals.thanks.public');
    Route::post('app/referrals/{referral}/nurture', [App\Domains\Referrals\Http\ReferralController::class, 'nurtureCheckIn'])->name('referrals.nurture');
    Route::get('app/group/{group}/team-report', [App\Domains\Referrals\Dashboard\TeamReportController::class, 'page'])->name('group.team-report');
    Route::get('app/group/{group}/team-report/export.pdf', [App\Domains\Referrals\Dashboard\TeamReportController::class, 'pdf'])->middleware('throttle:20,1')->name('group.team-report.pdf');
    Route::get('app/group/{group}/team-report/export.csv', [App\Domains\Referrals\Dashboard\TeamReportController::class, 'csv'])->middleware('throttle:20,1')->name('group.team-report.csv');
    Route::get('app/group/{group}/dashboard', [App\Domains\Referrals\Dashboard\OwnerDashboardController::class, 'page'])->name('group.dashboard');
    Route::get('app/group/{group}/dashboard/kpi/{kpi}', [App\Domains\Referrals\Dashboard\OwnerDashboardController::class, 'drill'])->where('kpi', '[a-z_]+')->name('group.dashboard.drill');
    Route::get('app/group/{group}/dashboard/export.csv', [App\Domains\Referrals\Dashboard\OwnerDashboardController::class, 'csv'])->name('group.dashboard.csv');
    Route::get('app/group/{group}/dashboard/kpi/{kpi}/export.csv', [App\Domains\Referrals\Dashboard\OwnerDashboardController::class, 'csv'])->where('kpi', '[a-z_]+')->name('group.dashboard.drill.csv');
    Route::post('app/group/{group}/dashboard/check-in', [App\Domains\Referrals\Dashboard\OwnerDashboardController::class, 'checkIn'])->middleware('throttle:20,10')->name('group.dashboard.checkin');
    // The owner menu: /app/owner/... goes to the owner's network page (or a choice when they own several).
    Route::get('app/owner/{page?}', [App\Domains\Referrals\Dashboard\OwnerDashboardController::class, 'shortcut'])->where('page', '[a-z-]+')->name('owner.shortcut');
    Route::get('app/dashboard', [App\Domains\Referrals\Dashboard\DashboardController::class, 'team'])->name('dashboard');
    Route::get('app/dashboard/kpi/{kpi}', [App\Domains\Referrals\Dashboard\DashboardController::class, 'drill'])->where('kpi', '[a-z_]+')->name('dashboard.drill');
    Route::get('app/dashboard/export.csv', [App\Domains\Referrals\Dashboard\DashboardController::class, 'csv'])->name('dashboard.csv');
    Route::get('app/dashboard/kpi/{kpi}/export.csv', [App\Domains\Referrals\Dashboard\DashboardController::class, 'csv'])->where('kpi', '[a-z_]+')->name('dashboard.drill.csv');
    Route::get('app/dashboard/export.pdf', [App\Domains\Referrals\Dashboard\DashboardController::class, 'pdf'])->middleware('throttle:10,10')->name('dashboard.pdf');
    Route::post('app/dashboard/views', [App\Domains\Referrals\Dashboard\DashboardController::class, 'saveView'])->name('dashboard.views.save');
    Route::post('app/dashboard/views/{view}/delete', [App\Domains\Referrals\Dashboard\DashboardController::class, 'deleteView'])->whereNumber('view')->name('dashboard.views.delete');
    Route::get('app/introduce', [App\Domains\Referrals\Http\IntroductionController::class, 'create'])->middleware('module:cross_industry')->name('introduce');
    Route::post('app/introduce', [App\Domains\Referrals\Http\IntroductionController::class, 'store'])->middleware('throttle:20,10')->middleware('module:cross_industry')->name('introduce.store');
    Route::post('app/referrals/{referral}/assist/{key}/{action}', [App\Domains\Referrals\Http\AssistController::class, 'act'])->where('key', '[a-z_]{2,40}')->whereIn('action', ['use', 'dismiss', 'snooze'])->middleware('throttle:60,10')->name('assist.act');
    Route::post('app/referrals/{referral}/resend', [App\Domains\Referrals\Http\ReferralController::class, 'resend'])->middleware('throttle:10,10')->name('referrals.resend');
    Route::post('app/referrals/{referral}/draft', [App\Domains\Referrals\Http\AssistController::class, 'draft'])->middleware('throttle:20,10')->middleware('module:ai_drafts')->name('assist.draft');
    Route::post('app/intake/voice', [App\Domains\Referrals\Http\IntakeMediaController::class, 'voice'])->middleware('throttle:10,10')->middleware('module:ai_intake')->name('intake.voice');
    Route::post('app/intake/{intake}/draft', [App\Domains\Referrals\Http\IntakeMediaController::class, 'draftFromTranscript'])->whereNumber('intake')->middleware('throttle:20,10')->middleware('module:ai_intake')->name('intake.draft');
    Route::post('app/intake/photo', [App\Domains\Referrals\Http\IntakeMediaController::class, 'photo'])->middleware('throttle:10,10')->middleware('module:ai_intake')->name('intake.photo');
    // Always on: referrals saved to send later (waiting for a team or for its referral form) live here too, not only AI drafts.
    Route::get('app/drafts', [App\Domains\Referrals\Http\ReferralController::class, 'drafts'])->name('drafts');
    Route::post('app/drafts/{draft}/discard', [App\Domains\Referrals\Http\ReferralController::class, 'discardDraft'])->where('draft', '[0-9A-Za-z]{26}')->name('drafts.discard');
    Route::post('app/ai/feedback', [App\Domains\Referrals\Http\ReferralController::class, 'aiFeedback'])->middleware('throttle:60,10')->name('ai.feedback');
    Route::get('app/credits', [App\Domains\Referrals\Http\ReferralController::class, 'credits'])->name('credits');
    Route::get('app/nurture', [App\Domains\Referrals\Http\ReferralController::class, 'nurtureList'])->name('nurture');
    Route::post('app/referrals/{referral}/mute', [App\Domains\Referrals\Http\ReferralController::class, 'mute'])->name('referrals.mute');
    Route::post('app/team/quick-replies', [App\Domains\Referrals\Http\ReferralController::class, 'quickReplies'])->name('team.quick-replies');
    Route::get('app/messages/search', [App\Domains\Referrals\Http\ReferralController::class, 'search'])->middleware('throttle:60,1')->name('messages.search');
    Route::post('app/referrals/{referral}/call', [App\Domains\Referrals\Http\ReferralController::class, 'logCall'])->name('referrals.call');
    Route::post('app/referrals/{referral}/stage', [App\Domains\Referrals\Http\ReferralController::class, 'stage'])->name('referrals.stage');
    Route::post('app/referrals/{referral}/note', [App\Domains\Referrals\Http\ReferralController::class, 'note'])->middleware('throttle:60,60')->name('referrals.note');
    Route::post('app/referrals/{referral}/nudge', [App\Domains\Referrals\Http\ReferralController::class, 'nudge'])->name('referrals.nudge');
    Route::post('app/referrals/{referral}/ask-client', [App\Domains\Referrals\Http\ReferralController::class, 'askClient'])->middleware('throttle:10,60')->name('referrals.ask-client');
    Route::post('app/referrals/{referral}/messages', [App\Domains\Referrals\Http\ReferralController::class, 'message'])->middleware('throttle:60,60')->name('referrals.message');
    Route::post('app/referrals/{referral}/sign', [App\Domains\Referrals\Http\ReferralController::class, 'sign'])->middleware('throttle:20,60')->name('referrals.sign');
    Route::get('app/referrals/{referral}/agreement.pdf', [App\Domains\Referrals\Http\ReferralController::class, 'agreementPdf'])->name('referrals.agreement.pdf');
    Route::get('app/referrals/{referral}/agreement-form.pdf', [App\Domains\Referrals\Http\ReferralController::class, 'agreementForm'])->name('referrals.agreement.form');
    Route::post('app/referrals/{referral}/decline', [App\Domains\Referrals\Http\ReferralController::class, 'decline'])->name('referrals.decline');
});

// One-tap accept (signed, from the email or text) and the client's private status page.
Route::middleware(['web', 'noindex:always'])->group(function (): void {
    Route::get('q/{referral}/{team}', [App\Domains\Referrals\Http\ReferralController::class, 'quick'])->middleware('signed')->whereNumber('team')->name('referrals.quick');
    Route::post('q/{referral}/{team}', [App\Domains\Referrals\Http\ReferralController::class, 'quickAccept'])->middleware(['signed', 'throttle:20,1'])->whereNumber('team')->name('referrals.quick.accept');
    Route::get('c/{token}', [App\Domains\Referrals\Http\ReferralController::class, 'clientConsent'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('referrals.client-consent');
    Route::post('c/{token}', [App\Domains\Referrals\Http\ReferralController::class, 'clientConsentConfirm'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:20,1')->name('referrals.client-consent.confirm');
    Route::get('rate/{token}', [App\Domains\Referrals\Http\ReferralController::class, 'clientRate'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('referrals.client-rate');
    Route::post('rate/{token}', [App\Domains\Referrals\Http\ReferralController::class, 'clientRateStore'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('referrals.client-rate.store');
    Route::get('r/{token}/stop-emails', [App\Domains\Referrals\Http\ReferralController::class, 'stopClientEmails'])->where('token', '[A-Za-z0-9]{40}')->middleware('signed')->name('referrals.client.stop-emails');
    Route::post('r/{token}/checkin', [App\Domains\Referrals\Http\ReferralController::class, 'clientCheckIn'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('referrals.client.checkin');
    Route::get('r/{token}', [App\Domains\Referrals\Http\ReferralController::class, 'client'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1')->name('referrals.client');
});

// Group owners: their own wording for referral messages.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/group/{group}/messages', [App\Domains\Referrals\Http\GroupWordingController::class, 'show'])->name('group.wording');
    Route::post('app/group/{group}/messages', [App\Domains\Referrals\Http\GroupWordingController::class, 'save'])->name('group.wording.save');
    Route::delete('app/group/{group}/messages/{type}', [App\Domains\Referrals\Http\GroupWordingController::class, 'reset'])->name('group.wording.reset');
});

// Pipeline board, and the owners' pipeline editor (admins can lock it).
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/pipeline', [App\Domains\Referrals\Http\PipelineController::class, 'board'])->name('pipeline.board');
    Route::get('app/group/{group}/pipeline', [App\Domains\Referrals\Http\PipelineController::class, 'edit'])->name('group.pipeline');
    Route::put('app/group/{group}/pipeline', [App\Domains\Referrals\Http\PipelineController::class, 'save'])->name('group.pipeline.save');
    Route::post('app/group/{group}/pipeline/lock', [App\Domains\Referrals\Http\PipelineController::class, 'lock'])->name('group.pipeline.lock');
});

// Performance: service score, report cards, approved time off.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/performance', [App\Domains\Referrals\Http\PerformanceController::class, 'show'])->name('performance');
    Route::post('app/performance/time-off', [App\Domains\Referrals\Http\PerformanceController::class, 'addTimeOff'])->name('performance.time-off');
    Route::delete('app/performance/time-off/{id}', [App\Domains\Referrals\Http\PerformanceController::class, 'removeTimeOff'])->whereNumber('id')->name('performance.time-off.remove');
});

// Seat challenges: holders appeal and choose; group owners and admins decide; admins can cancel.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::post('app/challenges/{id}/appeal', [App\Domains\Referrals\Http\ChallengeController::class, 'appeal'])->whereNumber('id')->name('challenges.appeal');
    Route::post('app/challenges/{id}/choice', [App\Domains\Referrals\Http\ChallengeController::class, 'choose'])->whereNumber('id')->name('challenges.choice');
    Route::get('app/group/{group}/challenges', [App\Domains\Referrals\Http\ChallengeController::class, 'index'])->name('group.challenges');
    Route::post('app/challenges/{id}/decide', [App\Domains\Referrals\Http\ChallengeController::class, 'decide'])->whereNumber('id')->name('challenges.decide');
    Route::post('app/challenges/{id}/cancel', [App\Domains\Referrals\Http\ChallengeController::class, 'cancel'])->whereNumber('id')->name('challenges.cancel');
});

// Referral fees (Tier A): earnings, statements, paid/received, export; per-referral proposals; the owner's default.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/earnings', [App\Domains\Referrals\Http\FeeController::class, 'index'])->name('earnings');
    Route::get('app/earnings/{year}.pdf', [App\Domains\Referrals\Http\FeeController::class, 'yearPdf'])->where('year', '20[0-9]{2}')->name('earnings.year');
    Route::get('app/earnings/export.csv', [App\Domains\Referrals\Http\FeeController::class, 'export'])->name('earnings.export');
    Route::get('app/earnings/{fee}/statement.pdf', [App\Domains\Referrals\Http\FeeController::class, 'statement'])->whereNumber('fee')->name('earnings.statement');
    Route::post('app/earnings/{fee}/paid', [App\Domains\Referrals\Http\FeeController::class, 'paid'])->whereNumber('fee')->name('earnings.paid');
    Route::post('app/earnings/{fee}/received', [App\Domains\Referrals\Http\FeeController::class, 'received'])->whereNumber('fee')->name('earnings.received');
    Route::post('app/referrals/{referral}/fee', [App\Domains\Referrals\Http\FeeController::class, 'propose'])->name('referrals.fee.propose');
    Route::post('app/referrals/{referral}/fee/accept', [App\Domains\Referrals\Http\FeeController::class, 'accept'])->name('referrals.fee.accept');
    Route::post('app/referrals/{referral}/fee/decline', [App\Domains\Referrals\Http\FeeController::class, 'decline'])->name('referrals.fee.decline');
    Route::post('app/group/{group}/fee', [App\Domains\Referrals\Http\FeeController::class, 'groupDefault'])->name('group.fee');
    // W-9s for the side that's paid referral fees, and the paying side's year summary.
    Route::get('app/tax-form', [App\Domains\Referrals\Http\TaxFormController::class, 'show'])->name('tax-form');
    Route::post('app/tax-form', [App\Domains\Referrals\Http\TaxFormController::class, 'fill'])->middleware('throttle:10,60')->name('tax-form.fill');
    Route::post('app/tax-form/{owner}/upload', [App\Domains\Referrals\Http\TaxFormController::class, 'upload'])->whereIn('owner', ['team', 'brokerage'])->middleware('throttle:10,60')->name('tax-form.upload');
    Route::get('app/tax-forms/{form}.pdf', [App\Domains\Referrals\Http\TaxFormController::class, 'file'])->whereNumber('form')->middleware('throttle:60,10')->name('tax-form.file');
    Route::get('app/earnings/paid-{year}.csv', [App\Domains\Referrals\Http\TaxFormController::class, 'yearCsv'])->where('year', '20[0-9]{2}')->name('earnings.paid-year');
});

// Dispute centre (group owners and admins), and fee disputes by the paying team.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/group/{group}/disputes', [App\Domains\Referrals\Http\DisputeController::class, 'index'])->name('group.disputes');
    Route::post('app/earnings/{fee}/dispute', [App\Domains\Referrals\Http\DisputeController::class, 'disputeFee'])->whereNumber('fee')->name('earnings.dispute');
    Route::post('app/disputes/close/{referral}', [App\Domains\Referrals\Http\DisputeController::class, 'resolveClose'])->name('disputes.close');
    Route::post('app/disputes/fee/{fee}', [App\Domains\Referrals\Http\DisputeController::class, 'resolveFee'])->whereNumber('fee')->name('disputes.fee');
});

// Public "refer to me" profiles.
Route::middleware(['web'])->group(function (): void {
    Route::get('t/{slug}', [App\Domains\Network\Profiles\ProfileController::class, 'show'])->where('slug', '[a-z0-9-]+')->middleware('throttle:120,1')->name('profile.public');
    // The standard broker-to-broker referral agreement, for anyone choosing it (no personal data in it).
    // A shareable link to claim a city in a network: sign up or sign in, then straight to the claim form.
    Route::get('claim/{slug}', [App\Domains\Network\Seats\Http\SeatController::class, 'claimLink'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1')->name('claim.link');
    Route::get('referral-agreement.pdf', [App\Domains\Network\Brokers\BrokerageController::class, 'standardPdf'])->middleware('throttle:60,1')->name('referral-agreement');
    Route::get('join/{code}', [App\Domains\Network\Invites\InviteController::class, 'join'])->where('code', '[a-zA-Z0-9]{8}')->middleware('throttle:60,1')->name('invite.join');
    Route::get('t/{slug}/qr.svg', [App\Domains\Network\Profiles\ProfileController::class, 'qr'])->where('slug', '[a-z0-9-]+')->name('profile.qr');
    Route::post('t/{slug}/refer', [App\Domains\Network\Profiles\ProfileController::class, 'refer'])->where('slug', '[a-z0-9-]+')->middleware('throttle:5,60')->name('profile.refer');
    Route::get('t/{slug}/confirm/{token}', [App\Domains\Network\Profiles\ProfileController::class, 'confirm'])->where(['slug' => '[a-z0-9-]+', 'token' => '[A-Za-z0-9]{40}'])->middleware('throttle:20,1')->name('profile.confirm');
});
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/share', [App\Domains\Network\Profiles\ShareController::class, 'show'])->name('share');
    Route::post('app/share/public', [App\Domains\Network\Profiles\ShareController::class, 'toggle'])->name('share.public');
    Route::post('app/share/widget-domains', [App\Domains\Network\Profiles\ShareController::class, 'widgetDomains'])->name('share.widget-domains');
    Route::get('app/share/card.pdf', [App\Domains\Network\Profiles\ShareController::class, 'card'])->name('share.card');
    Route::get('app/invites', [App\Domains\Network\Invites\InviteController::class, 'show'])->name('invites');
    Route::get('app/profile-leads', [App\Domains\Network\Profiles\ShareController::class, 'leads'])->name('profile-leads');
    Route::post('app/profile-leads/{lead}', [App\Domains\Network\Profiles\ShareController::class, 'leadStatus'])->whereNumber('lead')->name('profile-leads.status');
});

Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:industries.manage'])->group(function (): void {
    Route::get('admin/pairings', [App\Domains\Referrals\Http\IntroductionController::class, 'pairings'])->name('admin.pairings');
    Route::post('admin/pairings', [App\Domains\Referrals\Http\IntroductionController::class, 'savePairing'])->name('admin.pairings.save');
});

// One-tap confirmation from the chat bot: a signed link (30 minutes, single use), no login needed.
Route::middleware(['web', 'noindex:always', 'signed', 'throttle:20,10'])->group(function (): void {
    Route::get('bot/confirm/{draft}', [App\Domains\Referrals\Bot\BotConfirmController::class, 'show'])->where('draft', '[0-9A-Za-z]{26}')->middleware('module:chat_bot')->name('bot.confirm');
    Route::post('bot/confirm/{draft}', [App\Domains\Referrals\Bot\BotConfirmController::class, 'send'])->where('draft', '[0-9A-Za-z]{26}')->middleware('module:chat_bot')->name('bot.confirm.send');
});

// AI training videos: platform admins (industry default) and group owners (their network). Off with the "AI training videos" switch.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', 'module:ai_videos'])->group(function (): void {
    foreach (['admin/training/{industry}/videos' => 'admin.training.videos', 'app/group/{group}/training-video' => 'group.training-video'] as $base => $name) {
        Route::middleware(str_starts_with($base, 'admin/') ? [EnsureStaff::class, 'can:industries.manage'] : [])->group(function () use ($base, $name): void {
            Route::get($base, [App\Domains\Network\Training\Video\VideoStudioController::class, 'page'])->name($name);
            Route::post($base.'/scripts', [App\Domains\Network\Training\Video\VideoStudioController::class, 'store'])->name($name.'.store');
            Route::post($base.'/draft', [App\Domains\Network\Training\Video\VideoStudioController::class, 'draft'])->middleware('throttle:10,10')->name($name.'.draft');
            Route::post($base.'/scripts/{script}', [App\Domains\Network\Training\Video\VideoStudioController::class, 'update'])->where('script', '[0-9A-Za-z]{26}')->name($name.'.update');
            Route::post($base.'/scripts/{script}/{action}', [App\Domains\Network\Training\Video\VideoStudioController::class, 'act'])->where('script', '[0-9A-Za-z]{26}')->whereIn('action', ['submit', 'approve', 'render', 'publish', 'rollback'])->middleware('throttle:30,10')->name($name.'.act');
        });
    }
});
Route::post('webhooks/heygen', [App\Domains\Network\Training\Video\VideoStudioController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.heygen');

// Super admin: the network dashboard and CRM ("view referrals"); revenue ("view revenue").
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class])->group(function (): void {
    Route::middleware('can:referrals.view')->group(function (): void {
        Route::get('admin/network', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'dashboard'])->name('admin.network');
        Route::get('admin/network/kpi/{kpi}', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'drill'])->where('kpi', '[a-z_]+')->name('admin.network.drill');
        Route::get('admin/referrals', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'crm'])->name('admin.referrals');
        Route::get('admin/referrals/export.csv', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'crmCsv'])->name('admin.referrals.csv');
        Route::post('admin/referrals/{referral}/reveal', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'reveal'])->middleware('throttle:20,10')->name('admin.referrals.reveal');
    });
    Route::middleware('can:revenue.view')->group(function (): void {
        Route::get('admin/revenue', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'revenuePage'])->name('admin.revenue');
        Route::get('admin/revenue/export.csv', [App\Domains\Referrals\Dashboard\NetworkAdminController::class, 'revenueCsv'])->name('admin.revenue.csv');
    });
});

// Reports: Admin → Reports (the whole network) and Owner → Reports (that network only).
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function () {
    foreach (['admin/reports' => 'admin.reports', 'app/group/{group}/reports' => 'group.reports'] as $base => $name) {
        Route::middleware(str_starts_with($base, 'admin/') ? [EnsureStaff::class, 'can:referrals.view'] : [])->group(function () use ($base, $name): void {
            Route::get($base, [App\Domains\Platform\Reports\ReportsController::class, 'index'])->name($name);
            Route::post($base.'/preview', [App\Domains\Platform\Reports\ReportsController::class, 'preview'])->middleware('throttle:30,1')->name($name.'.preview');
            Route::post($base, [App\Domains\Platform\Reports\ReportsController::class, 'save'])->name($name.'.save');
            Route::get($base.'/{report}/export.csv', [App\Domains\Platform\Reports\ReportsController::class, 'export'])->where('report', '[0-9A-Za-z]{26}')->middleware('throttle:20,10')->name($name.'.export');
            Route::post($base.'/{report}/delete', [App\Domains\Platform\Reports\ReportsController::class, 'destroy'])->where('report', '[0-9A-Za-z]{26}')->name($name.'.delete');
            Route::post($base.'/{report}/schedules', [App\Domains\Platform\Reports\ReportsController::class, 'schedule'])->where('report', '[0-9A-Za-z]{26}')->name($name.'.schedule');
            Route::post($base.'/schedules/{schedule}/{action}', [App\Domains\Platform\Reports\ReportsController::class, 'scheduleAction'])->whereNumber('schedule')->whereIn('action', ['pause', 'resume', 'delete'])->name($name.'.schedule.action');
        });
    }
    Route::get('reports/file/{file}', [App\Domains\Platform\Reports\ReportsController::class, 'file'])->name('reports.file');
});

// Public directory (Sprint 40): groups, industry by state, city pages; cached at the edge and purged when seats change.
Route::middleware(['web', 'edge.cache', 'throttle:120,1'])->group(function (): void {
    Route::get('groups', [App\Domains\Network\Directory\DirectoryController::class, 'index'])->name('groups.directory');
    Route::get('groups/{slug}', [App\Domains\Network\Directory\DirectoryController::class, 'group'])->where('slug', '[a-z0-9-]+')->name('directory.group');
    Route::get('industries/{industry}/{state}', [App\Domains\Network\Directory\DirectoryController::class, 'state'])->where(['industry' => '[a-z0-9-]+', 'state' => '[a-zA-Z]{2}'])->name('directory.state');
    Route::get('industries/{industry}/{state}/{city}', [App\Domains\Network\Directory\DirectoryController::class, 'city'])->where(['industry' => '[a-z0-9-]+', 'state' => '[a-zA-Z]{2}', 'city' => '[a-z0-9-]+'])->name('directory.city');
});
Route::middleware(['web', 'throttle:30,1'])->get('claim/{group}/{city}', [App\Domains\Network\Directory\DirectoryController::class, 'claim'])
    ->where(['group' => '[a-z0-9-]+', 'city' => '[0-9]+'])->name('directory.claim');

// "Find a trusted pro" (Sprint 41): public requests, the phone check and confirmation; members' open request board.
Route::middleware(['web', 'edge.cache'])->get('find-a-pro', [App\Domains\Referrals\Consumer\FindAProController::class, 'index'])->name('find-a-pro');
Route::middleware(['web', 'noindex:always'])->group(function (): void {
    Route::get('request/token', [App\Domains\Referrals\Consumer\FindAProController::class, 'token'])->middleware('throttle:60,1')->name('consumer.token');
    Route::post('find-a-pro', [App\Domains\Referrals\Consumer\FindAProController::class, 'go'])->middleware('throttle:60,1')->name('find-a-pro.go');
    Route::post('request/{group}/{city}', [App\Domains\Referrals\Consumer\FindAProController::class, 'store'])->where(['group' => '[a-z0-9-]+', 'city' => '[0-9]+'])->middleware('throttle:5,60')->name('consumer.store');
    Route::get('request/{ulid}/verify', [App\Domains\Referrals\Consumer\FindAProController::class, 'verifyForm'])->where('ulid', '[0-9A-Za-z]{26}')->name('consumer.verify');
    Route::post('request/{ulid}/verify', [App\Domains\Referrals\Consumer\FindAProController::class, 'verify'])->where('ulid', '[0-9A-Za-z]{26}')->middleware('throttle:10,10')->name('consumer.verify.post');
    Route::post('request/{ulid}/resend', [App\Domains\Referrals\Consumer\FindAProController::class, 'resend'])->where('ulid', '[0-9A-Za-z]{26}')->middleware('throttle:3,10')->name('consumer.resend');
    Route::get('request/{ulid}/done', [App\Domains\Referrals\Consumer\FindAProController::class, 'done'])->where('ulid', '[0-9A-Za-z]{26}')->name('consumer.done');
});
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/requests', [App\Domains\Referrals\Consumer\FindAProController::class, 'board'])->name('consumer.board');
    Route::post('app/requests/{ulid}/take', [App\Domains\Referrals\Consumer\FindAProController::class, 'take'])->where('ulid', '[0-9A-Za-z]{26}')->middleware('throttle:30,1')->name('consumer.take');
});

// Embeddable widgets (Sprint 42): no sessions or cookies; the frames are allowed only on each team's own websites.
Route::middleware(['throttle:600,1'])->group(function (): void {
    Route::get('embed/v1.js', [App\Domains\Network\Profiles\Widgets\EmbedController::class, 'script'])->name('embed.script');
    Route::get('embed/{slug}/{widget}', [App\Domains\Network\Profiles\Widgets\EmbedController::class, 'frame'])->where(['slug' => '[a-z0-9-]+', 'widget' => 'badge|reviews|button'])->name('embed.frame');
    Route::get('embed/{slug}/go/{widget}', [App\Domains\Network\Profiles\Widgets\EmbedController::class, 'go'])->where(['slug' => '[a-z0-9-]+', 'widget' => 'badge|reviews|button'])->name('embed.go');
});

// The interactive network map (Sprint 42): data, and a page anyone can embed. No sessions; short edge cache.
Route::middleware(['throttle:300,1'])->group(function (): void {
    Route::get('map/group/{slug}.json', [App\Domains\Network\Directory\MapController::class, 'group'])->where('slug', '[a-z0-9-]+')->name('map.group');
    Route::get('map/industry/{slug}.json', [App\Domains\Network\Directory\MapController::class, 'industry'])->where('slug', '[a-z0-9-]+')->name('map.industry');
    Route::get('embed/map/{kind}/{slug}', [App\Domains\Network\Directory\MapController::class, 'embed'])->where(['kind' => 'group|industry', 'slug' => '[a-z0-9-]+'])->name('map.embed');
});

// Brokers: the team's Brokerage page, the broker's approval page (public, from the email link) and the Platform Terms admin.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->group(function (): void {
    Route::get('app/brokerage', [App\Domains\Network\Brokers\BrokerageController::class, 'show'])->name('brokerage.show');
    Route::post('app/brokerage', [App\Domains\Network\Brokers\BrokerageController::class, 'store'])->middleware('throttle:10,60')->name('brokerage.store');
    Route::post('app/brokerage/form', [App\Domains\Network\Brokers\BrokerageController::class, 'form'])->middleware('throttle:10,60')->name('brokerage.form');
    Route::post('app/brokerage/standard', [App\Domains\Network\Brokers\BrokerageController::class, 'standard'])->middleware('throttle:10,60')->name('brokerage.standard');
    Route::get('app/brokerage/form.pdf', [App\Domains\Network\Brokers\BrokerageController::class, 'download'])->name('brokerage.form.download');
    Route::post('app/brokerage/resend', [App\Domains\Network\Brokers\BrokerageController::class, 'resend'])->middleware('throttle:6,60')->name('brokerage.resend');
});
// The broker office: a brokerage's teams, referrals, agreements to countersign, signed copies, fees and referral form.
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified'])->prefix('broker/office')->group(function (): void {
    Route::get('/', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'show'])->name('broker.office');
    Route::post('teams/{row}', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'team'])->whereNumber('row')->middleware('throttle:30,10')->name('broker.office.team');
    Route::post('agreements/{agreement}', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'agreement'])->whereNumber('agreement')->middleware('throttle:30,10')->name('broker.office.agreement');
    Route::get('agreements/{agreement}/{kind}.pdf', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'agreementFile'])->whereNumber('agreement')->whereIn('kind', ['signed', 'form'])->name('broker.office.agreement-file');
    Route::post('fees/{fee}/{action}', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'fee'])->whereNumber('fee')->whereIn('action', ['paid', 'received'])->middleware('throttle:30,10')->name('broker.office.fee');
    Route::get('fees/{fee}/statement.pdf', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'feeStatement'])->whereNumber('fee')->name('broker.office.fee-statement');
    Route::post('form', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'upload'])->middleware('throttle:10,60')->name('broker.office.form');
    Route::get('forms/{form}.pdf', [App\Domains\Network\Brokers\BrokerOfficeController::class, 'formFile'])->whereNumber('form')->name('broker.office.form-file');
    Route::post('tax-form', [App\Domains\Referrals\Http\TaxFormController::class, 'brokerFill'])->middleware('throttle:10,60')->name('broker.office.tax-fill');
    Route::post('tax-form/upload', [App\Domains\Referrals\Http\TaxFormController::class, 'brokerUpload'])->middleware('throttle:10,60')->name('broker.office.tax-upload');
});
Route::middleware(['web', 'noindex:always', 'throttle:30,10'])->group(function (): void {
    // A broker countersigning a referral agreement (or rejecting it, or giving a revised form), from the email link.
    Route::get('broker/agreement/{token}', [App\Domains\Network\Brokers\BrokerAgreementController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('broker.agreement');
    Route::get('broker/agreement/{token}/form.pdf', [App\Domains\Network\Brokers\BrokerAgreementController::class, 'form'])->where('token', '[A-Za-z0-9]{48}')->name('broker.agreement.form');
    Route::post('broker/agreement/{token}/approve', [App\Domains\Network\Brokers\BrokerAgreementController::class, 'approve'])->where('token', '[A-Za-z0-9]{48}')->name('broker.agreement.approve');
    Route::post('broker/agreement/{token}/reject', [App\Domains\Network\Brokers\BrokerAgreementController::class, 'reject'])->where('token', '[A-Za-z0-9]{48}')->name('broker.agreement.reject');
    Route::post('broker/agreement/{token}/revise', [App\Domains\Network\Brokers\BrokerAgreementController::class, 'revise'])->where('token', '[A-Za-z0-9]{48}')->name('broker.agreement.revise');
    Route::get('broker/{token}', [App\Domains\Network\Brokers\BrokerApprovalController::class, 'show'])->where('token', '[A-Za-z0-9]{48}')->name('broker.show');
    Route::post('broker/{token}/approve', [App\Domains\Network\Brokers\BrokerApprovalController::class, 'approve'])->where('token', '[A-Za-z0-9]{48}')->name('broker.approve');
    Route::post('broker/{token}/decline', [App\Domains\Network\Brokers\BrokerApprovalController::class, 'decline'])->where('token', '[A-Za-z0-9]{48}')->name('broker.decline');
});
Route::middleware(['web', 'noindex:always', 'auth', EnsureAccountIsActive::class, 'verified', EnsureStaff::class, 'can:industries.manage'])->group(function (): void {
    Route::get('admin/platform-terms', [App\Domains\Network\Brokers\AdminPlatformTermsController::class, 'show'])->name('admin.platform-terms');
    Route::get('admin/referral-forms', [App\Domains\Network\Brokers\AdminReferralFormsController::class, 'index'])->name('admin.referral-forms');
    Route::get('admin/referral-forms/{form}.pdf', [App\Domains\Network\Brokers\AdminReferralFormsController::class, 'download'])->whereNumber('form')->name('admin.referral-forms.download');
    Route::post('admin/platform-terms/approve', [App\Domains\Network\Brokers\AdminPlatformTermsController::class, 'approve'])->name('admin.platform-terms.approve');
});
