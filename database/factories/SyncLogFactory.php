<?php

namespace Database\Factories;

use App\Models\RegisteredDevice;
use App\Models\SyncLog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SyncLog>
 */
class SyncLogFactory extends Factory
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
            'device_id' => RegisteredDevice::factory(),
            'direction' => fake()->randomElement(['push', 'pull', 'full']),
            'status' => 'completed',
            'records_pushed' => fake()->numberBetween(0, 50),
            'records_pulled' => fake()->numberBetween(0, 50),
            'conflicts' => 0,
            'error_message' => null,
            'started_at' => now()->subSeconds(5),
            'finished_at' => now(),
        ];
    }
}
