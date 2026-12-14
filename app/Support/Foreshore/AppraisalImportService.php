<?php

namespace App\Support\Foreshore;

use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\ApplicationRemark;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Turns parsed appraisal rows into a reviewed import plan and writes it.
 */
final class AppraisalImportService
{
    /**
     * @var list<string>
     */
    public const STATUS_ORDER = [
        'Pending',
        'Received by PENRO',
        'Released from PENRO',
        'Received by RO',
        'Approved Appraisal',
        'On Hold',
        'Returned / For Compliance',
        'Completed',
    ];

    /**
     * Build a deduplicated plan without touching the database.
     *
     * @param  list<AppraisalRow>  $rows
     * @param  list<string>  $warnings
     */
    public function plan(array $rows, array $warnings = []): AppraisalImportPlan
    {
        $applications = [];
        $merged = [];

        foreach ($rows as $row) {
            $key = $this->rowKey($row);

            if (! isset($applications[$key])) {
                $applications[$key] = $row;

                continue;
            }

            $existing = $applications[$key];
            $conflicts = $existing->conflicts($row);

            $applications[$key] = $existing->merge($row);

            $merged[$key] ??= [
                'year' => $row->year,
                'sheet' => $row->sheet,
                'number' => $row->applicationNumber,
                'rows' => $applications[$key]->sourceRows,
                'conflicts' => [],
            ];

            $merged[$key]['rows'] = $applications[$key]->sourceRows;
            $merged[$key]['conflicts'] = array_values(array_unique([...$merged[$key]['conflicts'], ...$conflicts]));
        }

        $applications = array_values($applications);

        usort($applications, fn (AppraisalRow $left, AppraisalRow $right): int => [$left->year, $left->sheet, $left->row] <=> [$right->year, $right->sheet, $right->row]);

        $statuses = [];
        $municipalities = [];
        $barangays = [];
        $cenros = [];
        $missing = ['area' => 0, 'rental' => 0, 'municipality' => 0, 'application_date' => 0, 'total' => 0];
        $returnRemarks = [];
        $chronology = [];

        foreach ($applications as $row) {
            $status = $this->statusName($row);
            $statuses[$status] = ($statuses[$status] ?? 0) + 1;

            $municipality = $this->municipalityName($row->municipality);
            $barangay = $this->barangayName($row->barangay);
            $cenro = $this->cenroName($row->cenro);

            if ($municipality !== null) {
                $municipalities[$municipality] = true;

                if ($barangay !== null) {
                    $barangays[$municipality.'|'.$barangay] = ['municipality' => $municipality, 'barangay' => $barangay];
                }
            } elseif ($barangay !== null) {
                $warnings[] = "{$row->sheet}, row {$row->row} ({$row->applicationNumber}): barangay \"{$row->barangay}\" has no municipality; the barangay link will be left blank.";
            }

            if ($cenro === null && $row->cenro !== null) {
                $warnings[] = "{$row->sheet}, row {$row->row} ({$row->applicationNumber}): unrecognised CENRO \"{$row->cenro}\"; the CENRO link will be left blank.";
            }

            if ($cenro !== null) {
                $cenros[$cenro['name']] = $cenro;
            }

            $isMissing = false;

            if ($row->totalLandArea === null) {
                $missing['area']++;
                $isMissing = true;
            }

            if ($row->annualRental === null) {
                $missing['rental']++;
                $isMissing = true;
            }

            if ($municipality === null) {
                $missing['municipality']++;
                $isMissing = true;
            }

            if ($row->dateOfApplication === null) {
                $missing['application_date']++;
                $isMissing = true;
            }

            if ($isMissing) {
                $missing['total']++;
            }

            if ($row->remarks !== null && preg_match('/\breturn(ed)?\b/i', $row->remarks) === 1) {
                $returnRemarks[] = [
                    'year' => $row->year,
                    'sheet' => $row->sheet,
                    'row' => $row->row,
                    'number' => $row->applicationNumber,
                    'remark' => $row->remarks,
                ];
            }

            $chronology = [...$chronology, ...$this->chronologyWarnings($row)];
        }

        $orderedStatuses = [];

        foreach (self::STATUS_ORDER as $name) {
            if (isset($statuses[$name])) {
                $orderedStatuses[$name] = $statuses[$name];
            }
        }

        ksort($municipalities);
        ksort($barangays);
        ksort($cenros);

        return new AppraisalImportPlan(
            applications: $applications,
            rawCount: count($rows),
            merged: array_values($merged),
            reused: $this->reusedApplicationNumbers($applications),
            statuses: $orderedStatuses,
            municipalities: array_keys($municipalities),
            barangays: array_values($barangays),
            cenros: array_values($cenros),
            warnings: $warnings,
            missing: $missing,
            returnRemarks: $returnRemarks,
            chronology: $chronology,
        );
    }

