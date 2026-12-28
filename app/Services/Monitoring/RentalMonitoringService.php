<?php

namespace App\Services\Monitoring;

use App\Models\Application;
use App\Models\Cenro;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds rental-monitoring summaries from the authoritative application table.
 */
final class RentalMonitoringService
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
        $missingRentalOnly = (bool) ($filters['missing_rental'] ?? false);

        $query = $this->filteredQuery($status, $municipality, $cenro, $year, $missingRentalOnly);

        $grouped = (clone $query)
            ->whereNotNull('municipality_id')
            ->selectRaw('municipality_id, COUNT(*) as application_count')
            ->selectRaw('SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental_count')
            ->selectRaw('COALESCE(SUM(annual_rental), 0) as rental_total')
            ->groupBy('municipality_id')
            ->get()
            ->keyBy('municipality_id');

        $cenroGrouped = (clone $query)
            ->whereNotNull('cenro_id')
            ->selectRaw('cenro_id, COUNT(*) as application_count')
            ->selectRaw('SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental_count')
            ->selectRaw('COALESCE(SUM(annual_rental), 0) as rental_total')
            ->groupBy('cenro_id')
            ->get()
            ->keyBy('cenro_id');

        $cenroRows = Cenro::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code'])
            ->map(function (Cenro $record) use ($cenroGrouped): array {
                $stats = $cenroGrouped->get($record->id);
                $applicationCount = (int) ($stats?->application_count ?? 0);
                $missingRentalCount = (int) ($stats?->missing_rental_count ?? 0);

                return [
                    'id' => $record->id,
                    'name' => $record->name,
                    'code' => $record->code,
                    'application_count' => $applicationCount,
                    'rental_total' => $this->rentalTotal($applicationCount, $missingRentalCount, $stats?->rental_total),
                    'missing_rental_count' => $missingRentalCount,
                ];
            })
            ->all();

        $unassigned = (clone $query)
            ->whereNull('municipality_id')
            ->selectRaw('COUNT(*) as application_count')
            ->selectRaw('SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental_count')
            ->selectRaw('COALESCE(SUM(annual_rental), 0) as rental_total')
            ->first();

        $unassignedCenro = (clone $query)
            ->whereNull('cenro_id')
            ->selectRaw('COUNT(*) as application_count')
            ->selectRaw('SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental_count')
            ->selectRaw('COALESCE(SUM(annual_rental), 0) as rental_total')
            ->first();

        $rows = Municipality::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(function (Municipality $record) use ($grouped): array {
                $stats = $grouped->get($record->id);
                $applicationCount = (int) ($stats?->application_count ?? 0);
                $missingRentalCount = (int) ($stats?->missing_rental_count ?? 0);

                return [
                    'id' => $record->id,
                    'name' => $record->name,
                    'application_count' => $applicationCount,
                    'rental_total' => $this->rentalTotal($applicationCount, $missingRentalCount, $stats?->rental_total),
                    'missing_rental_count' => $missingRentalCount,
                ];
            })
            ->all();

        if ($unassigned !== null && (int) $unassigned->application_count > 0) {
            $unassignedCount = (int) $unassigned->application_count;
            $unassignedMissingRental = (int) $unassigned->missing_rental_count;

            $rows[] = [
                'id' => null,
                'name' => 'Location not recorded',
                'application_count' => $unassignedCount,
                'rental_total' => $this->rentalTotal($unassignedCount, $unassignedMissingRental, $unassigned->rental_total),
                'missing_rental_count' => $unassignedMissingRental,
            ];
        }

        if ($unassignedCenro !== null && (int) $unassignedCenro->application_count > 0) {
            $unassignedCenroCount = (int) $unassignedCenro->application_count;
            $unassignedCenroMissingRental = (int) $unassignedCenro->missing_rental_count;

            $cenroRows[] = [
                'id' => null,
                'name' => 'CENRO not recorded',
                'code' => null,
                'application_count' => $unassignedCenroCount,
                'rental_total' => $this->rentalTotal($unassignedCenroCount, $unassignedCenroMissingRental, $unassignedCenro->rental_total),
                'missing_rental_count' => $unassignedCenroMissingRental,
            ];
        }

        $applicationCount = (int) array_sum(array_column($rows, 'application_count'));
        $missingRentalCount = (int) array_sum(array_column($rows, 'missing_rental_count'));
        $withRentalCount = $applicationCount - $missingRentalCount;
        $representedCount = count(array_filter(
            $rows,
            fn (array $row): bool => $row['id'] !== null && $row['application_count'] > 0,
        ));
        $rentalTotals = array_filter(array_column($rows, 'rental_total'), fn ($value): bool => $value !== null);

        return [
            'rows' => $rows,
            'cenro_rows' => $cenroRows,
            'application_count' => $applicationCount,
            'with_rental_count' => $withRentalCount,
            'missing_rental_count' => $missingRentalCount,
            'represented_count' => $representedCount,
            'rental_total' => $rentalTotals === [] ? null : (float) array_sum($rentalTotals),
        ];
    }

    private function filteredQuery(
        string $status,
        string $municipality,
        string $cenro,
        string $year,
        bool $missingRentalOnly,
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

        if ($missingRentalOnly) {
            $query->whereNull('annual_rental');
        }

        return $query;
    }

    private function rentalTotal(int $applicationCount, int $missingRentalCount, mixed $total): ?float
    {
        if ($applicationCount === 0 || $missingRentalCount === $applicationCount) {
            return null;
        }

        return (float) $total;
    }
}
