<?php

use App\Http\Controllers\Settings\AccountPreferencesController;
use App\Http\Controllers\Settings\ContributionPolicyController;
use App\Http\Controllers\Settings\FirstPasswordController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\RegistrationReviewController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SocietyProfileController;
use App\Http\Middleware\EnsureAccountIsReady;
/* @chisel-password-confirmation */
use Illuminate\Auth\Middleware\RequirePassword;
/* @end-chisel-password-confirmation */
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('first-password', [FirstPasswordController::class, 'edit'])->name('first-password.edit');
    Route::put('first-password', [FirstPasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('first-password.update');

    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', EnsureAccountIsReady::class])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        /* @chisel-password-confirmation */
        ->middleware(RequirePassword::class)
        /* @end-chisel-password-confirmation */
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
    Route::middleware(['can:'.SocietyProfileController::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->prefix('settings/society-profile')->name('society-profile.')->group(function () {
            Route::get('/', [SocietyProfileController::class, 'index'])->name('index');
            Route::post('/', [SocietyProfileController::class, 'store'])->middleware('throttle:10,1')->name('store');
            Route::post('{review}/decision', [SocietyProfileController::class, 'decide'])->name('decide');
            Route::get('{review}/logo', [SocietyProfileController::class, 'reviewLogo'])->name('logo');
            Route::get('{review}/media/{slot}', [SocietyProfileController::class, 'reviewMedia'])
                ->whereIn('slot', SocietyProfileController::MEDIA)->name('media');
        });
    Route::middleware(['can:'.ContributionPolicyController::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->prefix('settings/contribution-policy')->name('contribution-policy.')->group(function () {
            Route::get('/', [ContributionPolicyController::class, 'index'])->name('index');
            Route::post('/', [ContributionPolicyController::class, 'store'])->middleware('throttle:10,1')->name('store');
            Route::post('{policy}/approve', [ContributionPolicyController::class, 'approve'])->name('approve');
            Route::post('{policy}/reject', [ContributionPolicyController::class, 'reject'])->name('reject');
        });
    Route::get('settings/preferences', [AccountPreferencesController::class, 'edit'])->name('account-preferences.edit');
    Route::patch('settings/preferences/password-confirmation', [AccountPreferencesController::class, 'updatePasswordConfirmation'])
        ->name('account-preferences.password-confirmation');
    Route::post('settings/preferences/locale/{locale}', [AccountPreferencesController::class, 'updateLocale'])
        ->whereIn('locale', ['bn', 'en'])->name('account-preferences.locale');

    Route::middleware(['can:'.RegistrationReviewController::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->prefix('settings/registration')->name('registration-review.')->group(function () {
            Route::get('/', [RegistrationReviewController::class, 'index'])->name('index');
            Route::post('/', [RegistrationReviewController::class, 'store'])->middleware('throttle:10,1')->name('store');
            Route::get('{review}/evidence', [RegistrationReviewController::class, 'download'])->name('download');
            Route::post('{review}/decision', [RegistrationReviewController::class, 'decide'])->name('decide');
        });
});

/* @chisel-passkeys */
Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
/* @end-chisel-passkeys */
