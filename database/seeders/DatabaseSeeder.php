<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Only reference data is seeded. No administrative account or
     * application record is created automatically.
     */
    public function run(): void
    {
        $this->call([
            ApplicationStatusSeeder::class,
            MunicipalitySeeder::class,
        ]);
    }
}
