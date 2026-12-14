<?php

use App\Models\Application;
use App\Models\ApplicationRemark;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Support\Foreshore\AppraisalImportService;
use Database\Seeders\ApplicationStatusSeeder;
use Tests\Support\WorkbookFixture;

beforeEach(function () {
    $this->seed(ApplicationStatusSeeder::class);

    $this->workbook = tempnam(sys_get_temp_dir(), 'penro-workbook');

    WorkbookFixture::create($this->workbook, [
        'CY 2022' => WorkbookFixture::appraisalSheet(2022, []),
        'CY 2024' => WorkbookFixture::appraisalSheet(2024, [
            [
                'application_number' => 'FLA No. 100001-01',
                'actual_use' => 'Beach Resort',
                'actual_occupant' => 'Juan Dela Cruz',
                'total_land_area' => 100.5,
                'barangay' => 'Barangay One',
                'municipality' => 'LILOAN',
                'cenro' => 'MAASIN',
                'date_of_application' => '01/15/2024',
                'date_received_by_penro' => '02/01/2024',
                'date_received_by_ro' => '02/10/2024',
                'date_approved_appraisal' => '03/01/2024',
                'approved_provisional_permit' => '03/15/2024',
                'provisional_permit_number' => 'R8-001-2024',
                'annual_rental' => 5000,
                'remarks' => 'For review',
            ],
            [
                'application_number' => 'FLA No. 100002-01',
                'actual_use' => 'Docking',
                'actual_occupant' => 'Maria Santos',
                'total_land_area' => 50,
                'barangay' => 'Barangay Two',
                'municipality' => 'SOGOD',
                'cenro' => 'SAN JUAN',
                'date_of_application' => '01/20/2024',
                'date_received_by_penro' => '02/05/2024',
            ],
            [
                'application_number' => 'FLA No. 100003-01',
                'actual_use' => 'Bathing',
                'actual_occupant' => 'Pedro Penduko',
                'total_land_area' => 25,
                'barangay' => 'Barangay Three',
                'municipality' => 'LILOAN',
                'cenro' => 'CM',
                'date_of_application' => 45292,
            ],
        ]),
        'CY 2025' => WorkbookFixture::appraisalSheet(2025, [
            [
                'application_number' => 'FLA No. 100004-01',
                'actual_use' => 'Commercial',
                'actual_occupant' => 'Rosa Lim',
                'total_land_area' => 75,
                'barangay' => 'Barangay Four',
                'municipality' => 'LIMASAWA',
                'cenro' => 'MAASIN',
                'date_of_application' => '03/01/2025',
                'date_received_by_penro' => '03/20/2025',
                'date_received_by_ro' => '07/22/2025',
            ],
            [
                'application_number' => 'FLA No. 100001-01',
                'actual_use' => 'Commercial',
                'actual_occupant' => 'Another Person',
                'total_land_area' => 10,
                'barangay' => 'Barangay Five',
                'municipality' => 'PADRE BURGOS',
                'cenro' => 'CM',
                'date_of_application' => '04/01/2025',
            ],
            [
                'application_number' => 'FLA No. 100005-01',
                'actual_use' => 'Bathing',
                'actual_occupant' => 'Permit Holder',
                'total_land_area' => 20,
                'barangay' => 'Barangay Six',
                'municipality' => 'LIBAGON',
                'cenro' => 'CM',
                'approved_provisional_permit' => '10/13/2025',
            ],
        ]),
        'CY 2026' => WorkbookFixture::appraisalSheet(2026, [
            [
                'application_number' => 'FLA No. 100006-01',
                'actual_use' => 'Fish Landing',
                'actual_occupant' => 'LGU Tomas Oppus',
                'total_land_area' => 329,
                'barangay' => 'Bogo',
                'municipality' => 'TOMAS OPPUS',
                'cenro' => 'CSJ',
                'date_of_application' => '08-25-2026',
                'date_received_by_penro' => '10-11-2026',
                'date_released_by_penro' => '11-16-2026',
            ],
            [
                'application_number' => 'FLA No. 100007-01',
                'actual_use' => 'Rest & Commercial',
                'actual_occupant' => 'Jessica Pano',
                'total_land_area' => 350,
                'barangay' => 'San Antonio',
                'municipality' => 'TOMAS OPPUS',
                'cenro' => 'CM',
                'date_of_application' => 46306,
                'date_received_by_penro' => '07-28-2026',
                'date_released_by_penro' => '07-29-2026',
                'date_received_by_ro' => '08-03-2026',
                'date_approved_appraisal' => '09-30-2026',
                'annual_rental' => 31998.98,
            ],
        ]),
    ]);
});

