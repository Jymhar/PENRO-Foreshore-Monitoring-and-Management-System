<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

final class AppraisalReportExport implements Export, WithMultipleSheets
{
    /**
     * @param  list<array{title:string,year_label:string,source_year:?int,headings:list<string>,rows:list<array<string,mixed>>}>  $sheets
     */
    public function __construct(private readonly array $sheets) {}

    /**
     * @return list<AppraisalReportSheet>
     */
    public function sheets(): array
    {
        $sheets = [];

        foreach ($this->sheets as $sheet) {
            $sheets[] = new AppraisalReportSheet(
                title: (string) ($sheet['title'] ?? 'Appraisal'),
                yearLabel: (string) ($sheet['year_label'] ?? 'All Years'),
                headings: $sheet['headings'] ?? [],
                rows: $sheet['rows'] ?? [],
            );
        }

        return $sheets;
    }
}
