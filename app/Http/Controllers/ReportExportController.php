<?php

namespace App\Http\Controllers;

use App\Exports\AppraisalReportExport;
use App\Exports\ReportExport;
use App\Models\ActivityLog;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Services\Reports\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportExportController extends Controller
{
    public function excel(Request $request, ReportService $service): BinaryFileResponse
    {
        [$tab, $filters, $report] = $this->report($request, $service);
        $splitByYear = $this->splitByYear($request, $tab);
        $this->logExport($request, $tab, $filters, 'excel', $splitByYear);

        $filename = $this->filename($tab, 'xlsx');

        if ($tab === 'appraisal') {
            $report = $service->buildAppraisal($filters, $splitByYear);

            return Excel::download(new AppraisalReportExport($report['sheets']), $filename);
        }

        return Excel::download(new ReportExport($report['label'], $report['headings'], $report['rows']), $filename);
    }

    public function pdf(Request $request, ReportService $service): Response
    {
        [$tab, $filters, $report] = $this->report($request, $service);
        $splitByYear = $this->splitByYear($request, $tab);
        $this->logExport($request, $tab, $filters, 'pdf', $splitByYear);

        $view = 'reports.pdf';
        $data = [
            'report' => $report,
            'filters' => $this->filterLabels($filters, $tab, $splitByYear),
            'generatedAt' => now(),
            'generatedBy' => $request->user()?->name,
            'splitByYear' => $splitByYear,
        ];

        if ($tab === 'appraisal') {
            $data['report'] = $service->buildAppraisal($filters, $splitByYear);
            $view = 'reports.appraisal-pdf';
        }

        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'landscape');

        return $pdf->download($this->filename($tab, 'pdf'));
    }

    public function print(Request $request, ReportService $service)
    {
        [$tab, $filters, $report] = $this->report($request, $service);
        $splitByYear = $this->splitByYear($request, $tab);
        $this->logExport($request, $tab, $filters, 'print', $splitByYear);

        $view = 'reports.print';
        $data = [
            'report' => $report,
            'filters' => $this->filterLabels($filters, $tab, $splitByYear),
            'generatedAt' => now(),
            'generatedBy' => $request->user()?->name,
            'splitByYear' => $splitByYear,
        ];

        if ($tab === 'appraisal') {
            $data['report'] = $service->buildAppraisal($filters, $splitByYear);
            $view = 'reports.appraisal-print';
        }

        return view($view, $data);
    }

    /**
     * @return array{0:string,1:array<string,mixed>,2:array<string,mixed>}
     */
    private function report(Request $request, ReportService $service): array
    {
        $tab = (string) $request->query('report', 'master-list');
        $filters = $service->normalizeFilters([
            'status' => $request->query('status', ''),
            'municipality' => $request->query('municipality', ''),
            'cenro' => $request->query('cenro', ''),
            'year' => $request->query('year', ''),
            'date_from' => $request->query('date_from', ''),
            'date_to' => $request->query('date_to', ''),
            'missing_only' => $request->boolean('missing_only'),
        ]);

        return [$tab, $filters, $service->build($tab, $filters)];
    }

    private function splitByYear(Request $request, string $tab): bool
    {
        if ($tab !== 'appraisal') {
            return false;
        }

        return filter_var($request->query('split', '1'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private function filterLabels(array $filters, ?string $tab = null, ?bool $splitByYear = null): array
    {
        $labels = [];

        if (($filters['status'] ?? '') !== '') {
            $name = ApplicationStatus::query()->whereKey((int) $filters['status'])->value('name');
            $labels[] = 'Status: '.($name ?: 'Selected');
        }

        if (($filters['municipality'] ?? '') !== '') {
            $name = Municipality::query()->whereKey((int) $filters['municipality'])->value('name');
            $labels[] = 'Municipality: '.($name ?: 'Selected');
        }

        if (($filters['cenro'] ?? '') !== '') {
            $name = Cenro::query()->whereKey((int) $filters['cenro'])->value('name');
            $labels[] = 'CENRO: '.($name ?: 'Selected');
        }

        if (($filters['year'] ?? '') !== '') {
            $labels[] = 'Year: '.$filters['year'];
        }

        if (($filters['date_from'] ?? '') !== '' || ($filters['date_to'] ?? '') !== '') {
            $from = $filters['date_from'] !== '' ? Carbon::parse($filters['date_from'])->format('M j, Y') : '—';
            $to = $filters['date_to'] !== '' ? Carbon::parse($filters['date_to'])->format('M j, Y') : '—';
            $labels[] = 'Date applied: '.$from.' to '.$to;
        }

        if (($filters['missing_only'] ?? false) === true) {
            $labels[] = 'Incomplete records only';
        }

        if ($tab === 'appraisal' && $splitByYear !== null) {
            $labels[] = $splitByYear ? 'Separate sheets per CY' : 'Single combined sheet';
        }

        if ($labels === []) {
            $labels[] = 'No filters applied';
        }

        return $labels;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function logExport(Request $request, string $tab, array $filters, string $format, bool $splitByYear = false): void
    {
        $summary = implode('; ', $this->filterLabels($filters, $tab, $tab === 'appraisal' ? $splitByYear : null));

        ActivityLog::query()->create([
            'user_id' => $request->user()?->id,
            'action' => 'report.exported',
            'subject_type' => null,
            'subject_id' => null,
            'description' => sprintf('Exported %s report as %s. Filters: %s', $tab, $format, $summary),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    private function filename(string $tab, string $extension): string
    {
        $safeTab = preg_replace('/[^a-z0-9\-]+/', '-', strtolower($tab)) ?: 'report';

        return $safeTab.'-report-'.now()->format('Ymd-His').'.'.$extension;
    }
}
