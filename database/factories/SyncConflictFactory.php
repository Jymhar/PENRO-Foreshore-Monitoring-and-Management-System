<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\RegisteredDevice;
use App\Models\SyncConflict;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SyncConflict>
 */
class SyncConflictFactory extends Factory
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
            'application_id' => Application::factory(),
            'base_version' => 1,
            'server_version' => 2,
            'local_payload' => ['remarks' => 'Local edit'],
            'server_payload' => ['remarks' => 'Server edit'],
            'status' => 'open',
            'resolution' => null,
            'resolved_by' => null,
            'resolved_at' => null,
        ];
    }

    /**
     * Indicate that the conflict has been resolved.
     */
    public function resolved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'resolved',
            'resolution' => 'server',
            'resolved_at' => now(),
        ]);
    }
}
