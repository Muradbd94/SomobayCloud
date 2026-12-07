<?php

use App\Http\Middleware\EnsureAccountIsReady;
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
});

require __DIR__.'/settings.php';
