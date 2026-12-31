<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily, so members activated during the month receive the current month's obligation. Re-runs are idempotent.
Schedule::command('contributions:generate')->dailyAt('00:30')->timezone('Asia/Dhaka')->withoutOverlapping()->onOneServer();
