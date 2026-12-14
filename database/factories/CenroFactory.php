<?php

namespace Database\Factories;

use App\Models\Cenro;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cenro>
 */
class CenroFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'code' => fake()->unique()->bothify('CEN-###'),
        ];
    }
}
