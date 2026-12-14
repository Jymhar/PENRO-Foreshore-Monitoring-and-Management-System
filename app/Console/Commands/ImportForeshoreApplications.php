<?php

namespace App\Console\Commands;

use App\Support\Foreshore\AppraisalImportPlan;
use App\Support\Foreshore\AppraisalImportResult;
use App\Support\Foreshore\AppraisalImportService;
use App\Support\Foreshore\AppraisalSheetReader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('foreshore:import
    {--path=* : One or more XLSX workbook paths}
    {--dry-run : Report the import plan without writing to the database}')]
#[Description('Import foreshore appraisal records from the source workbook')]
class ImportForeshoreApplications extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AppraisalSheetReader $reader, AppraisalImportService $service): int
    {
        $paths = array_values(array_filter(
            (array) $this->option('path'),
            fn (mixed $path): bool => is_string($path) && trim($path) !== '',
        ));

        if ($paths === []) {
            $this->components->error('Provide at least one workbook with --path="C:\path\to\workbook.xlsx".');

            return self::FAILURE;
        }

        $rows = [];
        $warnings = [];
        $sheets = [];

        foreach ($paths as $path) {
            if (! is_file($path)) {
                $this->components->error("Workbook not found: {$path}");

                return self::FAILURE;
            }

            $result = $reader->read($path);
            $rows = [...$rows, ...$result['rows']];
            $warnings = [...$warnings, ...$result['warnings']];

            foreach ($result['sheets'] as $sheet => $count) {
                $sheets[$sheet] = ($sheets[$sheet] ?? 0) + $count;
            }
        }

        $plan = $service->plan($rows, $warnings);

        $this->components->info('PENRO Foreshore — appraisal workbook '.($this->option('dry-run') ? 'dry run' : 'import'));
        $this->newLine();
        $this->components->twoColumnDetail('Source', implode(', ', array_map(
            fn (string $path): string => basename(str_replace('\\', '/', $path)),
            $paths,
        )));
        $this->newLine();
        $this->renderSheets($sheets);
        $this->renderPlan($plan);
        $this->renderWarnings($plan);

        if ($this->option('dry-run')) {
            $this->components->info('Dry run complete. No records were written.');

            return self::SUCCESS;
        }

        try {
            $result = $service->import($plan);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());
            $this->components->warn('The transaction was rolled back. No records were written.');

            return self::FAILURE;
        }

        $this->renderResult($result);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $sheets
     */
    private function renderSheets(array $sheets): void
    {
        $this->components->twoColumnDetail('Sheets read', (string) count($sheets));

        $rows = [];

        foreach ($sheets as $sheet => $count) {
            $rows[] = [$sheet, (string) $count];
        }

        $this->table(['Sheet', 'Rows'], $rows);
        $this->newLine();
    }

    private function renderPlan(AppraisalImportPlan $plan): void
    {
        $this->components->twoColumnDetail('Rows read', (string) $plan->rawCount);
        $this->components->twoColumnDetail('Applications after deduplication', (string) count($plan->applications));
        $this->components->twoColumnDetail('Merged duplicate rows', (string) count($plan->merged));
        $this->components->twoColumnDetail('Application numbers reused across years', (string) count($plan->reused));
        $this->newLine();

        if ($plan->statuses !== []) {
            $this->line('<fg=green>Derived status distribution</>');

            $rows = [];

            foreach ($plan->statuses as $status => $count) {
                $rows[] = [$status, (string) $count];
            }

            $this->table(['Status', 'Applications'], $rows);
            $this->newLine();
        }

        $this->line('<fg=green>Lookup data</>');
        $this->components->twoColumnDetail('Municipalities', (string) count($plan->municipalities));
        $this->components->twoColumnDetail('Barangays', (string) count($plan->barangays));
        $this->components->twoColumnDetail('CENROs', (string) count($plan->cenros));
        $this->newLine();

        $this->line('<fg=green>Data completeness</>');
        $this->components->twoColumnDetail('Missing land area', (string) $plan->missing['area']);
        $this->components->twoColumnDetail('Missing annual rental', (string) $plan->missing['rental']);
        $this->components->twoColumnDetail('Missing municipality', (string) $plan->missing['municipality']);
        $this->components->twoColumnDetail('Missing date of application', (string) $plan->missing['application_date']);
        $this->components->twoColumnDetail('Records with any of the above', (string) $plan->missing['total']);
        $this->newLine();

        if ($plan->merged !== []) {
            $this->line('<fg=yellow>Merged duplicate rows within a year</>');

            foreach ($plan->merged as $merged) {
                $conflicts = $merged['conflicts'] === [] ? 'no conflicting values' : 'conflicts: '.implode(', ', $merged['conflicts']);
                $this->line("  {$merged['sheet']} {$merged['number']}: rows ".implode(' and ', $merged['rows'])." ({$conflicts})");
            }

            $this->newLine();
        }

        if ($plan->reused !== []) {
            $this->line('<fg=yellow>Application numbers reused across years (kept as separate records)</>');

            foreach ($plan->reused as $reused) {
                $this->line("  {$reused['number']}: ".implode(', ', array_map(fn (int $year): string => "CY {$year}", $reused['years'])));
            }

            $this->newLine();
        }

        if ($plan->returnRemarks !== []) {
            $this->line('<fg=yellow>Return-related remarks (status is derived from dates; review manually)</>');

            foreach ($plan->returnRemarks as $remark) {
                $this->line("  {$remark['sheet']} row {$remark['row']} ({$remark['number']}): {$remark['remark']}");
            }

            $this->newLine();
        }
    }

    private function renderWarnings(AppraisalImportPlan $plan): void
    {
        $warnings = [...$plan->warnings, ...$plan->chronology];

        if ($warnings === []) {
            return;
        }

        $this->line('<fg=yellow>Warnings</>');

        foreach ($warnings as $warning) {
            $this->line("  - {$warning}");
        }

        $this->newLine();
    }

    private function renderResult(AppraisalImportResult $result): void
    {
        $this->line('<fg=green>Import complete</>');
        $this->components->twoColumnDetail('Applications created', (string) $result->created);
        $this->components->twoColumnDetail('Applications skipped (already imported)', (string) $result->skipped);
        $this->components->twoColumnDetail('Initial status logs', (string) $result->statusLogs);
        $this->components->twoColumnDetail('Remarks preserved', (string) $result->remarks);
        $this->components->twoColumnDetail('Municipalities available', (string) $result->municipalities);
        $this->components->twoColumnDetail('Barangays available', (string) $result->barangays);
        $this->components->twoColumnDetail('CENROs available', (string) $result->cenros);
        $this->newLine();
    }
}
