<?php

namespace Database\Factories;

use App\Models\RotationMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RotationMembership>
 */
class RotationMembershipFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state([
                'move_in_date' => '2026-01-01',
            ]),
            'position' => fn () => (int) RotationMembership::query()->max('position') + 1,
            'starts_on' => '2026-01-05',
            'ends_on' => null,
        ];
    }

    /**
     * Indicate that the membership ended before the week starting on the given Monday.
     */
    public function endedOn(string $monday): static
    {
        return $this->state(fn (array $attributes) => [
            'ends_on' => $monday,
        ]);
    }
}
