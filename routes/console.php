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
    // A run that dies keeps its lock for 55 minutes only, so the next hourly run is not skipped.
    ->withoutOverlapping(55);

// A resident is resident through the move-out date, so their LINE account is unlinked the day after.
Schedule::command('line:unlink-moved-out')
    ->dailyAt('00:15')
    ->timezone(JapanClock::TIMEZONE)
    // Short expiry, so a run that dies does not hold the lock until the next day's run.
    ->withoutOverlapping(60);

// Reminders go out the evening before. Every 10 minutes until 22:50, so a retryable failure is retried
// (DutyReminderSender::MAX_ATTEMPTS); the retry key keeps a reminder from being delivered twice.
Schedule::command('duty:notify')
    ->everyTenMinutes()
    ->between('20:00', '22:50')
    ->timezone(JapanClock::TIMEZONE)
    // A run that dies keeps its lock for 9 minutes only, so the next run 10 minutes later is not skipped.
    ->withoutOverlapping(9);

// The morning reminder on the collection day (#106), unless the assignee already reported it was put out.
// Every 10 minutes from 7:30 until 8:20, before the 8:30 deadline, so a retryable failure is retried.
Schedule::command('duty:notify --morning')
    ->everyTenMinutes()
    ->between('07:30', '08:20')
    ->timezone(JapanClock::TIMEZONE)
    ->withoutOverlapping(9);

// Sends queued mail, such as password reset links, so production needs only the scheduler's cron entry.
Schedule::command('queue:work --stop-when-empty --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(2);
