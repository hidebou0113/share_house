<?php

namespace App\Support;

use App\Enums\GarbageType;
use App\Models\DutyAssignment;
use App\Models\NotificationSkip;
use Carbon\CarbonImmutable;

/**
 * What the reminder for one collection day would say, read without changing anything.
 */
final readonly class DutyReminderPlan
{
    public function __construct(
        public CarbonImmutable $collectionDate,
        public ?GarbageType $garbageType,
        public ?NotificationSkip $skip,
        public ?DutyAssignment $assignment,
    ) {}

    /**
     * Determine whether a reminder would be sent for the day.
     */
    public function shouldSend(): bool
    {
        return $this->garbageType !== null && $this->skip === null && $this->assignment !== null;
    }
}
