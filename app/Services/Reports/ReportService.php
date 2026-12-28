<?php

namespace App\Services\Reports;

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class ReportService
{
    /**
     * @var list<string>
     */
    public const TABS = [
        'master-list',
        'appraisal',
        'pending',
        'status',
        'municipality',
        'cenro',
        'rental',
        'processing',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   key: string,
     *   label: string,
     *   description: string,
     *   headings: list<string>,
     *   rows: list<array<string, mixed>>,
     *   summary: list<array{label:string,value:string,icon:string,unit:?string,hint:?string}>,
     *   empty: string
     * }
     */
    public function build(string $tab, array $filters, bool $forScreen = false): array
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : 'master-list';
        $filters = $this->normalizeFilters($filters);

        return match ($tab) {
            'appraisal' => $this->appraisal($filters, $forScreen),
            'pending' => $this->pending($filters),
            'status' => $this->status($filters),
            'municipality' => $this->municipality($filters),
            'cenro' => $this->cenro($filters),
            'rental' => $this->rental($filters),
            'processing' => $this->processing($filters),
            default => $this->masterList($filters, $forScreen),
        };
    }

    /**
     * @return array{status:string,municipality:string,cenro:string,year:string,date_from:string,date_to:string,missing_only:bool}
     */
    public function normalizeFilters(array $filters): array
    {
        return [
            'status' => $this->digit((string) ($filters['status'] ?? '')),
            'municipality' => $this->digit((string) ($filters['municipality'] ?? '')),
            'cenro' => $this->digit((string) ($filters['cenro'] ?? '')),
            'year' => $this->digit((string) ($filters['year'] ?? '')),
            'date_from' => $this->dateString($filters['date_from'] ?? null),
            'date_to' => $this->dateString($filters['date_to'] ?? null),
            'missing_only' => (bool) ($filters['missing_only'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function filteredQuery(array $filters): Builder
    {
        $filters = $this->normalizeFilters($filters);

        $query = Application::query()
            ->with(['applicationStatus:id,name', 'municipality:id,name', 'barangay:id,name', 'cenro:id,name,code']);

        if ($filters['status'] !== '') {
            $query->where('application_status_id', (int) $filters['status']);
        }

        if ($filters['municipality'] !== '') {
            $query->where('municipality_id', (int) $filters['municipality']);
        }

        if ($filters['cenro'] !== '') {
            $query->where('cenro_id', (int) $filters['cenro']);
        }

        if ($filters['year'] !== '') {
            $query->where('source_year', (int) $filters['year']);
        }

        if ($filters['date_from'] !== '') {
            $query->whereDate('date_of_application', '>=', $filters['date_from']);
        }

        if ($filters['date_to'] !== '') {
            $query->whereDate('date_of_application', '<=', $filters['date_to']);
        }

        if ($filters['missing_only']) {
            $query->where(function (Builder $inner): void {
                $inner->whereNull('application_number')
                    ->orWhere('application_number', '')
                    ->orWhereNull('actual_occupant')
                    ->orWhere('actual_occupant', '')
                    ->orWhereNull('municipality_id')
                    ->orWhereNull('barangay_id')
                    ->orWhereNull('application_status_id')
                    ->orWhereNull('date_of_application')
                    ->orWhereNull('total_land_area')
                    ->orWhereNull('annual_rental');
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function masterList(array $filters, bool $forScreen = false): array
    {
        $applications = $this->filteredQuery($filters)
            ->orderByRaw('date_of_application is null')
            ->orderByDesc('date_of_application')
            ->orderBy('application_number')
            ->get();

        $rows = $applications->map(function (Application $application) use ($forScreen): array {
            $row = [
                'Application No.' => $this->text($application->application_number),
            ];

            if ($forScreen) {
                $row['Occupant'] = $this->text($application->actual_occupant);
                $row['Type'] = $this->text($application->application_type);
            } else {
                $row['Type'] = $this->text($application->application_type);
                $row['Occupant'] = $this->text($application->actual_occupant);
            }

            return array_merge($row, [
                'Municipality' => $this->text($application->municipality?->name),
                'Barangay' => $this->text($application->barangay?->name),
                'CENRO' => $this->text($application->cenro?->code ?? $application->cenro?->name),
                'Land Area (sq.m.)' => $this->area($application->total_land_area),
                'Annual Rental' => $this->peso($application->annual_rental),
                'Status' => $this->text($application->applicationStatus?->name),
                'Date Applied' => $this->date($application->date_of_application),
                'Source Year' => $this->sourceYear($application->source_year),
            ]);
        })->all();

        $headings = $forScreen
            ? ['Application No.', 'Occupant', 'Type', 'Municipality', 'Barangay', 'CENRO', 'Land Area (sq.m.)', 'Annual Rental', 'Status', 'Date Applied', 'Source Year']
            : ['Application No.', 'Type', 'Occupant', 'Municipality', 'Barangay', 'CENRO', 'Land Area (sq.m.)', 'Annual Rental', 'Status', 'Date Applied', 'Source Year'];

        return $this->report('master-list', 'Master list', 'Complete active foreshore application records for the selected filters.', $headings, $rows, $this->recordSummary($applications), 'No application records match the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function appraisal(array $filters, bool $forScreen = false): array
    {
        $applications = $this->appraisalApplications($filters);
        $rows = $applications->map(fn (Application $application): array => $this->appraisalRow($application, true, $forScreen))->all();

        $withAppraisal = $applications->filter(fn (Application $application): bool => $application->date_approved_appraisal !== null)->count();

        return $this->report('appraisal', 'Appraisal report', 'Appraisal-focused records formatted for the Annex A Summary of Appraisal export.', $this->appraisalHeadings(true, $forScreen), $rows, [
            $this->summaryCard('Total records', (string) $applications->count(), 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('With appraisal date', (string) $withAppraisal, 'calendar', null, $applications->count() > 0 ? $this->percent($withAppraisal, $applications->count()).' of records' : 'No records'),
            $this->summaryCard('Missing appraisal date', (string) ($applications->count() - $withAppraisal), 'clock', null, 'No fake dates'),
            $this->summaryCard('Total annual rental', $this->pesoTotal($applications->sum('annual_rental'), $applications->whereNotNull('annual_rental')->count()), 'banknote', null, 'Recorded rentals only'),
        ], 'No appraisal records match the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Application>
     */
    private function appraisalApplications(array $filters): Collection
    {
        return $this->filteredQuery($filters)
            ->orderByRaw('source_year is null')
            ->orderBy('source_year')
            ->orderBy('application_number')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{key:string,label:string,description:string,headings:list<string>,rows:list<array<string,mixed>>,summary:list<array{label:string,value:string,icon:string,unit:?string,hint:?string}>,empty:string,sheets:list<array{title:string,year_label:string,source_year:?int,headings:list<string>,rows:list<array<string,mixed>>}>}
     */
    public function buildAppraisal(array $filters, bool $splitByYear, bool $forScreen = false): array
    {
        $filters = $this->normalizeFilters($filters);
        $applications = $this->appraisalApplications($filters);
        $base = $this->appraisal($filters, $forScreen);

        $groups = $splitByYear
            ? $applications->groupBy(fn (Application $application): string => $application->source_year !== null ? (string) $application->source_year : 'none')
            : collect(['all' => $applications]);

        $sheets = [];
        $multiYear = $applications->pluck('source_year')->filter(fn ($value) => $value !== null && $value !== '')->unique()->count() > 1;
        $includeSourceYear = ! $splitByYear && ($multiYear || ($filters['year'] === '' && $applications->contains(fn (Application $application): bool => $application->source_year !== null)));

        foreach ($groups as $key => $group) {
            $sourceYear = is_numeric($key) ? (int) $key : null;
            $yearLabel = $sourceYear !== null ? 'CY '.$sourceYear : (($splitByYear && $key === 'none') ? 'No Source Year' : (($filters['year'] !== '') ? 'CY '.$filters['year'] : 'All Years'));
            $sheetTitle = $sourceYear !== null ? 'CY '.$sourceYear : ($splitByYear ? 'No Source Year' : 'Appraisal');

            $sheets[] = [
                'title' => $sheetTitle,
                'year_label' => $yearLabel,
                'source_year' => $sourceYear,
                'headings' => $this->appraisalHeadings($includeSourceYear),
                'rows' => $group->values()->map(fn (Application $application): array => $this->appraisalRow($application, $includeSourceYear))->all(),
            ];
        }

        if ($sheets === []) {
            $sheets[] = [
                'title' => $filters['year'] !== '' ? 'CY '.$filters['year'] : 'Appraisal',
                'year_label' => $filters['year'] !== '' ? 'CY '.$filters['year'] : 'All Years',
                'source_year' => $filters['year'] !== '' ? (int) $filters['year'] : null,
                'headings' => $this->appraisalHeadings($includeSourceYear),
                'rows' => [],
            ];
        }

        $base['sheets'] = $sheets;
        $base['split_by_year'] = $splitByYear;

        return $base;
    }

    /**
     * @return list<string>
     */
    private function appraisalHeadings(bool $includeSourceYear, bool $forScreen = false): array
    {
        $headings = $forScreen
            ? [
                'Application No.',
                'Actual Occupant/Lessee/Permitee',
                'Actual Use',
                'Total Land Area (sq.m.)',
                'Barangay',
                'Municipality',
                'CENRO',
            ]
            : [
                'Application No.',
                'Actual Use',
                'Actual Occupant/Lessee/Permitee',
                'Total Land Area (sq.m.)',
                'Barangay',
                'Municipality',
                'CENRO',
            ];

        if ($includeSourceYear) {
            $headings[] = 'Source Year';
        }

        $tail = [
            'Date of Application',
            'Date Received by PENRO',
            'Date Released from PENRO',
            'Date Received by RO',
            'Date Approved Appraisal',
            'Approved Provisional Permit',
        ];

        if (! $forScreen) {
            $tail[] = 'Provisional Permit No.';
        }

        return array_merge($headings, $tail, [
            'Annual Rental',
            'Remarks',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function appraisalRow(Application $application, bool $includeSourceYear, bool $forScreen = false): array
    {
        $row = [
            'Application No.' => $this->text($application->application_number),
        ];

        if ($forScreen) {
            $row['Actual Occupant/Lessee/Permitee'] = $this->text($application->actual_occupant);
            $row['Actual Use'] = $this->text($application->actual_use);
        } else {
            $row['Actual Use'] = $this->text($application->actual_use);
            $row['Actual Occupant/Lessee/Permitee'] = $this->text($application->actual_occupant);
        }

        $row['Total Land Area (sq.m.)'] = $this->area($application->total_land_area);
        $row['Barangay'] = $this->text($application->barangay?->name);
        $row['Municipality'] = $this->text($application->municipality?->name);
        $row['CENRO'] = $this->text($application->cenro?->name);

        if ($includeSourceYear) {
            $row['Source Year'] = $this->sourceYear($application->source_year);
        }

        $tail = [
            'Date of Application' => $this->date($application->date_of_application, 'm-d-Y'),
            'Date Received by PENRO' => $this->date($application->date_received_by_penro, 'm-d-Y'),
            'Date Released from PENRO' => $this->date($application->date_released_by_penro, 'm-d-Y'),
            'Date Received by RO' => $this->date($application->date_received_by_ro, 'm-d-Y'),
            'Date Approved Appraisal' => $this->date($application->date_approved_appraisal, 'm-d-Y'),
            'Approved Provisional Permit' => $this->date($application->approved_provisional_permit, 'm-d-Y'),
        ];

        if (! $forScreen) {
            $tail['Provisional Permit No.'] = $this->text($application->provisional_permit_number);
        }

        return array_merge($row, $tail, [
            'Annual Rental' => $this->peso($application->annual_rental),
            'Remarks' => $this->text($application->remarks),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function pending(array $filters): array
    {
        $applications = $this->filteredQuery($filters)
            ->whereHas('applicationStatus', fn (Builder $query) => $query->whereIn('name', ['Pending', 'On Hold', 'Returned / For Compliance']))
            ->orderByRaw('date_of_application is null')
            ->orderBy('date_of_application')
            ->orderBy('application_number')
            ->get();

        $rows = $applications->map(fn (Application $application): array => [
            'Application No.' => $this->text($application->application_number),
            'Occupant' => $this->text($application->actual_occupant),
            'Municipality' => $this->text($application->municipality?->name),
            'CENRO' => $this->text($application->cenro?->code ?? $application->cenro?->name),
            'Status' => $this->text($application->applicationStatus?->name),
            'Date Applied' => $this->date($application->date_of_application),
            'Received by PENRO' => $this->date($application->date_received_by_penro),
            'Released by PENRO' => $this->date($application->date_released_by_penro),
            'Received by RO' => $this->date($application->date_received_by_ro),
            'Remarks' => $this->text($application->remarks),
        ])->all();

        return $this->report('pending', 'Pending applications', 'Applications still pending, on hold, or returned for compliance.', array_keys($rows[0] ?? [
            'Application No.' => null, 'Occupant' => null, 'Municipality' => null, 'CENRO' => null, 'Status' => null,
            'Date Applied' => null, 'Received by PENRO' => null, 'Released by PENRO' => null, 'Received by RO' => null, 'Remarks' => null,
        ]), $rows, [
            $this->summaryCard('Pending records', (string) $applications->count(), 'clock', null, 'Pending / On hold / Returned'),
            $this->summaryCard('Oldest application date', $this->date($applications->pluck('date_of_application')->filter()->sort()->first()), 'calendar', null, 'Earliest dated record'),
            $this->summaryCard('With remarks', (string) $applications->filter(fn (Application $a): bool => filled($a->remarks))->count(), 'file-text', null, 'Recorded remarks only'),
            $this->summaryCard('Missing date applied', (string) $applications->filter(fn (Application $a): bool => $a->date_of_application === null)->count(), 'alert-circle', null, 'Needs follow-up'),
        ], 'No pending applications match the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function status(array $filters): array
    {
        $query = $this->filteredQuery($filters);
        $total = (clone $query)->count();
        $totalsByStatus = (clone $query)
            ->selectRaw('application_status_id, COUNT(*) as total, SUM(CASE WHEN total_land_area IS NOT NULL THEN 1 ELSE 0 END) as with_area, SUM(CASE WHEN annual_rental IS NOT NULL THEN 1 ELSE 0 END) as with_rental, COALESCE(SUM(total_land_area), 0) as area_total, COALESCE(SUM(annual_rental), 0) as rental_total')
            ->groupBy('application_status_id')
            ->get()
            ->keyBy('application_status_id');

        $statuses = ApplicationStatus::query()->orderBy('sort_order')->get(['id', 'name']);

        $rows = $statuses->map(function (ApplicationStatus $status) use ($totalsByStatus, $total): array {
            $row = $totalsByStatus->get($status->id);
            $count = (int) ($row?->total ?? 0);

            return [
                'Status' => $status->name,
                'Applications' => (string) $count,
                'Share' => $total > 0 ? $this->percent($count, $total) : '—',
                'Total Land Area (sq.m.)' => $count > 0 && (int) ($row?->with_area ?? 0) > 0 ? $this->area($row?->area_total) : '—',
                'Total Annual Rental' => $count > 0 && (int) ($row?->with_rental ?? 0) > 0 ? $this->peso($row?->rental_total) : '—',
                'Missing Rental' => (string) max($count - (int) ($row?->with_rental ?? 0), 0),
            ];
        })->all();

        return $this->report('status', 'Status report', 'Application totals and shares by processing status.', ['Status', 'Applications', 'Share', 'Total Land Area (sq.m.)', 'Total Annual Rental', 'Missing Rental'], $rows, [
            $this->summaryCard('Total applications', (string) $total, 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('Status groups', (string) count($rows), 'chart-bar', null, 'All configured statuses shown'),
            $this->summaryCard('With annual rental', (string) (clone $query)->whereNotNull('annual_rental')->count(), 'banknote', null, 'Recorded rentals only'),
            $this->summaryCard('Missing annual rental', (string) (clone $query)->whereNull('annual_rental')->count(), 'alert-circle', null, 'Needs follow-up'),
        ], 'No status data matches the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function municipality(array $filters): array
    {
        $query = $this->filteredQuery($filters);
        $grouped = (clone $query)
            ->whereNotNull('municipality_id')
            ->selectRaw('municipality_id, COUNT(*) as total, SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental, SUM(CASE WHEN total_land_area IS NULL THEN 1 ELSE 0 END) as missing_area, COALESCE(SUM(total_land_area), 0) as area_total, COALESCE(SUM(annual_rental), 0) as rental_total')
            ->groupBy('municipality_id')
            ->get()
            ->keyBy('municipality_id');

        $rows = Municipality::query()->orderBy('name')->get(['id', 'name'])->map(function (Municipality $municipality) use ($grouped): array {
            $row = $grouped->get($municipality->id);
            $count = (int) ($row?->total ?? 0);
            $withArea = $count - (int) ($row?->missing_area ?? 0);
            $withRental = $count - (int) ($row?->missing_rental ?? 0);

            return [
                'Municipality' => $municipality->name,
                'Applications' => (string) $count,
                'Total Land Area (sq.m.)' => $withArea > 0 ? $this->area($row?->area_total) : '—',
                'Total Annual Rental' => $withRental > 0 ? $this->peso($row?->rental_total) : '—',
                'Missing Area' => (string) (int) ($row?->missing_area ?? 0),
                'Missing Rental' => (string) (int) ($row?->missing_rental ?? 0),
            ];
        })->all();

        $unassigned = (clone $query)->whereNull('municipality_id');
        $unassignedCount = (clone $unassigned)->count();
        if ($unassignedCount > 0) {
            $missingArea = (clone $unassigned)->whereNull('total_land_area')->count();
            $missingRental = (clone $unassigned)->whereNull('annual_rental')->count();
            $rows[] = [
                'Municipality' => 'Location not recorded',
                'Applications' => (string) $unassignedCount,
                'Total Land Area (sq.m.)' => ($unassignedCount - $missingArea) > 0 ? $this->area((clone $unassigned)->sum('total_land_area')) : '—',
                'Total Annual Rental' => ($unassignedCount - $missingRental) > 0 ? $this->peso((clone $unassigned)->sum('annual_rental')) : '—',
                'Missing Area' => (string) $missingArea,
                'Missing Rental' => (string) $missingRental,
            ];
        }

        $total = (int) array_sum(array_map(fn (array $row): int => (int) $row['Applications'], $rows));

        return $this->report('municipality', 'Municipality report', 'Application, area, and rental totals by municipality.', ['Municipality', 'Applications', 'Total Land Area (sq.m.)', 'Total Annual Rental', 'Missing Area', 'Missing Rental'], $rows, [
            $this->summaryCard('Total applications', (string) $total, 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('Municipalities represented', (string) collect($rows)->filter(fn (array $r): bool => $r['Municipality'] !== 'Location not recorded' && (int) $r['Applications'] > 0)->count(), 'map-pin', null, 'With at least one record'),
            $this->summaryCard('Missing location', (string) $unassignedCount, 'alert-circle', null, 'No municipality recorded'),
            $this->summaryCard('Total annual rental', $this->pesoTotal((clone $query)->sum('annual_rental'), (clone $query)->whereNotNull('annual_rental')->count()), 'banknote', null, 'Recorded rentals only'),
        ], 'No municipality data matches the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function cenro(array $filters): array
    {
        $query = $this->filteredQuery($filters);
        $total = (clone $query)->count();
        $grouped = (clone $query)
            ->whereNotNull('cenro_id')
            ->selectRaw('cenro_id, COUNT(*) as total, SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental, COALESCE(SUM(total_land_area), 0) as area_total, COALESCE(SUM(annual_rental), 0) as rental_total')
            ->groupBy('cenro_id')
            ->get()
            ->keyBy('cenro_id');

        $rows = Cenro::query()->orderBy('name')->get(['id', 'name', 'code'])->map(function (Cenro $cenro) use ($grouped, $total): array {
            $row = $grouped->get($cenro->id);
            $count = (int) ($row?->total ?? 0);
            $withRental = $count - (int) ($row?->missing_rental ?? 0);

            return [
                'CENRO' => $cenro->name,
                'Code' => $cenro->code,
                'Applications' => (string) $count,
                'Share' => $total > 0 ? $this->percent($count, $total) : '—',
                'Total Land Area (sq.m.)' => $count > 0 ? $this->area($row?->area_total) : '—',
                'Total Annual Rental' => $withRental > 0 ? $this->peso($row?->rental_total) : '—',
                'Missing Rental' => (string) (int) ($row?->missing_rental ?? 0),
            ];
        })->all();

        $unassignedCount = (clone $query)->whereNull('cenro_id')->count();
        if ($unassignedCount > 0) {
            $unassigned = (clone $query)->whereNull('cenro_id');
            $missingRental = (clone $unassigned)->whereNull('annual_rental')->count();
            $rows[] = [
                'CENRO' => 'CENRO not recorded',
                'Code' => '—',
                'Applications' => (string) $unassignedCount,
                'Share' => $total > 0 ? $this->percent($unassignedCount, $total) : '—',
                'Total Land Area (sq.m.)' => $this->area((clone $unassigned)->sum('total_land_area')),
                'Total Annual Rental' => ($unassignedCount - $missingRental) > 0 ? $this->peso((clone $unassigned)->sum('annual_rental')) : '—',
                'Missing Rental' => (string) $missingRental,
            ];
        }

        return $this->report('cenro', 'CENRO report', 'Application distribution and totals by CENRO assignment.', ['CENRO', 'Code', 'Applications', 'Share', 'Total Land Area (sq.m.)', 'Total Annual Rental', 'Missing Rental'], $rows, [
            $this->summaryCard('Total applications', (string) $total, 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('CENRO groups', (string) count($rows), 'building-2', null, 'Including unassigned when present'),
            $this->summaryCard('Missing CENRO', (string) $unassignedCount, 'alert-circle', null, 'No CENRO recorded'),
            $this->summaryCard('Total annual rental', $this->pesoTotal((clone $query)->sum('annual_rental'), (clone $query)->whereNotNull('annual_rental')->count()), 'banknote', null, 'Recorded rentals only'),
        ], 'No CENRO data matches the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function rental(array $filters): array
    {
        $query = $this->filteredQuery($filters);
        $grouped = (clone $query)
            ->whereNotNull('municipality_id')
            ->selectRaw('municipality_id, COUNT(*) as total, SUM(CASE WHEN annual_rental IS NULL THEN 1 ELSE 0 END) as missing_rental, COALESCE(SUM(annual_rental), 0) as rental_total')
            ->groupBy('municipality_id')
            ->get()
            ->keyBy('municipality_id');

        $rows = Municipality::query()->orderBy('name')->get(['id', 'name'])->map(function (Municipality $municipality) use ($grouped): array {
            $row = $grouped->get($municipality->id);
            $count = (int) ($row?->total ?? 0);
            $withRental = $count - (int) ($row?->missing_rental ?? 0);

            return [
                'Municipality' => $municipality->name,
                'Applications' => (string) $count,
                'With Rental' => (string) $withRental,
                'Missing Rental' => (string) (int) ($row?->missing_rental ?? 0),
                'Total Annual Rental' => $withRental > 0 ? $this->peso($row?->rental_total) : '—',
                'Average Rental' => $withRental > 0 ? $this->peso(((float) $row?->rental_total) / $withRental) : '—',
            ];
        })->all();

        $unassigned = (clone $query)->whereNull('municipality_id');
        $unassignedCount = (clone $unassigned)->count();
        if ($unassignedCount > 0) {
            $missing = (clone $unassigned)->whereNull('annual_rental')->count();
            $withRental = $unassignedCount - $missing;
            $rows[] = [
                'Municipality' => 'Location not recorded',
                'Applications' => (string) $unassignedCount,
                'With Rental' => (string) $withRental,
                'Missing Rental' => (string) $missing,
                'Total Annual Rental' => $withRental > 0 ? $this->peso((clone $unassigned)->sum('annual_rental')) : '—',
                'Average Rental' => $withRental > 0 ? $this->peso((float) (clone $unassigned)->sum('annual_rental') / $withRental) : '—',
            ];
        }

        $total = (int) array_sum(array_map(fn (array $row): int => (int) $row['Applications'], $rows));
        $missingRental = (int) array_sum(array_map(fn (array $row): int => (int) $row['Missing Rental'], $rows));

        return $this->report('rental', 'Rental report', 'Annual rental totals and coverage by municipality.', ['Municipality', 'Applications', 'With Rental', 'Missing Rental', 'Total Annual Rental', 'Average Rental'], $rows, [
            $this->summaryCard('Total applications', (string) $total, 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('With annual rental', (string) ($total - $missingRental), 'banknote', null, $total > 0 ? $this->percent($total - $missingRental, $total).' of records' : 'No records'),
            $this->summaryCard('Missing annual rental', (string) $missingRental, 'alert-circle', null, 'No fake rental values'),
            $this->summaryCard('Total annual rental', $this->pesoTotal((clone $query)->sum('annual_rental'), (clone $query)->whereNotNull('annual_rental')->count()), 'banknote', null, 'Recorded rentals only'),
        ], 'No rental data matches the selected filters.');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function processing(array $filters): array
    {
        $applications = $this->filteredQuery($filters)
            ->orderByRaw('date_of_application is null')
            ->orderByDesc('date_of_application')
            ->orderBy('application_number')
            ->get();

        $rows = $applications->map(fn (Application $application): array => [
            'Application No.' => $this->text($application->application_number),
            'Occupant' => $this->text($application->actual_occupant),
            'Status' => $this->text($application->applicationStatus?->name),
            'Date Applied' => $this->date($application->date_of_application),
            'Received by PENRO' => $this->date($application->date_received_by_penro),
            'Released by PENRO' => $this->date($application->date_released_by_penro),
            'Received by RO' => $this->date($application->date_received_by_ro),
            'Approved Appraisal' => $this->date($application->date_approved_appraisal),
            'App to PENRO (days)' => $this->daysBetween($application->date_of_application, $application->date_received_by_penro),
            'App to Approval (days)' => $this->daysBetween($application->date_of_application, $application->date_approved_appraisal),
        ])->all();

        $complete = $applications->filter(fn (Application $a): bool => $a->date_of_application !== null && $a->date_approved_appraisal !== null);

        return $this->report('processing', 'Processing report', 'Processing stage dates and turnaround days where records are available.', array_keys($rows[0] ?? [
            'Application No.' => null, 'Occupant' => null, 'Status' => null, 'Date Applied' => null, 'Received by PENRO' => null,
            'Released by PENRO' => null, 'Received by RO' => null, 'Approved Appraisal' => null, 'App to PENRO (days)' => null, 'App to Approval (days)' => null,
        ]), $rows, [
            $this->summaryCard('Total records', (string) $applications->count(), 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('With approved appraisal', (string) $applications->whereNotNull('date_approved_appraisal')->count(), 'calendar', null, 'Recorded approval dates'),
            $this->summaryCard('With full turnaround', (string) $complete->count(), 'clock', null, 'Applied + approved dates present'),
            $this->summaryCard('Avg. days to approval', $this->averageDays($complete), 'chart-bar', null, 'Only complete dated records'),
        ], 'No processing records match the selected filters.');
    }

    /**
     * @param  list<string>  $headings
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array{label:string,value:string,icon:string,unit:?string,hint:?string}>  $summary
     * @return array{key:string,label:string,description:string,headings:list<string>,rows:list<array<string, mixed>>,summary:list<array{label:string,value:string,icon:string,unit:?string,hint:?string}>,empty:string}
     */
    private function report(string $key, string $label, string $description, array $headings, array $rows, array $summary, string $empty): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'headings' => $headings,
            'rows' => $rows,
            'summary' => $summary,
            'empty' => $empty,
        ];
    }

    /**
     * @param  Collection<int, Application>  $applications
     * @return list<array{label:string,value:string,icon:string,unit:?string,hint:?string}>
     */
    private function recordSummary(Collection $applications): array
    {
        $withRental = $applications->whereNotNull('annual_rental');

        return [
            $this->summaryCard('Total records', (string) $applications->count(), 'file-text', null, 'Matching selected filters'),
            $this->summaryCard('With annual rental', (string) $withRental->count(), 'banknote', null, $applications->count() > 0 ? $this->percent($withRental->count(), $applications->count()).' of records' : 'No records'),
            $this->summaryCard('Missing annual rental', (string) ($applications->count() - $withRental->count()), 'alert-circle', null, 'No fake values'),
            $this->summaryCard('Total annual rental', $this->pesoTotal($withRental->sum('annual_rental'), $withRental->count()), 'banknote', null, 'Recorded rentals only'),
        ];
    }

    /**
     * @return array{label:string,value:string,icon:string,unit:?string,hint:?string}
     */
    private function summaryCard(string $label, string $value, string $icon, ?string $unit = null, ?string $hint = null): array
    {
        return ['label' => $label, 'value' => $value, 'icon' => $icon, 'unit' => $unit, 'hint' => $hint];
    }

    private function text(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : $value;

        return filled($value) ? (string) $value : '—';
    }

    private function date(mixed $value, string $format = 'M j, Y'): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format($format);
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $trimmed) === 1) {
                try {
                    return Carbon::parse($trimmed)->format($format);
                } catch (\Throwable) {
                    return '—';
                }
            }
        }

        return '—';
    }

    private function area(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return number_format((float) $value, 2);
    }

    private function peso(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return 'PHP '.number_format((float) $value, 2);
    }

    private function pesoTotal(mixed $total, int $count): string
    {
        if ($count === 0) {
            return '—';
        }

        return 'PHP '.number_format((float) $total, 2);
    }

    private function sourceYear(mixed $value): string
    {
        return $value !== null && $value !== '' ? 'CY '.((int) $value) : '—';
    }

    private function percent(int $count, int $total): string
    {
        if ($total === 0) {
            return '—';
        }

        return (string) ((int) round(($count / $total) * 100)).'%';
    }

    private function daysBetween(mixed $from, mixed $to): string
    {
        if (! $from instanceof DateTimeInterface || ! $to instanceof DateTimeInterface) {
            return '—';
        }

        $from = Carbon::instance($from instanceof CarbonInterface ? $from->toDateTime() : $from);
        $to = Carbon::instance($to instanceof CarbonInterface ? $to->toDateTime() : $to);

        return (string) ((int) $from->diffInDays($to));
    }

    /**
     * @param  Collection<int, Application>  $applications
     */
    private function averageDays(Collection $applications): string
    {
        if ($applications->isEmpty()) {
            return '—';
        }

        $total = $applications->sum(fn (Application $application): int => (int) $application->date_of_application?->diffInDays($application->date_approved_appraisal));

        return (string) ((int) round($total / $applications->count()));
    }

    private function digit(string $value): string
    {
        return ctype_digit($value) ? $value : '';
    }

    private function dateString(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }
}
