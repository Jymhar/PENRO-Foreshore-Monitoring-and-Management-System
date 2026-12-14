<?php

namespace App\Support\Foreshore;

/**
 * A reviewed, deduplicated set of rows ready to import.
 */
final readonly class AppraisalImportPlan
{
    /**
     * @param  list<AppraisalRow>  $applications
     * @param  list<array{year: int, sheet: string, number: string, rows: list<int>, conflicts: list<string>}>  $merged
     * @param  list<array{number: string, years: list<int>}>  $reused
     * @param  array<string, int>  $statuses
     * @param  list<string>  $municipalities
     * @param  list<array{municipality: string, barangay: string}>  $barangays
     * @param  list<array{name: string, code: string}>  $cenros
     * @param  list<string>  $warnings
     * @param  array{area: int, rental: int, municipality: int, application_date: int, total: int}  $missing
     * @param  list<array{year: int, sheet: string, row: int, number: string, remark: string}>  $returnRemarks
     * @param  list<string>  $chronology
     */
    public function __construct(
        public array $applications,
        public int $rawCount,
        public array $merged,
        public array $reused,
        public array $statuses,
        public array $municipalities,
        public array $barangays,
        public array $cenros,
        public array $warnings,
        public array $missing,
        public array $returnRemarks,
        public array $chronology,
    ) {}
}
