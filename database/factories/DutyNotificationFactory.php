<?php

namespace Database\Factories;

use App\Enums\DutyNotificationStatus;
use App\Enums\GarbageType;
use App\Models\DutyAssignment;
use App\Models\DutyNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DutyNotification>
 */
class DutyNotificationFactory extends Factory
{
    /**
     * The number of weeks already handed out, so models made in one batch get distinct collection days.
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
            'garbage_type' => GarbageType::Burnable,
            'duty_assignment_id' => DutyAssignment::factory(),
            // The assignee of the week, as duty:notify would choose.
            'user_id' => fn (array $attributes): int => User::query()
                ->whereHas('rotationMemberships.dutyAssignments', fn ($query) => $query->whereKey($attributes['duty_assignment_id']))
                ->valueOrFail('id'),
            'status' => DutyNotificationStatus::Pending,
            'attempts' => 0,
            'last_error' => null,
            'sent_at' => null,
        ];
    }

    /**
     * Indicate that LINE accepted the reminder.
     */
    public function sent(): static
    {
        return $this->state(fn (): array => [
            'status' => DutyNotificationStatus::Sent,
            'attempts' => 1,
            'sent_at' => now(),
        ]);
    }

    /**
     * Indicate that the reminder will not be sent.
     */
    public function failed(string $error = 'LINE returned HTTP 400.'): static
    {
        return $this->state(fn (): array => [
            'status' => DutyNotificationStatus::Failed,
            'attempts' => 1,
            'last_error' => $error,
        ]);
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
