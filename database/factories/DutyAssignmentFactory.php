<?php

namespace Database\Factories;

use App\Models\DutyAssignment;
use App\Models\RotationMembership;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DutyAssignment>
 */
class DutyAssignmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'week_start_date' => '2026-01-05',
            'rotation_membership_id' => RotationMembership::factory(),
        ];
    }
}