    /**
     * Write a reviewed plan inside a single transaction.
     */
    public function import(AppraisalImportPlan $plan): AppraisalImportResult
    {
        return DB::transaction(function () use ($plan): AppraisalImportResult {
            $statusIds = ApplicationStatus::query()->pluck('id', 'name');

            foreach (self::STATUS_ORDER as $name) {
                if (! $statusIds->has($name)) {
                    throw new RuntimeException("The application status \"{$name}\" is missing. Run the ApplicationStatusSeeder first.");
                }
            }

            $cenroIds = [];

            foreach ($plan->cenros as $cenro) {
                $model = Cenro::query()->firstOrCreate(
                    ['name' => $cenro['name']],
                    ['code' => $cenro['code']],
                );

                $cenroIds[$cenro['name']] = $model->id;
            }

            $municipalityIds = [];

            foreach ($plan->municipalities as $name) {
                $municipalityIds[$name] = Municipality::query()->firstOrCreate(['name' => $name])->id;
            }

            $barangayIds = [];

            foreach ($plan->barangays as $pair) {
                $municipalityId = $municipalityIds[$pair['municipality']] ?? null;

                if ($municipalityId === null) {
                    continue;
                }

                $barangayIds[$pair['municipality'].'|'.$pair['barangay']] = Barangay::query()->firstOrCreate([
                    'municipality_id' => $municipalityId,
                    'name' => $pair['barangay'],
                ])->id;
            }

            $created = 0;
            $skipped = 0;
            $statusLogs = 0;
            $remarks = 0;

            foreach ($plan->applications as $row) {
                $municipality = $this->municipalityName($row->municipality);
                $barangay = $this->barangayName($row->barangay);
                $cenro = $this->cenroName($row->cenro);
                $status = $this->statusName($row);

                $municipalityId = $municipality === null ? null : ($municipalityIds[$municipality] ?? null);
                $barangayId = $barangay === null || $municipality === null
                    ? null
                    : ($barangayIds[$municipality.'|'.$barangay] ?? null);
                $cenroId = $cenro === null ? null : ($cenroIds[$cenro['name']] ?? null);
                $statusId = (int) $statusIds[$status];

                $application = Application::query()->firstOrCreate(
                    [
                        'source_year' => $row->year,
                        'source_sheet' => $row->sheet,
                        'application_number' => $row->applicationNumber,
                    ],
                    [
                        'application_type' => $row->applicationType,
                        'actual_use' => $row->actualUse,
                        'actual_occupant' => $row->actualOccupant,
                        'total_land_area' => $row->totalLandArea,
                        'barangay_id' => $barangayId,
                        'municipality_id' => $municipalityId,
                        'cenro_id' => $cenroId,
                        'date_of_application' => $row->dateOfApplication,
                        'date_received_by_penro' => $row->dateReceivedByPenro,
                        'date_released_by_penro' => $row->dateReleasedByPenro,
                        'date_received_by_ro' => $row->dateReceivedByRo,
                        'date_approved_appraisal' => $row->dateApprovedAppraisal,
                        'approved_provisional_permit' => $row->approvedProvisionalPermit,
                        'provisional_permit_number' => $row->provisionalPermitNumber,
                        'annual_rental' => $row->annualRental,
                        'application_status_id' => $statusId,
                        'remarks' => $row->remarks,
                        'source_row' => $row->row,
                        'version' => 1,
                    ],
                );

                if (! $application->wasRecentlyCreated) {
                    $skipped++;

                    continue;
                }

                $created++;

                ApplicationStatusLog::query()->create([
                    'application_id' => $application->id,
                    'from_status_id' => null,
                    'to_status_id' => $statusId,
                    'remarks' => "Initial status imported from {$row->sheet}, row {$row->row}.",
                    'changed_by' => null,
                    'changed_at' => now(),
                ]);

                $statusLogs++;

                if ($row->remarks !== null) {
                    ApplicationRemark::query()->create([
                        'application_id' => $application->id,
                        'body' => $row->remarks,
                        'created_by' => null,
                    ]);

                    $remarks++;
                }

                if (count($row->sourceRows) > 1) {
                    ApplicationRemark::query()->create([
                        'application_id' => $application->id,
                        'body' => 'Consolidated from worksheet rows '.implode(' and ', $row->sourceRows).'.',
                        'created_by' => null,
                    ]);

                    $remarks++;
                }
            }

            if ($created > 0) {
                ActivityLog::query()->create([
                    'user_id' => null,
                    'action' => 'application.imported',
                    'subject_type' => null,
                    'subject_id' => null,
                    'description' => "Imported {$created} application(s) from the source appraisal workbook.",
                ]);
            }

            return new AppraisalImportResult(
                created: $created,
                skipped: $skipped,
                statusLogs: $statusLogs,
                remarks: $remarks,
                municipalities: count($municipalityIds),
                barangays: count($barangayIds),
                cenros: count($cenroIds),
            );
        });
    }

