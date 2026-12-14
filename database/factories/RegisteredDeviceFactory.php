<?php

namespace Database\Factories;

use App\Models\RegisteredDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RegisteredDevice>
 */
class RegisteredDeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_id' => (string) Str::ulid(),
            'user_id' => User::factory(),
            'device_name' => fake()->word().' Device',
            'platform' => fake()->randomElement(['Windows', 'Android', 'iOS', 'macOS', 'Linux']),
            'last_seen_at' => now(),
            'last_sync_at' => now(),
            'revoked_at' => null,
        ];
    }

    /**
     * Indicate that the device has been revoked.
     */
    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'revoked_at' => now(),
        ]);
    }
}
