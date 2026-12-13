<?php

namespace Database\Factories;

use App\Models\DutyAssignment;
use App\Models\DutyReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DutyReport>
 */
class DutyReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'collection_date' => '2026-01-06',
            'duty_assignment_id' => DutyAssignment::factory(),
            // The assignee of the week, who presses the button.
            'user_id' => fn (array $attributes): int => User::query()
                ->whereHas('rotationMemberships.dutyAssignments', fn ($query) => $query->whereKey($attributes['duty_assignment_id']))
                ->valueOrFail('id'),
            'reported_at' => now(),
        ];
    }
}
