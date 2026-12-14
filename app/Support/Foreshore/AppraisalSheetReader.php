<?php

namespace App\Support\Foreshore;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Parses the appraisal sheets of a workbook into appraisal rows.
 */
final class AppraisalSheetReader
{
    public function __construct(private readonly WorkbookReader $reader) {}

    /**
     * @return array{rows: list<AppraisalRow>, warnings: list<string>, sheets: array<string, int>}
     */
    public function read(string $path): array
    {
        $rows = [];
        $warnings = [];
        $sheets = [];

        foreach ($this->reader->read($path) as $sheetName => $cells) {
            $year = $this->sheetYear($sheetName, $cells);

            if ($year === null) {
                continue;
            }

            $sheets[$sheetName] = 0;

            $header = $this->header($cells);

            if ($header === null) {
                $warnings[] = "{$sheetName}: no appraisal header row was found; sheet skipped.";

                continue;
            }

            [$headerRow, $columns] = $header;

            foreach ($cells as $rowNumber => $rowCells) {
                if ($rowNumber <= $headerRow + 1) {
                    continue;
                }

                $applicationNumber = $this->text($rowCells[$columns['application_number']] ?? null);

                if ($applicationNumber === null || preg_match('/^(FLA|MLA)\b/i', $applicationNumber) !== 1) {
                    if ($this->hasData($rowCells, $columns)) {
                        $warnings[] = "{$sheetName}, row {$rowNumber}: no recognisable FLA/MLA application number; row skipped.";
                    }

                    continue;
                }

                $rows[] = $this->row($year, $sheetName, $rowNumber, $rowCells, $columns, $warnings);
                $sheets[$sheetName]++;
            }
        }

        return ['rows' => $rows, 'warnings' => $warnings, 'sheets' => $sheets];
    }

    /**
     * @param  array<int, string|null>  $cells
     * @param  array<string, int>  $columns
     * @param  list<string>  $warnings
     */
    private function row(int $year, string $sheet, int $rowNumber, array $cells, array $columns, array &$warnings): AppraisalRow
    {
        $applicationNumber = (string) $this->text($cells[$columns['application_number']] ?? null);
        $prefix = strtoupper(substr($applicationNumber, 0, 3));

        $permit = $this->cell($cells, $columns, 'approved_provisional_permit');
        $permitDate = $this->date($permit);

        return new AppraisalRow(
            year: $year,
            sheet: $sheet,
            row: $rowNumber,
            applicationNumber: $applicationNumber,
            applicationType: in_array($prefix, ['FLA', 'MLA'], true) ? $prefix : null,
            actualUse: $this->cell($cells, $columns, 'actual_use'),
            actualOccupant: $this->cell($cells, $columns, 'actual_occupant'),
            totalLandArea: $this->number(
                $this->cell($cells, $columns, 'total_land_area'),
                "{$sheet}, row {$rowNumber}: total land area",
                $warnings,
            ),
            barangay: $this->cell($cells, $columns, 'barangay'),
            municipality: $this->cell($cells, $columns, 'municipality'),
            cenro: $this->cell($cells, $columns, 'cenro'),
            dateOfApplication: $this->date(
                $this->cell($cells, $columns, 'date_of_application'),
                "{$sheet}, row {$rowNumber}: date of application",
                $warnings,
            ),
            dateReceivedByPenro: $this->date(
                $this->cell($cells, $columns, 'date_received_by_penro'),
                "{$sheet}, row {$rowNumber}: date received by PENRO",
                $warnings,
            ),
            dateReleasedByPenro: $this->date(
                $this->cell($cells, $columns, 'date_released_from_penro'),
                "{$sheet}, row {$rowNumber}: date released from PENRO",
                $warnings,
            ),
            dateReceivedByRo: $this->date(
                $this->cell($cells, $columns, 'date_received_by_ro'),
                "{$sheet}, row {$rowNumber}: date received by RO",
                $warnings,
            ),
            dateApprovedAppraisal: $this->date(
                $this->cell($cells, $columns, 'date_approved_appraisal'),
                "{$sheet}, row {$rowNumber}: date approved appraisal",
                $warnings,
            ),
            approvedProvisionalPermit: $permitDate ?? $permit,
            provisionalPermitNumber: $this->cell($cells, $columns, 'provisional_permit_number'),
            annualRental: $this->number(
                $this->cell($cells, $columns, 'annual_rental'),
                "{$sheet}, row {$rowNumber}: annual rental",
                $warnings,
            ),
            remarks: $this->cell($cells, $columns, 'remarks'),
            sourceRows: [$rowNumber],
        );
    }

    /**
     * @param  array<int, string|null>  $cells
     * @param  array<string, int>  $columns
     */
    private function cell(array $cells, array $columns, string $field): ?string
    {
        if (! isset($columns[$field])) {
            return null;
        }

        return $this->text($cells[$columns[$field]] ?? null);
    }

