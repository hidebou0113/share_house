<?php

use App\Support\JapanClock;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Runs every hour, so a failed or missed run is retried soon; deciding a confirmed week again changes nothing.
Schedule::command('rotation:assign')
    ->hourlyAt(5)
    ->timezone(JapanClock::TIMEZONE)
    ->withoutOverlapping();

// A resident is resident through the move-out date, so their LINE account is unlinked the day after.
Schedule::command('line:unlink-moved-out')
    ->dailyAt('00:15')
    ->timezone(JapanClock::TIMEZONE)
    ->withoutOverlapping();
