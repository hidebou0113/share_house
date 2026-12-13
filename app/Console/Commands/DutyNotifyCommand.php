<?php

namespace App\Console\Commands;

use App\Models\DutyReport;
use App\Support\DutyReminderPlanner;
use App\Support\DutyReminderSender;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;

class DutyNotifyCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'duty:notify
        {--morning : Send the morning reminder for today\'s collection day instead of the evening one for tomorrow}
        {--dry-run : Show the reminder without sending it}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send the garbage duty reminder for tomorrow\'s collection day';

    /**
     * Execute the console command.
     */
    public function handle(DutyReminderPlanner $planner, DutyReminderSender $sender): int
    {
        if (! $this->option('dry-run')) {
            return $this->send($sender);
        }

        $morning = (bool) $this->option('morning');
        $plan = $morning ? $planner->planForToday() : $planner->planForTomorrow();
        $date = $plan->collectionDate->toDateString();

        $this->components->info('Dry run: nothing is sent.');

        if ($plan->garbageType === null) {
            $this->line(sprintf('%s (%s) is not a collection day.', $morning ? 'Today' : 'Tomorrow', $date));

            return self::SUCCESS;
        }

        $assignee = $plan->assignment?->rotationMembership->user->name;

        $this->components->twoColumnDetail('Collection date', $date);
        $this->components->twoColumnDetail('Garbage', $plan->garbageType->label());
        $this->components->twoColumnDetail('Assignee', $assignee ?? sprintf(
            'Not confirmed for the week of %s',
            $plan->collectionDate->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
        ));
        $this->components->twoColumnDetail('Stopped', $plan->skip === null
            ? 'No'
            : 'Yes'.($plan->skip->reason === null ? '' : ' ('.$plan->skip->reason.')'));
        $reported = $morning && DutyReport::query()->where('collection_date', $date)->exists();

        if ($morning) {
            $this->components->twoColumnDetail('Reported as put out', $reported ? 'Yes' : 'No');
        }

        $this->components->twoColumnDetail('Would send', $plan->shouldSend() && ! $reported ? 'Yes' : 'No');

        return self::SUCCESS;
    }

    /**
     * Send tomorrow's reminder and report how it stands. A failed reminder does not fail the command, because the
     * record keeps the reason and the next run must not be blocked.
     */
    private function send(DutyReminderSender $sender): int
    {
        $morning = (bool) $this->option('morning');
        $notification = $morning ? $sender->sendForToday() : $sender->sendForTomorrow();

        if ($notification === null) {
            $this->line($morning ? 'No morning reminder to send for today.' : 'No reminder to send for tomorrow.');

            return self::SUCCESS;
        }

        $this->components->twoColumnDetail('Collection date', $notification->collection_date->toDateString());
        $this->components->twoColumnDetail('Status', $notification->status->value);
        $this->components->twoColumnDetail('Attempts', (string) $notification->attempts);

        if ($notification->last_error !== null) {
            $this->components->twoColumnDetail('Last error', $notification->last_error);
        }

        return self::SUCCESS;
    }
}
