<?php

namespace App\Services\Monitoring;

use App\Models\Application;
use App\Models\Cenro;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds location-monitoring summaries from the authoritative application table.
 */
final class LocationMonitoringService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function snapshot(array $filters): array
    {
        $status = (string) ($filters['status'] ?? '');
        $municipality = (string) ($filters['municipality'] ?? '');
        $cenro = (string) ($filters['cenro'] ?? '');
        $year = (string) ($filters['year'] ?? '');
        $missingAreaOnly = (bool) ($filters['missing_area'] ?? false);
        $missingLocationOnly = (bool) ($filters['missing_location'] ?? false);

        $query = $this->filteredQuery($status, $municipality, $cenro, $year, $missingAreaOnly, $missingLocationOnly);

        $grouped = (clone $query)
            ->whereNotNull('municipality_id')
            ->selectRaw('municipality_id, COUNT(*) as application_count')
            ->selectRaw('SUM(CASE WHEN total_land_area IS NULL THEN 1 ELSE 0 END) as missing_area_count')
            ->selectRaw('COALESCE(SUM(total_land_area), 0) as area_total')
            ->groupBy('municipality_id')
            ->get()
            ->keyBy('municipality_id');

        $cenroGrouped = (clone $query)
            ->whereNotNull('cenro_id')
            ->selectRaw('cenro_id, COUNT(*) as application_count')
            ->groupBy('cenro_id')
            ->get()
            ->keyBy('cenro_id');

        $cenroRows = Cenro::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(function (Cenro $record) use ($cenroGrouped): array {
                return [
                    'id' => $record->id,
                    'name' => $record->name,
                    'code' => $record->code,
                    'application_count' => (int) ($cenroGrouped->get($record->id)?->application_count ?? 0),
                ];
            })
            ->all();

        $unassigned = (clone $query)
            ->whereNull('municipality_id')
            ->selectRaw('COUNT(*) as application_count')
            ->selectRaw('SUM(CASE WHEN total_land_area IS NULL THEN 1 ELSE 0 END) as missing_area_count')
            ->selectRaw('COALESCE(SUM(total_land_area), 0) as area_total')
            ->first();

        $rows = Municipality::query()
            ->orderBy('name')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(function (Municipality $record) use ($grouped): array {
                $stats = $grouped->get($record->id);
                $applicationCount = (int) ($stats?->application_count ?? 0);
                $missingAreaCount = (int) ($stats?->missing_area_count ?? 0);

                return [
                    'id' => $record->id,
                    'name' => $record->name,
                    'latitude' => $record->latitude !== null ? (float) $record->latitude : null,
                    'longitude' => $record->longitude !== null ? (float) $record->longitude : null,
                    'application_count' => $applicationCount,
                    'area_total' => $this->areaTotal($applicationCount, $missingAreaCount, $stats?->area_total),
                    'missing_area_count' => $missingAreaCount,
                ];
            })
            ->all();

        if ($unassigned !== null && ((int) $unassigned->application_count > 0 || $missingLocationOnly)) {
            $unassignedCount = (int) $unassigned->application_count;
            $unassignedMissingArea = (int) $unassigned->missing_area_count;

            $rows[] = [
                'id' => null,
                'name' => 'Location not recorded',
                'latitude' => null,
                'longitude' => null,
                'application_count' => $unassignedCount,
                'area_total' => $this->areaTotal($unassignedCount, $unassignedMissingArea, $unassigned->area_total),
                'missing_area_count' => $unassignedMissingArea,
            ];
        }

        $applicationCount = (int) array_sum(array_column($rows, 'application_count'));
        $withLocationCount = (int) array_sum(array_map(
            fn (array $row): int => $row['id'] === null ? 0 : $row['application_count'],
            $rows,
        ));
        $missingLocationCount = $applicationCount - $withLocationCount;
        $representedCount = count(array_filter(
            $rows,
            fn (array $row): bool => $row['id'] !== null && $row['application_count'] > 0,
        ));
        $areaTotals = array_filter(array_column($rows, 'area_total'), fn ($value): bool => $value !== null);

        return [
            'rows' => $rows,
            'cenro_rows' => $cenroRows,
            'application_count' => $applicationCount,
            'with_location_count' => $withLocationCount,
            'missing_location_count' => $missingLocationCount,
            'represented_count' => $representedCount,
            'area_total' => $areaTotals === [] ? null : (float) array_sum($areaTotals),
        ];
    }

    private function filteredQuery(
        string $status,
        string $municipality,
        string $cenro,
        string $year,
        bool $missingAreaOnly,
        bool $missingLocationOnly,
    ): Builder {
        $query = Application::query();

        if (ctype_digit($status)) {
            $query->where('application_status_id', (int) $status);
        }

        if (ctype_digit($municipality)) {
            $query->where('municipality_id', (int) $municipality);
        }

        if (ctype_digit($cenro)) {
            $query->where('cenro_id', (int) $cenro);
        }

        if (ctype_digit($year)) {
            $query->where('source_year', (int) $year);
        }

        if ($missingAreaOnly) {
            $query->whereNull('total_land_area');
        }

        if ($missingLocationOnly) {
            $query->whereNull('municipality_id');
        }

        return $query;
    }

    private function areaTotal(int $applicationCount, int $missingAreaCount, mixed $total): ?float
    {
        if ($applicationCount === 0 || $missingAreaCount === $applicationCount) {
            return null;
        }

        return (float) $total;
    }
}
