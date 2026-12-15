<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\ApplicationStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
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
            'application_number' => 'FLA No. '.fake()->unique()->numerify('########-##'),
            'application_type' => 'FLA',
            'actual_use' => fake()->randomElement([
                'Commercial Beach Resort',
                'Bathing & Swimming',
                'Commercial Area & Resort',
                'Docking & Commercial Use',
            ]),
            'actual_occupant' => fake()->name(),
            'total_land_area' => fake()->randomFloat(2, 10, 5000),
            'market_zonal_value' => null,
            'improvement_value' => null,
            'barangay_id' => null,
            'municipality_id' => null,
            'cenro_id' => null,
            'date_of_application' => fake()->dateTimeBetween('-2 years', 'now')->format('Y-m-d'),
            'date_received_by_penro' => null,
            'date_released_by_penro' => null,
            'date_received_by_ro' => null,
            'date_approved_appraisal' => null,
            'approved_provisional_permit' => null,
            'provisional_permit_number' => null,
            'annual_rental' => fake()->randomFloat(2, 1000, 200000),
            'application_status_id' => ApplicationStatus::factory(),
            'remarks' => null,
            'source_year' => null,
            'source_sheet' => null,
            'source_row' => null,
            'version' => 1,
        ];
    }

    /**
     * Indicate that no rental or appraisal has been recorded.
     */
    public function withoutRental(): static
    {
        return $this->state(fn (array $attributes): array => [
            'annual_rental' => null,
            'date_approved_appraisal' => null,
        ]);
    }
}
