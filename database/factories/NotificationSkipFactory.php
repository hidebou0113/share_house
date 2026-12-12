<?php

namespace Database\Factories;

use App\Models\NotificationSkip;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationSkip>
 */
class NotificationSkipFactory extends Factory
{
    /**
     * The number of weeks already handed out, so models made in one batch get distinct dates.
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
            'collection_date' => fn (): string => self::nextTuesday(),
            'reason' => null,
        ];
    }

    /**
     * Get the next Tuesday from 2026-01-06 that has not been handed out yet.
     */
    private static function nextTuesday(): string
    {
        $date = CarbonImmutable::parse('2026-01-06')->addWeeks(self::$weeksHandedOut);
        self::$weeksHandedOut++;

        return $date->toDateString();
    }
}