    /**
     * Locate the header row and map field names to column indexes.
     *
     * @param  array<int, array<int, string|null>>  $cells
     * @return array{0: int, 1: array<string, int>}|null
     */
    private function header(array $cells): ?array
    {
        foreach ($cells as $rowNumber => $rowCells) {
            $joined = mb_strtolower(implode(' ', array_filter($rowCells, fn (mixed $value): bool => $value !== null && trim((string) $value) !== '')));

            if (! str_contains($joined, 'foreshore') || ! str_contains($joined, 'application no')) {
                continue;
            }

            $columns = [];

            foreach ($rowCells as $index => $value) {
                $key = $this->headerKey((string) $value);

                if ($key !== null && ! isset($columns[$key])) {
                    $columns[$key] = $index;
                }
            }

            foreach ($cells[$rowNumber + 1] ?? [] as $index => $value) {
                $key = $this->headerKey((string) $value);

                if (in_array($key, ['barangay', 'municipality', 'cenro'], true)) {
                    $columns[$key] = $index;
                }
            }

            return [$rowNumber, $columns];
        }

        return null;
    }

    private function headerKey(string $value): ?string
    {
        $text = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
        $text = trim((string) preg_replace('/mm[- ]dd[- ]yyyy/u', '', $text));

        return match (true) {
            str_contains($text, 'foreshore') && str_contains($text, 'application no') => 'application_number',
            $text === 'actual use' => 'actual_use',
            str_contains($text, 'actual occupant') => 'actual_occupant',
            str_contains($text, 'total land area') => 'total_land_area',
            $text === 'barangay' => 'barangay',
            $text === 'municipality' => 'municipality',
            $text === 'cenro' => 'cenro',
            str_starts_with($text, 'date of application') => 'date_of_application',
            str_starts_with($text, 'date received by penro') => 'date_received_by_penro',
            str_starts_with($text, 'date released from penro'), str_starts_with($text, 'date released by penro') => 'date_released_from_penro',
            str_starts_with($text, 'date received by ro') => 'date_received_by_ro',
            str_starts_with($text, 'date approved appraisal') => 'date_approved_appraisal',
            str_starts_with($text, 'with approved provisional permit') => 'approved_provisional_permit',
            str_starts_with($text, 'provisional permit no') => 'provisional_permit_number',
            $text === 'annual rental' => 'annual_rental',
            $text === 'remarks' => 'remarks',
            default => null,
        };
    }

    /**
     * @param  array<int, string|null>  $rowCells
     * @param  array<string, int>  $columns
     */
    private function hasData(array $rowCells, array $columns): bool
    {
        foreach (['actual_use', 'actual_occupant', 'total_land_area', 'barangay', 'municipality', 'cenro', 'date_of_application', 'annual_rental'] as $field) {
            if (isset($columns[$field]) && $this->text($rowCells[$columns[$field]] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<int, string|null>>  $cells
     */
    private function sheetYear(string $sheetName, array $cells): ?int
    {
        if (preg_match('/CY\s*(\d{4})/i', $sheetName, $matches) === 1) {
            return (int) $matches[1];
        }

        foreach ($cells as $rowCells) {
            foreach ($rowCells as $value) {
                if (is_string($value) && preg_match('/^CY\s*(\d{4})$/i', trim($value), $matches) === 1) {
                    return (int) $matches[1];
                }
            }
        }

        return null;
    }

    private function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $text === '' ? null : $text;
    }

    /**
     * @param  list<string>  $warnings
     */
    private function date(?string $value, ?string $context = null, array &$warnings = []): ?string
    {
        if ($value === null) {
            return null;
        }

        $serialBase = new DateTimeImmutable('1899-12-30 00:00:00', new DateTimeZone('UTC'));

        if (is_numeric($value)) {
            $serial = (int) floor((float) $value);

            if ($serial >= 1 && $serial <= 2_958_465) {
                return $serialBase->modify("+{$serial} days")->format('Y-m-d');
            }
        }

        foreach (['!m/d/Y', '!n/j/Y', '!m-d-Y', '!n-j-Y', '!Y-m-d'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value);

            if ($parsed === false) {
                continue;
            }

            $errors = DateTimeImmutable::getLastErrors();

            if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
                continue;
            }

            return $parsed->format('Y-m-d');
        }

        if ($context !== null) {
            $warnings[] = "{$context}: could not parse date \"{$value}\"; stored as blank.";
        }

        return null;
    }

    /**
     * @param  list<string>  $warnings
     */
    private function number(?string $value, ?string $context = null, array &$warnings = []): ?float
    {
        if ($value === null) {
            return null;
        }

        $text = str_replace([',', '₱', 'PHP', ' '], '', $value);

        if (! is_numeric($text)) {
            if ($context !== null) {
                $warnings[] = "{$context}: could not parse number \"{$value}\"; stored as blank.";
            }

            return null;
        }

        return round((float) $text, 2);
    }
}
