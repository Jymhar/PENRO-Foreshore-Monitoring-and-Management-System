<?php

namespace Database\Seeders;

use App\Models\ApplicationStatus;
use Illuminate\Database\Seeder;

class ApplicationStatusSeeder extends Seeder
{
    /**
     * Seed the eight operational application statuses.
     */
    public function run(): void
    {
        $statuses = [
            ['name' => 'Pending', 'description' => 'Application recorded and awaiting initial PENRO action.', 'sort_order' => 1],
            ['name' => 'Received by PENRO', 'description' => 'Application received by PENRO.', 'sort_order' => 2],
            ['name' => 'Released from PENRO', 'description' => 'Application released by PENRO to the Regional Office.', 'sort_order' => 3],
            ['name' => 'Received by RO', 'description' => 'Application received by the Regional Office.', 'sort_order' => 4],
            ['name' => 'Approved Appraisal', 'description' => 'The appraisal for the application has been approved.', 'sort_order' => 5],
            ['name' => 'On Hold', 'description' => 'Processing is suspended pending a required action.', 'sort_order' => 6],
            ['name' => 'Returned / For Compliance', 'description' => 'Returned for additional requirements or compliance.', 'sort_order' => 7],
            ['name' => 'Completed', 'description' => 'Processing has been completed.', 'sort_order' => 8],
        ];

        foreach ($statuses as $status) {
            ApplicationStatus::updateOrCreate(
                ['name' => $status['name']],
                [
                    'description' => $status['description'],
                    'sort_order' => $status['sort_order'],
                    'is_active' => true,
                ],
            );
        }
    }
}
