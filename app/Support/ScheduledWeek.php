<?php

namespace App\Support;

use App\Enums\GarbageType;
use App\Models\RotationMembership;
use Carbon\CarbonImmutable;

/**
 * One week of the duty schedule: who is on duty, whether that is confirmed, and the collection days.
 */
final readonly class ScheduledWeek
{
    /**
     * @param  list<array{date: CarbonImmutable, garbageType: GarbageType, skipReason: string|null, skipped: bool, reported: bool}>  $collections
     */
    public function __construct(
        public CarbonImmutable $weekStart,
        public ?RotationMembership $membership,
        public bool $confirmed,
        public array $collections,
    ) {}
}
