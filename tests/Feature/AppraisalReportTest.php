<?php

use App\Exports\AppraisalReportExport;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Reports\ReportService;
use Livewire\Livewire;

test('appraisal excel export uses annex a workbook layout and split sheets by default', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Padre Burgos', 'is_active' => true]);
    $cenro = Cenro::query()->create(['name' => 'CENRO Maasin', 'code' => 'CM', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2025-0001',
        'application_type' => 'FLA',
        'actual_use' => 'Beach Resort',
        'actual_occupant' => 'Juan Dela Cruz',
        'municipality_id' => $municipality->id,
        'cenro_id' => $cenro->id,
        'application_status_id' => $status->id,
        'total_land_area' => 123.45,
        'date_of_application' => '2025-01-10',
        'date_received_by_penro' => '2025-01-11',
        'date_released_by_penro' => '2025-01-12',
        'date_received_by_ro' => '2025-01-13',
        'date_approved_appraisal' => '2025-01-14',
        'approved_provisional_permit' => '2025-02-01',
        'provisional_permit_number' => 'R8-001-2025',
        'annual_rental' => 1500,
        'remarks' => 'Sample remark',
        'source_year' => 2025,
    ]);

    Application::query()->create([
        'application_number' => 'FLA-2026-0002',
        'application_type' => 'FLA',
        'actual_use' => 'Commercial',
        'actual_occupant' => 'Ana Santos',
        'municipality_id' => $municipality->id,
        'cenro_id' => $cenro->id,
        'application_status_id' => $status->id,
        'total_land_area' => 50,
        'date_of_application' => '2026-02-10',
        'annual_rental' => null,
        'source_year' => 2026,
    ]);

    $service = app(ReportService::class);
    $report = $service->buildAppraisal($service->normalizeFilters([]), true);
    $export = new AppraisalReportExport($report['sheets']);
    $sheets = $export->sheets();

    expect($sheets)->toHaveCount(2)
        ->and($sheets[0]->title())->toBe('CY 2025')
        ->and($sheets[1]->title())->toBe('CY 2026');

    $rows = $sheets[0]->array();
    $dataRow = $rows[7];

    expect($rows[0][0])->toBe('Annex A')
        ->and($rows[2][0])->toBe('Report on the Approved Appraisal of Foreshore Areas')
        ->and($rows[3][0])->toBe('CY 2025')
        ->and($rows[5][0])->toBe('No.')
        ->and($rows[5][5])->toBe('Location')
        ->and($rows[6][5])->toBe('Barangay')
        ->and($dataRow[1])->toBe('FLA-2025-0001')
        ->and($dataRow)->toContain(1500.0)
        ->and($dataRow)->toContain('Sample remark');

    $this->actingAs($user)
        ->get(route('reports.export.excel', ['report' => 'appraisal']))
        ->assertOk()
        ->assertDownload();

    $log = ActivityLog::query()->where('action', 'report.exported')->latest('id')->first();
    expect($log?->description)->toContain('appraisal')
        ->toContain('Separate sheets per CY');
});

test('appraisal excel export can combine into one sheet when split is disabled', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Padre Burgos', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2025-0099',
        'actual_occupant' => 'A',
        'municipality_id' => $municipality->id,
        'application_status_id' => $status->id,
        'source_year' => 2025,
    ]);
    Application::query()->create([
        'application_number' => 'FLA-2026-0099',
        'actual_occupant' => 'B',
        'municipality_id' => $municipality->id,
        'application_status_id' => $status->id,
        'source_year' => 2026,
    ]);

    $service = app(ReportService::class);
    $report = $service->buildAppraisal($service->normalizeFilters([]), false);

    expect($report['sheets'])->toHaveCount(1)
        ->and($report['sheets'][0]['title'])->toBe('Appraisal')
        ->and($report['sheets'][0]['headings'])->toContain('Source Year');

    $this->actingAs($user)
        ->get(route('reports.export.excel', ['report' => 'appraisal', 'split' => '0']))
        ->assertOk()
        ->assertDownload();

    $log = ActivityLog::query()->where('action', 'report.exported')->latest('id')->first();
    expect($log?->description)->toContain('Single combined sheet');
});

test('appraisal print view renders annex a layout and split option', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Macrohon', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2026-7777',
        'actual_occupant' => 'Print User',
        'actual_use' => 'Residential',
        'municipality_id' => $municipality->id,
        'application_status_id' => $status->id,
        'source_year' => 2026,
        'date_of_application' => '2026-01-02',
    ]);

    $this->actingAs($user)
        ->get(route('reports.export.print', ['report' => 'appraisal', 'split' => '1']))
        ->assertOk()
        ->assertSee('Annex A')
        ->assertSee('Report on the Approved Appraisal of Foreshore Areas')
        ->assertSee('CY 2026')
        ->assertSee('FLA-2026-7777');

    $this->actingAs($user);

    Livewire::test('pages::reports.index')
        ->set('report', 'appraisal')
        ->assertSee('Separate sheets per CY');
});

test('appraisal report screen hides provisional permit number and keeps occupant as the sticky second column', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Macrohon', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2026-8888',
        'actual_occupant' => 'Sticky User',
        'actual_use' => 'Residential',
        'municipality_id' => $municipality->id,
        'application_status_id' => $status->id,
        'provisional_permit_number' => 'R8-999-2026',
        'source_year' => 2026,
    ]);

    $this->actingAs($user);

    Livewire::withQueryParams(['report' => 'appraisal'])
        ->test('pages::reports.index')
        ->assertSeeInOrder(['Application No.', 'Actual Occupant/Lessee/Permitee', 'Actual Use'])
        ->assertSee('FLA-2026-8888')
        ->assertSee('Sticky User')
        ->assertDontSee('Provisional Permit No.')
        ->assertSee('data-report-sticky="1"', false)
        ->assertSee('left:var(--report-col-1-width,11rem);', false);
});