afterEach(function () {
    if (isset($this->workbook) && is_file($this->workbook)) {
        unlink($this->workbook);
    }
});

it('reports the plan without writing records during a dry run', function () {
    $this->artisan('foreshore:import', ['--path' => [$this->workbook], '--dry-run' => true])
        ->expectsOutputToContain('CY 2022')
        ->expectsOutputToContain('Rows read')
        ->expectsOutputToContain('Applications after deduplication')
        ->expectsOutputToContain('Application numbers reused across years')
        ->expectsOutputToContain('Dry run complete. No records were written.')
        ->assertSuccessful();

    expect(Application::count())->toBe(0)
        ->and(Municipality::count())->toBe(0)
        ->and(Barangay::count())->toBe(0)
        ->and(Cenro::count())->toBe(0)
        ->and(ApplicationStatusLog::count())->toBe(0);
});

it('imports applications, lookups, status logs, and remarks', function () {
    $this->artisan('foreshore:import', ['--path' => [$this->workbook]])
        ->expectsOutputToContain('Import complete')
        ->assertSuccessful();

    expect(Application::count())->toBe(8)
        ->and(ApplicationStatusLog::count())->toBe(8)
        ->and(Municipality::count())->toBe(6)
        ->and(Barangay::count())->toBe(8)
        ->and(Cenro::count())->toBe(2);

    $application = Application::query()
        ->where('application_number', 'FLA No. 100001-01')
        ->where('source_year', 2024)
        ->sole();

    expect($application->application_type)->toBe('FLA')
        ->and($application->actual_occupant)->toBe('Juan Dela Cruz')
        ->and($application->total_land_area)->toBe('100.50')
        ->and($application->annual_rental)->toBe('5000.00')
        ->and($application->municipality?->name)->toBe('Liloan')
        ->and($application->barangay?->name)->toBe('Barangay One')
        ->and($application->cenro?->name)->toBe('CENRO Maasin')
        ->and($application->date_of_application?->toDateString())->toBe('2024-01-15')
        ->and($application->date_approved_appraisal?->toDateString())->toBe('2024-03-01')
        ->and($application->approved_provisional_permit)->toBe('2024-03-15')
        ->and($application->provisional_permit_number)->toBe('R8-001-2024')
        ->and($application->remarks)->toBe('For review')
        ->and($application->source_sheet)->toBe('CY 2024')
        ->and($application->source_row)->toBe(8)
        ->and($application->statusLogs()->count())->toBe(1)
        ->and(ApplicationRemark::query()->whereBelongsTo($application)->count())->toBe(1);
});

it('derives statuses from the furthest recorded stage', function () {
    $this->artisan('foreshore:import', ['--path' => [$this->workbook]])->assertSuccessful();

    $statusOf = fn (string $number, int $year): string => Application::query()
        ->where('application_number', $number)
        ->where('source_year', $year)
        ->sole()
        ->applicationStatus
        ->name;

    expect($statusOf('FLA No. 100001-01', 2024))->toBe('Approved Appraisal')
        ->and($statusOf('FLA No. 100002-01', 2024))->toBe('Received by PENRO')
        ->and($statusOf('FLA No. 100003-01', 2024))->toBe('Pending')
        ->and($statusOf('FLA No. 100004-01', 2025))->toBe('Received by RO')
        ->and($statusOf('FLA No. 100005-01', 2025))->toBe('Approved Appraisal')
        ->and($statusOf('FLA No. 100006-01', 2026))->toBe('Released from PENRO')
        ->and($statusOf('FLA No. 100007-01', 2026))->toBe('Approved Appraisal');

    expect(ApplicationStatus::query()->where('name', 'Approved Appraisal')->sole()->applications()->count())->toBe(3)
        ->and(ApplicationStatus::query()->where('name', 'Pending')->sole()->applications()->count())->toBe(2);
});

it('parses both Excel serial dates and text dates', function () {
    $this->artisan('foreshore:import', ['--path' => [$this->workbook]])->assertSuccessful();

    $serial2024 = Application::query()->where('application_number', 'FLA No. 100003-01')->sole();
    $serial2026 = Application::query()->where('application_number', 'FLA No. 100007-01')->sole();

    expect($serial2024->date_of_application?->toDateString())->toBe('2024-01-01')
        ->and($serial2026->date_of_application?->toDateString())->toBe('2026-10-11')
        ->and($serial2026->date_released_by_penro?->toDateString())->toBe('2026-07-29');
});

