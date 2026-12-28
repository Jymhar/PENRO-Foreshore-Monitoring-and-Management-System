<?php

namespace App\Services\Monitoring;

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function snapshot(?int $trendYear = null): array
    {
        $applicationCount = Application::query()->count();

        $statuses = ApplicationStatus::query()
            ->orderBy('sort_order')
            ->withCount('applications')
            ->get();

        $statusBreakdown = $statuses
            ->map(function (ApplicationStatus $status) use ($applicationCount): array {
                $count = (int) $status->applications_count;

                return [
                    'id' => $status->id,
                    'name' => $status->name,
                    'count' => $count,
                    'percent' => $applicationCount > 0 && $count > 0
                        ? max(1, (int) round($count / $applicationCount * 100))
                        : 0,
                    'tone' => $this->statusTone($status->name),
                    'color' => $this->statusColor($status->name),
                    'url' => route('applications.index', [
                        'tab' => 'active',
                        'status' => (string) $status->id,
                    ]),
                ];
            })
            ->all();

        $areaTotal = (float) Application::query()->sum('total_land_area');
        $rentalTotal = (float) Application::query()->sum('annual_rental');
        $areaRecords = Application::query()->whereNotNull('total_land_area')->count();
        $rentalRecords = Application::query()->whereNotNull('annual_rental')->count();

        $missingArea = $applicationCount - $areaRecords;
        $missingRental = $applicationCount - $rentalRecords;
        $missingMunicipality = Application::query()->whereNull('municipality_id')->count();
        $missingApplicationDate = Application::query()->whereNull('date_of_application')->count();

        $incompleteCount = Application::query()
            ->where(function (Builder $query): void {
                $query->whereNull('total_land_area')
                    ->orWhereNull('annual_rental')
                    ->orWhereNull('municipality_id')
                    ->orWhereNull('date_of_application');
            })
            ->count();

        $recentApplications = Application::query()
            ->with(['applicationStatus:id,name', 'municipality:id,name'])
            ->latest('updated_at')
            ->limit(7)
            ->get(['id', 'public_id', 'application_number', 'actual_occupant', 'municipality_id', 'application_status_id', 'updated_at']);

        $trend = $this->trend($trendYear);
        $attention = $this->attentionItems();
        $municipalityBreakdown = $this->municipalityBreakdown();
        $rentalOverview = $this->rentalOverview();

        $recentStatusChanges = ApplicationStatusLog::query()
            ->with([
                'application' => fn ($query) => $query->select('id', 'application_number'),
                'fromStatus:id,name',
                'toStatus:id,name',
                'changedBy:id,name',
            ])
            ->latest('changed_at')
            ->limit(6)
            ->get();

        return [
            'applicationCount' => $applicationCount,
            'statusCount' => $statuses->count(),
            'statusBreakdown' => $statusBreakdown,
            'areaTotal' => $areaTotal,
            'rentalTotal' => $rentalTotal,
            'areaRecords' => $areaRecords,
            'rentalRecords' => $rentalRecords,
            'missingArea' => $missingArea,
            'missingRental' => $missingRental,
            'missingMunicipality' => $missingMunicipality,
            'missingApplicationDate' => $missingApplicationDate,
            'incompleteCount' => $incompleteCount,
            'recentApplications' => $recentApplications,
            'recentStatusChanges' => $recentStatusChanges,
            'trend' => $trend,
            'attention' => $attention,
            'attentionCount' => count($attention),
            'municipalityBreakdown' => $municipalityBreakdown,
            'rentalOverview' => $rentalOverview,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function trend(?int $selectedYear): array
    {
        $years = collect([
            ...Application::query()->whereNotNull('date_received_by_penro')->selectRaw('YEAR(date_received_by_penro) as y')->pluck('y'),
            ...Application::query()->whereNotNull('date_approved_appraisal')->selectRaw('YEAR(date_approved_appraisal) as y')->pluck('y'),
        ])
            ->filter(fn ($year): bool => is_numeric($year))
            ->map(fn ($year): int => (int) $year)
            ->unique()
            ->sort()
            ->values();

        $currentYear = (int) now()->year;
        if ($years->doesntContain($currentYear)) {
            $years->push($currentYear);
            $years = $years->sort()->values();
        }

        $year = $selectedYear !== null && $years->contains($selectedYear)
            ? $selectedYear
            : ($years->contains($currentYear) ? $currentYear : (int) $years->last());

        $received = Application::query()
            ->whereNotNull('date_received_by_penro')
            ->whereYear('date_received_by_penro', $year)
            ->selectRaw('MONTH(date_received_by_penro) as month, COUNT(*) as total')
            ->groupBy('month')
            ->pluck('total', 'month');

        $approved = Application::query()
            ->whereNotNull('date_approved_appraisal')
            ->whereYear('date_approved_appraisal', $year)
            ->selectRaw('MONTH(date_approved_appraisal) as month, COUNT(*) as total')
            ->groupBy('month')
            ->pluck('total', 'month');

        $months = collect(range(1, 12))->map(function (int $month) use ($received, $approved): array {
            return [
                'month' => $month,
                'label' => Carbon::create(null, $month, 1)?->format('M') ?? (string) $month,
                'received' => (int) ($received[$month] ?? 0),
                'approved' => (int) ($approved[$month] ?? 0),
            ];
        })->all();

        return [
            'year' => $year,
            'years' => $years->all(),
            'months' => $months,
            'max' => max(1, (int) collect($months)->max('received'), (int) collect($months)->max('approved')),
            'currentMonth' => $year === $currentYear ? (int) now()->month : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function attentionItems(): array
    {
        $statuses = ApplicationStatus::query()->pluck('id', 'name');
        $pendingId = $statuses['Pending'] ?? null;
        $onHoldId = $statuses['On Hold'] ?? null;
        $returnedId = $statuses['Returned / For Compliance'] ?? null;
        $approvedId = $statuses['Approved Appraisal'] ?? null;
        $receivedRoId = $statuses['Received by RO'] ?? null;

        $items = collect();

        $candidates = Application::query()
            ->with(['applicationStatus:id,name'])
            ->where(function (Builder $query) use ($pendingId, $onHoldId, $returnedId, $approvedId, $receivedRoId): void {
                $query->when($returnedId, fn (Builder $q) => $q->orWhere('application_status_id', $returnedId))
                    ->when($onHoldId, fn (Builder $q) => $q->orWhere('application_status_id', $onHoldId))
                    ->when($pendingId, fn (Builder $q) => $q->orWhere(function (Builder $pendingQuery) use ($pendingId): void {
                        $pendingQuery->where('application_status_id', $pendingId)
                            ->whereNull('date_received_by_penro');
                    }))
                    ->when($approvedId, fn (Builder $q) => $q->orWhere(function (Builder $approvedQuery) use ($approvedId): void {
                        $approvedQuery->where('application_status_id', $approvedId)
                            ->whereNull('annual_rental');
                    }))
                    ->when($receivedRoId, fn (Builder $q) => $q->orWhere(function (Builder $roQuery) use ($receivedRoId): void {
                        $roQuery->where('application_status_id', $receivedRoId)
                            ->where(function (Builder $dateQuery): void {
                                $dateQuery->whereNull('date_received_by_ro')
                                    ->orWhereDate('date_received_by_ro', '<=', now()->subDays(30));
                            });
                    }));
            })
            ->latest('updated_at')
            ->get([
                'id', 'public_id', 'application_number', 'actual_occupant', 'application_status_id',
                'date_of_application', 'date_received_by_penro', 'date_received_by_ro',
                'annual_rental', 'remarks', 'updated_at',
            ]);

        foreach ($candidates as $application) {
            $statusName = $application->applicationStatus?->name;

            if ($statusName === 'Returned / For Compliance') {
                $items->push($this->attentionItem($application, 'danger', 'Returned for compliance', $application->remarks ?: 'Review the record and address the noted compliance issue.'));
            }

            if ($statusName === 'On Hold') {
                $since = $application->updated_at?->translatedFormat('M j, Y');
                $detail = $since ? "On hold since {$since}." : 'On hold.';
                if (is_string($application->remarks) && trim($application->remarks) !== '') {
                    $detail .= ' '.Str::limit(trim($application->remarks), 90);
                }

                $items->push($this->attentionItem($application, 'warning', 'On hold', $detail));
            }

            if ($statusName === 'Pending' && $application->date_received_by_penro === null) {
                if ($application->date_of_application === null) {
                    $items->push($this->attentionItem($application, 'warning', 'Pending — missing application date', 'Date of application is not recorded and no PENRO receipt date is set.'));
                } else {
                    $days = (int) $application->date_of_application->diffInDays(now());
                    if ($days >= 30) {
                        $items->push($this->attentionItem($application, 'warning', "Pending {$days} days without PENRO receipt", 'No date received by PENRO has been recorded yet.'));
                    }
                }
            }

            if ($statusName === 'Approved Appraisal' && $application->annual_rental === null) {
                $items->push($this->attentionItem($application, 'warning', 'Approved appraisal missing annual rental', 'An appraisal is recorded, but annual rental is still blank.'));
            }

            if ($statusName === 'Received by RO') {
                if ($application->date_received_by_ro === null) {
                    $items->push($this->attentionItem($application, 'warning', 'Received by RO date not recorded', 'Status is Received by RO, but the receipt date is blank.'));
                } else {
                    $days = (int) $application->date_received_by_ro->diffInDays(now());
                    if ($days >= 30) {
                        $items->push($this->attentionItem($application, 'warning', "Received by RO {$days} days ago", 'No approved appraisal date has been recorded yet.'));
                    }
                }
            }
        }

        return $items
            ->unique(fn (array $item): string => $item['id'].'|'.$item['title'])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function attentionItem(Application $application, string $tone, string $title, string $detail): array
    {
        return [
            'id' => (string) $application->public_id,
            'tone' => $tone,
            'title' => $title,
            'detail' => $detail,
            'application_number' => $application->application_number,
            'occupant' => $application->actual_occupant,
            'url' => route('applications.show', $application),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function municipalityBreakdown(): array
    {
        $grouped = Application::query()
            ->leftJoin('municipalities', 'municipalities.id', '=', 'applications.municipality_id')
            ->leftJoin('cenros', 'cenros.id', '=', 'applications.cenro_id')
            ->selectRaw("COALESCE(municipalities.name, 'Location not recorded') as municipality_name")
            ->selectRaw('applications.municipality_id as municipality_id')
            ->selectRaw('cenros.code as cenro_code')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('municipality_name', 'applications.municipality_id', 'cenros.code')
            ->get();

        $rows = $grouped
            ->groupBy(fn ($row): string => ($row->municipality_id === null ? 'null' : (string) $row->municipality_id).'|'.$row->municipality_name)
            ->map(function (Collection $items): array {
                $first = $items->first();
                $name = (string) $first->municipality_name;
                $municipalityId = $first->municipality_id !== null ? (int) $first->municipality_id : null;
                $cm = (int) $items->where('cenro_code', 'CM')->sum('total');
                $csj = (int) $items->where('cenro_code', 'CSJ')->sum('total');
                $total = (int) $items->sum('total');
                $unassigned = max(0, $total - $cm - $csj);

                return [
                    'id' => $municipalityId,
                    'name' => $name,
                    'total' => $total,
                    'cm' => $cm,
                    'csj' => $csj,
                    'unassigned' => $unassigned,
                    'url' => $municipalityId !== null
                        ? route('applications.index', ['tab' => 'active', 'municipality' => (string) $municipalityId])
                        : route('applications.index', ['tab' => 'active', 'missing' => '1']),
                ];
            })
            ->sortByDesc('total')
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->sortByDesc('total')
            ->take(8)
            ->values()
            ->all();

        $max = max(1, (int) collect($rows)->max('total'));

        return [
            'rows' => $rows,
            'max' => $max,
            'total' => (int) Application::query()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rentalOverview(): array
    {
        $yearRows = Application::query()
            ->whereNotNull('source_year')
            ->selectRaw('source_year as year')
            ->selectRaw('COUNT(*) as applications')
            ->selectRaw('SUM(CASE WHEN annual_rental IS NOT NULL THEN 1 ELSE 0 END) as rental_records')
            ->selectRaw('SUM(annual_rental) as rental_total')
            ->selectRaw("SUM(CASE WHEN application_type = 'FLA' THEN 1 ELSE 0 END) as fla_count")
            ->selectRaw("SUM(CASE WHEN application_type = 'MLA' THEN 1 ELSE 0 END) as mla_count")
            ->groupBy('source_year')
            ->orderByDesc('source_year')
            ->limit(4)
            ->get()
            ->sortBy('year')
            ->values()
            ->map(function ($row): array {
                $rentalRecords = (int) $row->rental_records;
                $rentalTotal = $rentalRecords > 0 ? (float) $row->rental_total : null;

                return [
                    'year' => (int) $row->year,
                    'applications' => (int) $row->applications,
                    'rental_records' => $rentalRecords,
                    'rental_total' => $rentalTotal,
                    'fla_count' => (int) $row->fla_count,
                    'mla_count' => (int) $row->mla_count,
                ];
            })
            ->all();

        $latest = $yearRows !== [] ? $yearRows[array_key_last($yearRows)] : null;
        $previous = count($yearRows) > 1 ? $yearRows[array_key_last($yearRows) - 1] : null;

        $changePercent = null;
        if (
            is_array($latest)
            && is_array($previous)
            && $latest['rental_total'] !== null
            && $previous['rental_total'] !== null
            && (float) $previous['rental_total'] > 0
        ) {
            $changePercent = (($latest['rental_total'] - $previous['rental_total']) / $previous['rental_total']) * 100;
        }

        $maxRental = max(1.0, (float) collect($yearRows)->max('rental_total'));

        $approvedStatusId = ApplicationStatus::query()->where('name', 'Approved Appraisal')->value('id');
        $approvedWithoutRental = $approvedStatusId
            ? Application::query()->where('application_status_id', $approvedStatusId)->whereNull('annual_rental')->count()
            : 0;

        $lastAppraisal = Application::query()
            ->whereNotNull('date_approved_appraisal')
            ->max('date_approved_appraisal');

        $noSourceYearCount = Application::query()->whereNull('source_year')->count();

        return [
            'years' => $yearRows,
            'max' => $maxRental,
            'latest' => $latest,
            'previous' => $previous,
            'change_percent' => $changePercent,
            'approved_without_rental' => $approvedWithoutRental,
            'last_appraisal' => $lastAppraisal ? Carbon::parse($lastAppraisal)->translatedFormat('M j, Y') : null,
            'no_source_year_count' => $noSourceYearCount,
        ];
    }

    private function statusTone(string $name): string
    {
        return match ($name) {
            'Completed' => 'bg-success-600',
            'On Hold' => 'bg-warning-600',
            'Returned / For Compliance' => 'bg-danger-600',
            'Pending' => 'bg-gold-500',
            default => 'bg-penro-800',
        };
    }

    private function statusColor(string $name): string
    {
        return match ($name) {
            'Pending' => '#c5a66a',
            'Received by PENRO' => '#315c49',
            'Released from PENRO' => '#5f8a78',
            'Received by RO' => '#8aa89a',
            'Approved Appraisal' => '#183d32',
            'On Hold' => '#b88736',
            'Returned / For Compliance' => '#b94a48',
            'Completed' => '#397b55',
            default => '#727b75',
        };
    }
}
