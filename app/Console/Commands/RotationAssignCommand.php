<?php

namespace App\Console\Commands;

use App\Support\DutyAssignmentException;
use App\Support\DutyRotation;
use App\Support\JapanClock;
use App\Support\RotationBusyException;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;

class RotationAssignCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rotation:assign';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Confirm the garbage duty of the current week, filling any missed weeks in order';

    /**
     * Execute the console command.
     */
    public function handle(DutyRotation $rotation, JapanClock $clock): int
    {
        $week = $clock->today()->startOfWeek(CarbonInterface::MONDAY);

        try {
            $assignment = $rotation->ensureAssignmentFor($week);
        } catch (DutyAssignmentException|RotationBusyException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($assignment === null) {
            $this->components->warn(sprintf('No duty was confirmed for the week of %s.', $week->toDateString()));

            return self::SUCCESS;
        }

        $assignment->loadMissing('rotationMembership.user');

        $this->components->info(sprintf(
            '%s is on duty in the week of %s.',
            $assignment->rotationMembership->user->name,
            $week->toDateString(),
        ));

        return self::SUCCESS;
    }
}
