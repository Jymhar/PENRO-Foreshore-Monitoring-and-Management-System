<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

final class AppraisalReportSheet implements Export, FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    /**
     * @param  list<string>  $headings
     * @param  list<array<string,mixed>>  $rows
     */
    public function __construct(
        private readonly string $title,
        private readonly string $yearLabel,
        private readonly array $headings,
        private readonly array $rows,
    ) {}

    public function title(): string
    {
        $title = preg_replace('/[\\\\\\/?*\\[\\]:]/', '-', $this->title) ?: 'Appraisal';

        return mb_substr($title, 0, 31);
    }

    /**
     * @return list<array<int, mixed>>
     */
    public function array(): array
    {
        $columns = $this->columns();
        $last = $this->columnLetter(count($columns));
        $locationStart = $this->columnLetter(5);
        $locationEnd = $this->columnLetter(7);

        $rows = [];
        $rows[] = ['Annex A'];
        $rows[] = [];
        $rows[] = ['Report on the Approved Appraisal of Foreshore Areas'];
        $rows[] = [$this->yearLabel];
        $rows[] = [];

        $header1 = [];
        $header2 = [];
        foreach ($columns as $column) {
            $group = $column['group'] ?? null;
            $header1[] = $group ?? $column['label'];
            $header2[] = $group !== null ? $column['label'] : $column['label'];
        }
        $rows[] = $header1;
        $rows[] = $header2;

        foreach (array_values($this->rows) as $index => $row) {
            $line = [$index + 1];
            foreach ($columns as $column) {
                if ($column['key'] === 'no') {
                    continue;
                }
                $line[] = $this->value($row[$column['key']] ?? null);
            }
            $rows[] = $line;
        }

        if ($this->rows === []) {
            $rows[] = ['No records match the selected filters.'];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $columns = $this->columns();
                $lastColumn = $this->columnLetter(count($columns));
                $headerRow1 = 6;
                $headerRow2 = 7;
                $firstDataRow = 8;
                $lastDataRow = max($firstDataRow, $firstDataRow + count($this->rows) - 1);
                $lastRow = $this->rows === [] ? $firstDataRow : $lastDataRow;

                $sheet->mergeCells("A1:{$lastColumn}1");
                $sheet->mergeCells("A3:{$lastColumn}3");
                $sheet->mergeCells("A4:{$lastColumn}4");

                foreach (['A1', 'A3', 'A4'] as $cell) {
                    $sheet->getStyle($cell)->getFont()->setBold(true);
                    $sheet->getStyle($cell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
                }
                $sheet->getStyle('A3')->getFont()->setSize(14)->setUnderline(true);
                $sheet->getStyle('A4')->getFont()->setSize(12)->setUnderline(true);
                $sheet->getStyle('A1')->getFont()->setSize(11);

                // Location group merge
                $sheet->mergeCells('F6:H6');
                $sheet->getStyle('F6:H6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // Vertical merges for single-row headers.
                $mergeColumns = ['A', 'B', 'C', 'D', 'E', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'];
                $mergeColumns = array_slice($mergeColumns, 0, count($columns));
                foreach ($mergeColumns as $letter) {
                    if (in_array($letter, ['F', 'G', 'H'], true)) {
                        continue;
                    }
                    $sheet->mergeCells("{$letter}{$headerRow1}:{$letter}{$headerRow2}");
                }

                $sheet->getStyle("A{$headerRow1}:{$lastColumn}{$headerRow2}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFF3F6F2'],
                    ],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FF8A948D']],
                    ],
                ]);

                $sheet->getStyle("A{$firstDataRow}:{$lastColumn}{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => 'FFB8C2BB']],
                    ],
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_TOP,
                        'wrapText' => true,
                    ],
                ]);

                $sheet->getRowDimension(6)->setRowHeight(28);
                $sheet->getRowDimension(7)->setRowHeight(22);
                $sheet->freezePane('A8');
                $sheet->setAutoFilter("A{$headerRow1}:{$lastColumn}{$headerRow2}");
                $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
                $sheet->getPageMargins()->setTop(0.4)->setRight(0.3)->setLeft(0.3)->setBottom(0.4);
                $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($headerRow1, $headerRow2);

                // Column widths tuned for Annex A layout.
                $widths = ['A' => 5, 'B' => 24, 'C' => 18, 'D' => 26, 'E' => 12, 'F' => 14, 'G' => 16, 'H' => 12, 'I' => 12, 'J' => 12, 'K' => 12, 'L' => 12, 'M' => 12, 'N' => 14, 'O' => 16, 'P' => 16, 'Q' => 16, 'R' => 24, 'S' => 24];
                foreach ($columns as $index => $column) {
                    $letter = $this->columnLetter($index + 1);
                    if (isset($widths[$letter])) {
                        $sheet->getColumnDimension($letter)->setWidth($widths[$letter])->setAutoSize(false);
                    }
                }

                // Number formats for area/rental columns.
                foreach ($columns as $index => $column) {
                    $letter = $this->columnLetter($index + 1);
                    if ($column['key'] === 'Total Land Area (sq.m.)') {
                        $sheet->getStyle("{$letter}{$firstDataRow}:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                    }
                    if ($column['key'] === 'Annual Rental') {
                        $sheet->getStyle("{$letter}{$firstDataRow}:{$letter}{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
                    }
                }

                // Empty-record row merge.
                if ($this->rows === []) {
                    $sheet->mergeCells("A{$firstDataRow}:{$lastColumn}{$firstDataRow}");
                    $sheet->getStyle("A{$firstDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("A{$firstDataRow}")->getFont()->setItalic(true)->getColor()->setARGB('FF666F69');
                }
            },
        ];
    }

    /**
     * @return list<array{key:string,label:string,group:?string}>
     */
    private function columns(): array
    {
        $columns = [
            ['key' => 'no', 'label' => 'No.', 'group' => null],
            ['key' => 'Application No.', 'label' => "Foreshore/\nMiscellaneous Lease\nApplication No.", 'group' => null],
            ['key' => 'Actual Use', 'label' => 'Actual Use', 'group' => null],
            ['key' => 'Actual Occupant/Lessee/Permitee', 'label' => "Actual Occupant/\nLessee/\nPermitee", 'group' => null],
            ['key' => 'Total Land Area (sq.m.)', 'label' => "Total Land Area\n(sq. m.)", 'group' => null],
            ['key' => 'Barangay', 'label' => 'Barangay', 'group' => 'Location'],
            ['key' => 'Municipality', 'label' => 'Municipality', 'group' => 'Location'],
            ['key' => 'CENRO', 'label' => 'CENRO', 'group' => 'Location'],
        ];

        if (in_array('Source Year', $this->headings, true)) {
            $columns[] = ['key' => 'Source Year', 'label' => "Source\nYear", 'group' => null];
        }

        return array_merge($columns, [
            ['key' => 'Date of Application', 'label' => "Date of Application\nmm-dd-yyyy", 'group' => null],
            ['key' => 'Date Received by PENRO', 'label' => "Date Received by PENRO\nmm-dd-yyyy", 'group' => null],
            ['key' => 'Date Released from PENRO', 'label' => "Date Released from PENRO\nmm-dd-yyyy", 'group' => null],
            ['key' => 'Date Received by RO', 'label' => "Date Received by RO\nmm-dd-yyyy", 'group' => null],
            ['key' => 'Date Approved Appraisal', 'label' => "Date Approved Appraisal\nmm-dd-yyyy", 'group' => null],
            ['key' => 'Approved Provisional Permit', 'label' => "Approved\nProvisional Permit", 'group' => null],
            ['key' => 'Provisional Permit No.', 'label' => "Provisional\nPermit No.", 'group' => null],
            ['key' => 'Annual Rental', 'label' => 'Annual Rental', 'group' => null],
            ['key' => 'Remarks', 'label' => 'Remarks', 'group' => null],
        ]);
    }

    private function value(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '' || $trimmed === '—' || $trimmed === '—') {
                return null;
            }

            if (preg_match('/^PHP\s+/i', $trimmed) === 1) {
                return (float) str_replace([',', 'PHP', ' '], '', $trimmed);
            }

            if (preg_match('/^\d{1,3}(,\d{3})*\.\d+$/', $trimmed) === 1 || preg_match('/^\d+\.\d+$/', $trimmed) === 1) {
                // keep land area/rental numeric when it looks numeric
                return (float) str_replace(',', '', $trimmed);
            }

            return $trimmed;
        }

        return $value;
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }
}
