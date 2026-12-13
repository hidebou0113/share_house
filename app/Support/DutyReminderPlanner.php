<?php

namespace App\Support;

use App\Enums\GarbageType;
use App\Models\DutyAssignment;
use App\Models\NotificationSkip;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Works out the reminder for the next collection day from stored facts only.
 */
class DutyReminderPlanner
{
    public function __construct(private readonly JapanClock $clock) {}

    /**
     * Plan the reminder for tomorrow in Japanese time, because reminders are sent the evening before.
     */
    public function planForTomorrow(): DutyReminderPlan
    {
        return $this->planFor($this->clock->today()->addDay());
    }

    /**
     * The plan for today's collection day, for the morning reminder.
     */
    public function planForToday(): DutyReminderPlan
    {
        return $this->planFor($this->clock->today());
    }

    /**
     * Plan the reminder for a Japanese calendar date.
     *
     * The duty of a collection day belongs to the assignee of the Monday-based week that contains it.
     */
    public function planFor(CarbonInterface $date): DutyReminderPlan
    {
        $date = CarbonImmutable::parse($date->toDateString());
        $garbageType = GarbageType::collectedOn($date);

        if ($garbageType === null) {
            return new DutyReminderPlan($date, null, null, null);
        }

        $skip = NotificationSkip::query()
            ->where('collection_date', $date->toDateString())
            ->first();

        $assignment = DutyAssignment::query()
            ->with('rotationMembership.user')
            ->where('week_start_date', $date->startOfWeek(CarbonInterface::MONDAY)->toDateString())
            ->first();

        return new DutyReminderPlan($date, $garbageType, $skip, $assignment);
    }
}
