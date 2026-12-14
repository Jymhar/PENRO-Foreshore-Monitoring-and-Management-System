<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApplicationStatusLog>
 */
class ApplicationStatusLogFactory extends Factory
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
            'application_id' => Application::factory(),
            'from_status_id' => null,
            'to_status_id' => ApplicationStatus::factory(),
            'remarks' => null,
            'changed_by' => null,
            'changed_at' => now(),
        ];
    }
}
