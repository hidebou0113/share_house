<?php

namespace Database\Factories;

use App\Models\LineAccountLinkNonce;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LineAccountLinkNonce>
 */
class LineAccountLinkNonceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nonce_hash' => fn (): string => LineAccountLinkNonce::hash(Str::random(43)),
            'expires_at' => now()->addMinutes(LineAccountLinkNonce::LIFETIME_MINUTES),
            'used_at' => null,
        ];
    }

    /**
     * Indicate that the nonce has already been used.
     */
    public function used(): static
    {
        return $this->state(fn (): array => ['used_at' => now()]);
    }

    /**
     * Indicate that the nonce has expired.
     */
    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subSecond()]);
    }
}