it('keeps a reused application number as a separate record per year', function () {
    $this->artisan('foreshore:import', ['--path' => [$this->workbook]])
        ->expectsOutputToContain('Application numbers reused across years')
        ->assertSuccessful();

    $applications = Application::query()
        ->where('application_number', 'FLA No. 100001-01')
        ->orderBy('source_year')
        ->get();

    expect($applications)->toHaveCount(2)
        ->and($applications[0]->source_year)->toBe(2024)
        ->and($applications[0]->actual_occupant)->toBe('Juan Dela Cruz')
        ->and($applications[1]->source_year)->toBe(2025)
        ->and($applications[1]->actual_occupant)->toBe('Another Person');
});

it('is idempotent and skips records that were already imported', function () {
    $this->artisan('foreshore:import', ['--path' => [$this->workbook]])->assertSuccessful();

    $this->artisan('foreshore:import', ['--path' => [$this->workbook]])
        ->expectsOutputToContain('Applications skipped (already imported)')
        ->assertSuccessful();

    expect(Application::count())->toBe(8)
        ->and(ApplicationStatusLog::count())->toBe(8)
        ->and(ApplicationRemark::count())->toBe(1);
});

it('merges duplicate application rows within the same year without inventing values', function () {
    $path = tempnam(sys_get_temp_dir(), 'penro-merge');

    WorkbookFixture::create($path, [
        'CY 2024' => WorkbookFixture::appraisalSheet(2024, [
            [
                'application_number' => 'FLA No. 200001-01',
                'total_land_area' => 231,
                'barangay' => 'Mohon',
                'municipality' => 'MACROHON',
                'cenro' => 'MAASIN',
                'date_of_application' => '05/16/2024',
                'approved_provisional_permit' => '11/29/2024',
                'annual_rental' => 17107.8,
            ],
            [
                'application_number' => 'FLA No. 200001-01',
                'actual_use' => 'Commercial Beach Resort',
                'actual_occupant' => 'Teresita A. Lumen',
                'total_land_area' => 231,
                'barangay' => 'Mohon',
                'municipality' => 'MACROHON',
                'cenro' => 'MAASIN',
                'date_of_application' => '05/16/2024',
                'date_approved_appraisal' => '07/09/2024',
                'annual_rental' => 17107.8,
            ],
        ]),
    ]);

    try {
        $this->artisan('foreshore:import', ['--path' => [$path]])
            ->expectsOutputToContain('Merged duplicate rows within a year')
            ->assertSuccessful();

        $application = Application::query()->where('application_number', 'FLA No. 200001-01')->sole();

        expect($application->actual_occupant)->toBe('Teresita A. Lumen')
            ->and($application->actual_use)->toBe('Commercial Beach Resort')
            ->and($application->approved_provisional_permit)->toBe('2024-11-29')
            ->and($application->date_approved_appraisal?->toDateString())->toBe('2024-07-09')
            ->and($application->source_row)->toBe(8)
            ->and(ApplicationRemark::query()->whereBelongsTo($application)->pluck('body')->all())
            ->toContain('Consolidated from worksheet rows 8 and 9.');
    } finally {
        unlink($path);
    }
});

it('fails clearly when the workbook is missing', function () {
    $this->artisan('foreshore:import', ['--path' => ['C:\\missing\\workbook.xlsx']])
        ->expectsOutputToContain('Workbook not found')
        ->assertFailed();
});

it('normalises location names and maps CENRO codes', function () {
    $service = app(AppraisalImportService::class);

    expect($service->titleCase('STO. NIÑO'))->toBe('Sto. Niño')
        ->and($service->titleCase('ZONE III'))->toBe('Zone III')
        ->and($service->titleCase('LOWER VILLA JACINTA'))->toBe('Lower Villa Jacinta')
        ->and($service->municipalityName('MAASIN'))->toBe('Maasin City')
        ->and($service->cenroName('CM'))->toBe(['name' => 'CENRO Maasin', 'code' => 'CM'])
        ->and($service->cenroName('MAASIN'))->toBe(['name' => 'CENRO Maasin', 'code' => 'CM'])
        ->and($service->cenroName('SAN JUAN'))->toBe(['name' => 'CENRO San Juan', 'code' => 'CSJ'])
        ->and($service->cenroName('CSJ'))->toBe(['name' => 'CENRO San Juan', 'code' => 'CSJ']);
});
