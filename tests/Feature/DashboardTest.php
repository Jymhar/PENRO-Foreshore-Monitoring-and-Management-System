<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\ApplicationStatusSeeder;

beforeEach(function () {
    $this->seed(ApplicationStatusSeeder::class);
    $this->administrator = User::factory()->create(['name' => 'Maria Santos']);
});

it('renders the dashboard shell for the administrator', function () {
    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Workspace overview')
        ->assertSee('Maria')
        ->assertSee('Sign out')
        ->assertSee('The register is empty')
        ->assertSee('No sample or placeholder records are generated');
});

it('shows register totals from the database instead of hardcoded values', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $completed = ApplicationStatus::query()->where('name', 'Completed')->sole();

    $municipality = Municipality::factory()->create();

    Application::factory()->create([
        'application_status_id' => $pending->id,
        'municipality_id' => $municipality->id,
        'total_land_area' => 100.50,
        'annual_rental' => 1000.00,
        'date_of_application' => '2026-01-15',
    ]);

    Application::factory()->withoutRental()->create([
        'application_status_id' => $completed->id,
        'total_land_area' => null,
        'date_of_application' => null,
    ]);

    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Applications on record', '2'])
        ->assertSeeInOrder(['Total land area', '100.50'])
        ->assertSee('m²')
        ->assertSeeInOrder(['Total annual rental', '₱1,000.00'])
        ->assertSeeInOrder(['Records with missing data', '1'])
        ->assertSee('From 1 record')
        ->assertSee('Status distribution')
        ->assertSee('1 record needs attention.')
        ->assertDontSee('The register is empty');
});

it('lists every workflow status in the distribution, including empty ones', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();

    Application::factory()->create(['application_status_id' => $pending->id]);

    $response = $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Status distribution');

    foreach (ApplicationStatus::query()->pluck('name') as $statusName) {
        $response->assertSee($statusName);
    }
});

it('counts incomplete records per field without treating blanks as zero', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $municipality = Municipality::factory()->create();

    Application::factory()->create([
        'application_status_id' => $pending->id,
        'municipality_id' => $municipality->id,
        'total_land_area' => 250.00,
        'annual_rental' => 5000.00,
        'date_of_application' => '2026-02-01',
    ]);

    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('All records have area, rental, location, and a date')
        ->assertSee('Data completeness')
        ->assertSee('Complete');
});

it('shows the latest status changes with their application number', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $received = ApplicationStatus::query()->where('name', 'Received by PENRO')->sole();

    $application = Application::factory()->create([
        'application_number' => 'FLA No. 2026-000123',
        'application_status_id' => $received->id,
    ]);

    ApplicationStatusLog::factory()->create([
        'application_id' => $application->id,
        'from_status_id' => $pending->id,
        'to_status_id' => $received->id,
        'changed_by' => $this->administrator->id,
        'changed_at' => now(),
    ]);

    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Recent status changes')
        ->assertSee('FLA No. 2026-000123')
        ->assertSee('Received by PENRO')
        ->assertSee('Maria Santos');
});

it('excludes soft-deleted applications from dashboard totals', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();

    Application::factory()->create(['application_status_id' => $pending->id]);
    Application::factory()->create(['application_status_id' => $pending->id])->delete();

    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Applications on record', '1'])
        ->assertSee('1 record needs attention.');
});

it('reports incomplete readiness when reference data is missing', function () {
    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('No municipality, barangay, or CENRO records have been added yet.')
        ->assertSee('No foreshore applications have been recorded yet.');
});
