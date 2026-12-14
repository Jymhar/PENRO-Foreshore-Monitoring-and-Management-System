<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\ApplicationRemark;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApplicationRemark>
 */
class ApplicationRemarkFactory extends Factory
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
            'body' => fake()->sentence(),
            'created_by' => null,
        ];
    }
}
