<?php

use App\Actions\ManageMemberAccount;
use App\Http\Controllers\Settings\MemberAccountAccessController;
use App\Http\Middleware\EnsureAccountIsReady;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => inertia('welcome', [
    'title' => __('cooperative.name'),
    'signIn' => __('cooperative.sign_in'),
    'dashboardLabel' => __('cooperative.dashboard'),
    'locale' => app()->getLocale(),
    'localeAction' => route('locale.update', ['locale' => app()->isLocale('bn') ? 'en' : 'bn']),
    'csrfToken' => csrf_token(),
]))->name('home');

Route::post('/locale/{locale}', fn (string $locale) => to_route('home')->withCookie(
    cookie('locale', $locale, 60 * 24 * 365),
))->whereIn('locale', ['bn', 'en'])->name('locale.update');

Route::middleware(['auth', EnsureAccountIsReady::class])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::middleware(['can:'.ManageMemberAccount::PERMISSION, RequirePassword::using('password.confirm', 600)])
        ->group(function () {
            Route::get('member-account-access', [MemberAccountAccessController::class, 'index'])->name('member-account-access.index');
            Route::post('member-account-access/{user}', [MemberAccountAccessController::class, 'update'])
                ->middleware('throttle:10,1')
                ->name('member-account-access.update');
        });
});

require __DIR__.'/settings.php';
