<?php

namespace Tests\Support;

use ZipArchive;

/**
 * Builds small XLSX workbooks for importer tests.
 */
final class WorkbookFixture
{
    /**
     * @param  array<string, array{year: string, rows: array<int, array<int, string|float|int|null>>}>  $sheets
     */
    public static function create(string $path, array $sheets): string
    {
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $sheetTags = '';
        $relationships = '';
        $index = 1;

        foreach ($sheets as $name => $sheet) {
            $relationshipId = 'rId'.$index;
            $entry = 'worksheets/sheet'.$index.'.xml';

            $sheetTags .= '<sheet name="'.self::escape($name).'" sheetId="'.$index.'" r:id="'.$relationshipId.'"/>';
            $relationships .= '<Relationship Id="'.$relationshipId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="'.$entry.'"/>';

            $archive->addFromString('xl/'.$entry, self::sheetXml($sheet));
            $index++;
        }

        $archive->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetTags.'</sheets></workbook>');

        $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relationships.'</Relationships>');

        $archive->close();

        return $path;
    }

    /**
     * Build a workbook sheet shaped like the real appraisal register.
     *
     * @param  array<string, array<string, string|float|int|null>>  $rows  Field-keyed rows.
     */
    public static function appraisalSheet(int $year, array $rows): array
    {
        $columns = self::columns($year);
        $cells = [];

        foreach ($rows as $offset => $row) {
            $rowNumber = 8 + $offset;

            foreach ($row as $field => $value) {
                if (! isset($columns[$field])) {
                    continue;
                }

                $cells[$rowNumber][$columns[$field]] = $value;
            }
        }

        return ['year' => 'CY '.$year, 'rows' => $cells];
    }

    /**
     * @return array<string, int>
     */
    private static function columns(int $year): array
    {
        $columns = [
            'application_number' => 1,
            'actual_use' => 2,
            'actual_occupant' => 3,
            'total_land_area' => 4,
            'barangay' => 5,
            'municipality' => 6,
            'cenro' => 7,
            'date_of_application' => 8,
            'date_received_by_penro' => 9,
        ];

        if ($year >= 2026) {
            return $columns + [
                'date_released_by_penro' => 10,
                'date_received_by_ro' => 11,
                'date_approved_appraisal' => 12,
                'approved_provisional_permit' => 13,
                'annual_rental' => 14,
                'remarks' => 15,
            ];
        }

        if ($year === 2025) {
            return $columns + [
                'date_received_by_ro' => 10,
                'date_approved_appraisal' => 11,
                'approved_provisional_permit' => 12,
                'annual_rental' => 13,
                'remarks' => 14,
            ];
        }

        return $columns + [
            'date_received_by_ro' => 10,
            'date_approved_appraisal' => 11,
            'approved_provisional_permit' => 12,
            'provisional_permit_number' => 13,
            'annual_rental' => 14,
            'remarks' => 15,
        ];
    }

    /**
     * @param  array{year: string, rows: array<int, array<int, string|float|int|null>>}  $sheet
     */
    private static function sheetXml(array $sheet): string
    {
        $year = (int) preg_replace('/\D+/', '', $sheet['year']);
        $cells = [];

        $cells[1][0] = 'Annex A';
        $cells[3][0] = 'Report on the Approved Appraisal of Foreshore Areas';
        $cells[4][0] = 'CY '.$year;
        $cells[6] = self::headerRow($year);
        $cells[7] = [5 => 'Barangay', 6 => 'Municipality', 7 => 'CENRO'];

        foreach ($sheet['rows'] as $rowNumber => $values) {
            $cells[$rowNumber] = $values;
        }

        ksort($cells);

        $xml = '';

        foreach ($cells as $rowNumber => $values) {
            $rowXml = '';

            foreach ($values as $columnIndex => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $reference = self::columnLetter($columnIndex).$rowNumber;

                if (is_int($value) || is_float($value)) {
                    $rowXml .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';

                    continue;
                }

                $rowXml .= '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'.self::escape($value).'</t></is></c>';
            }

            if ($rowXml !== '') {
                $xml .= '<row r="'.$rowNumber.'">'.$rowXml.'</row>';
            }
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$xml.'</sheetData></worksheet>';
    }

    /**
     * @return array<int, string>
     */
    private static function headerRow(int $year): array
    {
        $headers = [
            0 => 'No.',
            1 => "Foreshore/\nMiscellaneous Lease Application No.",
            2 => 'Actual Use',
            3 => "Actual Occupant/Lessee/\nPermitee",
            4 => "Total Land Area \n(sq. m.)",
            5 => 'Location',
            8 => "Date of Application\nmm-dd-yyyy",
            9 => "Date Received by PENRO\nmm-dd-yyyy",
        ];

        if ($year >= 2026) {
            return $headers + [
                10 => "Date Released from PENRO\nmm-dd-yyyy",
                11 => "Date Received by RO\nmm-dd-yyyy",
                12 => "Date Approved Appraisal\nmm-dd-yyyy",
                13 => 'WITH APPROVED PROVISIONAL PERMIT',
                14 => 'Annual Rental',
                15 => 'Remarks',
            ];
        }

        if ($year === 2025) {
            return $headers + [
                10 => "Date Received by RO\nmm-dd-yyyy",
                11 => "Date Approved Appraisal\nmm-dd-yyyy",
                12 => 'WITH APPROVED PROVISIONAL PERMIT',
                13 => 'Annual Rental',
                14 => 'Remarks',
            ];
        }

        return $headers + [
            10 => "Date Received by RO\nmm-dd-yyyy",
            11 => "Date Approved Appraisal\nmm-dd-yyyy",
            12 => 'WITH APPROVED PROVISIONAL PERMIT',
            13 => 'PROVISIONAL PERMIT NO.',
            14 => 'Annual Rental',
            15 => 'Remarks',
        ];
    }

    private static function columnLetter(int $index): string
    {
        $letters = '';
        $number = $index + 1;

        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $number = intdiv($number - 1, 26);
        }

        return $letters;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
