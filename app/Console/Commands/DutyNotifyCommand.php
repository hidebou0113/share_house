<?php

namespace App\Console\Commands;

use App\Support\DutyReminderPlanner;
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
        {--dry-run : Show the reminder for tomorrow without sending it}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send the garbage duty reminder for tomorrow\'s collection day';

    /**
     * Execute the console command.
     */
    public function handle(DutyReminderPlanner $planner): int
    {
        if (! $this->option('dry-run')) {
            // Sending through LINE is added later; until then only the dry run is available.
            $this->components->error('Sending is not available yet. Run with --dry-run.');

            return self::FAILURE;
        }

        $plan = $planner->planForTomorrow();
        $date = $plan->collectionDate->toDateString();

        $this->components->info('Dry run: nothing is sent.');

        if ($plan->garbageType === null) {
            $this->line(sprintf('Tomorrow (%s) is not a collection day.', $date));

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
        $this->components->twoColumnDetail('Would send', $plan->shouldSend() ? 'Yes' : 'No');

        return self::SUCCESS;
    }
}
