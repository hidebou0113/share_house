<?php

namespace App\Console\Commands;

use App\Enums\DutyNotificationKind;
use App\Enums\DutyNotificationStatus;
use App\Models\DutyNotification;
use App\Support\JapanClock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class DutyStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'duty:status
        {--limit=10 : How many recent collection days to show}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show how the recent garbage duty reminders were sent';

    /**
     * Execute the console command.
     */
    public function handle(JapanClock $clock): int
    {
        $validator = Validator::make(['limit' => $this->option('limit')], [
            'limit' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $notifications = DutyNotification::query()
            ->with('user')
            ->orderByDesc('collection_date')
            ->orderByDesc('id')
            ->limit((int) $validator->validated()['limit'])
            ->get();

        if ($notifications->isEmpty()) {
            $this->line('No reminders have been recorded yet.');

            return self::SUCCESS;
        }

        // Compared as date strings: the stored date and Japan's today are in different timezones.
        $today = $clock->today();

        $this->table(
            ['Collection date', 'Kind', 'Garbage', 'Recipient', 'Status', 'Attempts', 'Sent at (JST)', 'Last error'],
            $notifications->map(fn (DutyNotification $notification): array => [
                $notification->collection_date->toDateString(),
                $notification->kind->value,
                $notification->garbage_type->label(),
                $notification->user->name,
                // A reminder still pending on its collection day was never delivered and is not retried any more.
                // A morning reminder is retried until 8:20 on the day, so it counts as not sent from the next day.
                $notification->status === DutyNotificationStatus::Pending
                    && ($notification->kind === DutyNotificationKind::Morning
                        ? $notification->collection_date->toDateString() < $today->toDateString()
                        : $notification->collection_date->toDateString() <= $today->toDateString())
                    ? 'pending (not sent)'
                    : $notification->status->value,
                $notification->attempts,
                $notification->sent_at?->setTimezone(JapanClock::TIMEZONE)->format('Y-m-d H:i') ?? '-',
                $notification->last_error ?? '-',
            ])->all(),
        );

        return self::SUCCESS;
    }
}
