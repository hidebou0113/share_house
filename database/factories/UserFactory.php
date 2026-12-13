<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Resident,
            'move_in_date' => fake()->dateTimeBetween('-3 years', 'now')->format('Y-m-d'),
            'move_out_date' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the user is an administrator account, which has no residency dates.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'move_in_date' => null,
            'move_out_date' => null,
        ]);
    }

    /**
     * Indicate that the user is the master account, which has administrator powers and adds administrators.
     */
    public function master(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Master,
            'move_in_date' => null,
            'move_out_date' => null,
        ]);
    }

    /**
     * Indicate that the user has linked a LINE account.
     */
    public function lineLinked(): static
    {
        return $this->state(fn (array $attributes) => [
            'line_user_id' => 'U'.bin2hex(random_bytes(16)),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
