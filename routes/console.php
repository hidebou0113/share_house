<?php

use App\Support\JapanClock;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('rotation:assign')
    ->weeklyOn(1, '0:05')
    ->timezone(JapanClock::TIMEZONE)
    ->withoutOverlapping();
