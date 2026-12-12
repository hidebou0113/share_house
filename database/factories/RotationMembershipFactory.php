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
     * The last position handed out, so models made in one batch get distinct positions.
     */
    private static int $lastPosition = 0;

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
            'position' => fn (): int => self::nextPosition(),
            'starts_on' => '2026-01-05',
            'ends_on' => null,
        ];
    }

    /**
     * Get a position after both the stored positions and the ones already handed out.
     */
    private static function nextPosition(): int
    {
        self::$lastPosition = max(self::$lastPosition, (int) RotationMembership::query()->max('position')) + 1;

        return self::$lastPosition;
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
