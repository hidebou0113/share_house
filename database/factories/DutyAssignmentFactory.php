<?php

namespace Database\Factories;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DutyAssignment>
 */
class DutyAssignmentFactory extends Factory
{
    /**
     * The number of weeks already handed out, so models made in one batch get distinct weeks.
     */
    private static int $weeksHandedOut = 0;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'week_start_date' => fn (): string => self::nextWeek(),
            'rotation_membership_id' => RotationMembership::factory(),
        ];
    }

    /**
     * Get the next Monday from 2026-01-05 that has not been handed out yet.
     */
    private static function nextWeek(): string
    {
        $week = CarbonImmutable::parse('2026-01-05')->addWeeks(self::$weeksHandedOut);
        self::$weeksHandedOut++;

        return $week->toDateString();
    }
}
