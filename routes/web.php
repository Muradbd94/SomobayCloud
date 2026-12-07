<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => inertia('welcome', [
    'title' => __('cooperative.name'),
    'signIn' => __('cooperative.sign_in'),
    'dashboardLabel' => __('cooperative.dashboard'),
]))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
