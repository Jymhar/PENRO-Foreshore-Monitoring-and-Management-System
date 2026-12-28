<?php

namespace App\Services\Sync;

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;

/**
 * Produces stable JSON representations for sync payloads and lookup caches.
 */
final class SyncSerializer
{
    /**
     * @return array<string, mixed>
     */
    public function application(Application $application): array
    {
        return [
            'id' => $application->id,
            'public_id' => $application->public_id,
            'version' => (int) $application->version,
            'deleted_at' => $application->deleted_at?->toIso8601String(),
            'updated_at' => $application->updated_at?->toIso8601String(),
            'application_number' => $application->application_number,
            'application_type' => $application->application_type,
            'actual_use' => $application->actual_use,
            'actual_occupant' => $application->actual_occupant,
            'total_land_area' => $application->total_land_area !== null ? (string) $application->total_land_area : null,
            'market_zonal_value' => $application->market_zonal_value !== null ? (string) $application->market_zonal_value : null,
            'improvement_value' => $application->improvement_value !== null ? (string) $application->improvement_value : null,
            'barangay_id' => $application->barangay_id,
            'municipality_id' => $application->municipality_id,
            'cenro_id' => $application->cenro_id,
            'date_of_application' => $application->date_of_application?->toDateString(),
            'date_received_by_penro' => $application->date_received_by_penro?->toDateString(),
            'date_released_by_penro' => $application->date_released_by_penro?->toDateString(),
            'date_received_by_ro' => $application->date_received_by_ro?->toDateString(),
            'date_approved_appraisal' => $application->date_approved_appraisal?->toDateString(),
            'approved_provisional_permit' => $application->approved_provisional_permit,
            'provisional_permit_number' => $application->provisional_permit_number,
            'annual_rental' => $application->annual_rental !== null ? (string) $application->annual_rental : null,
            'application_status_id' => $application->application_status_id,
            'remarks' => $application->remarks,
            'source_year' => $application->source_year !== null ? (int) $application->source_year : null,
            'source_sheet' => $application->source_sheet,
            'source_row' => $application->source_row !== null ? (int) $application->source_row : null,
            'created_at' => $application->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function lookups(): array
    {
        $lookups = [
            'statuses' => ApplicationStatus::query()
                ->orderBy('sort_order')
                ->get(['id', 'name', 'sort_order'])
                ->map(fn (ApplicationStatus $status): array => [
                    'id' => $status->id,
                    'name' => $status->name,
                    'sort_order' => (int) $status->sort_order,
                ])->all(),
            'municipalities' => Municipality::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'latitude', 'longitude'])
                ->map(fn (Municipality $municipality): array => [
                    'id' => $municipality->id,
                    'name' => $municipality->name,
                    'code' => $municipality->code,
                    'latitude' => $municipality->latitude,
                    'longitude' => $municipality->longitude,
                ])->all(),
            'barangays' => Barangay::query()
                ->orderBy('municipality_id')
                ->orderBy('name')
                ->get(['id', 'municipality_id', 'name'])
                ->map(fn (Barangay $barangay): array => [
                    'id' => $barangay->id,
                    'municipality_id' => $barangay->municipality_id,
                    'name' => $barangay->name,
                ])->all(),
            'cenros' => Cenro::query()
                ->orderBy('name')
                ->get(['id', 'name', 'code'])
                ->map(fn (Cenro $cenro): array => [
                    'id' => $cenro->id,
                    'name' => $cenro->name,
                    'code' => $cenro->code,
                ])->all(),
        ];

        return [
            ...$lookups,
            'hash' => hash('sha256', (string) json_encode($lookups)),
        ];
    }
}