    public function statusName(AppraisalRow $row): string
    {
        $hasApprovedPermit = $row->approvedProvisionalPermit !== null
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $row->approvedProvisionalPermit) === 1;

        return match (true) {
            $row->dateApprovedAppraisal !== null, $hasApprovedPermit => 'Approved Appraisal',
            $row->dateReceivedByRo !== null => 'Received by RO',
            $row->dateReleasedByPenro !== null => 'Released from PENRO',
            $row->dateReceivedByPenro !== null => 'Received by PENRO',
            default => 'Pending',
        };
    }

    public function municipalityName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $value)));

        return $normalized === 'MAASIN' ? 'Maasin City' : $this->titleCase($value);
    }

    public function barangayName(?string $value): ?string
    {
        return $value === null ? null : $this->titleCase($value);
    }

    /**
     * @return array{name: string, code: string}|null
     */
    public function cenroName(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }

        return match (mb_strtoupper(trim($value))) {
            'CM', 'MAASIN', 'CENRO MAASIN' => ['name' => 'CENRO Maasin', 'code' => 'CM'],
            'CSJ', 'SAN JUAN', 'CENRO SAN JUAN' => ['name' => 'CENRO San Juan', 'code' => 'CSJ'],
            default => null,
        };
    }

    public function titleCase(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));
        $value = mb_convert_case(mb_strtolower($value), MB_CASE_TITLE);

        $roman = ['i' => 'I', 'ii' => 'II', 'iii' => 'III', 'iv' => 'IV', 'v' => 'V', 'vi' => 'VI'];
        $words = explode(' ', $value);

        foreach ($words as &$word) {
            $lower = mb_strtolower($word);

            if (isset($roman[$lower])) {
                $word = $roman[$lower];
            }
        }

        unset($word);

        return implode(' ', $words);
    }

    private function rowKey(AppraisalRow $row): string
    {
        return $row->year.'|'.$row->sheet.'|'.mb_strtolower($row->applicationNumber);
    }

    /**
     * @param  list<AppraisalRow>  $applications
     * @return list<array{number: string, years: list<int>}>
     */
    private function reusedApplicationNumbers(array $applications): array
    {
        $numbers = [];

        foreach ($applications as $row) {
            $key = mb_strtoupper($row->applicationNumber);
            $numbers[$key]['number'] = $row->applicationNumber;
            $numbers[$key]['years'][] = $row->year;
        }

        $reused = [];

        foreach ($numbers as $entry) {
            $years = array_values(array_unique($entry['years']));
            sort($years);

            if (count($years) > 1) {
                $reused[] = ['number' => $entry['number'], 'years' => $years];
            }
        }

        usort($reused, fn (array $left, array $right): int => strcmp($left['number'], $right['number']));

        return $reused;
    }

    /**
     * @return list<string>
     */
    private function chronologyWarnings(AppraisalRow $row): array
    {
        $dates = array_filter([
            'Date of application' => $row->dateOfApplication,
            'Date received by PENRO' => $row->dateReceivedByPenro,
            'Date released from PENRO' => $row->dateReleasedByPenro,
            'Date received by RO' => $row->dateReceivedByRo,
            'Date approved appraisal' => $row->dateApprovedAppraisal,
        ], fn (?string $date): bool => $date !== null);

        $warnings = [];
        $previousLabel = null;
        $previousDate = null;

        foreach ($dates as $label => $date) {
            if ($previousDate !== null && $date < $previousDate) {
                $warnings[] = "{$row->sheet}, row {$row->row} ({$row->applicationNumber}): {$label} ({$date}) is earlier than {$previousLabel} ({$previousDate}).";
            }

            $previousLabel = $label;
            $previousDate = $date;
        }

        return $warnings;
    }
}
