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
        'date_received_by_penro' => null,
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
        ->assertSee('Application status distribution')
        ->assertSee('1 record needs attention.')
        ->assertDontSee('The register is empty');
});

it('lists every workflow status in the distribution, including empty ones', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();

    Application::factory()->create(['application_status_id' => $pending->id]);

    $response = $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Application status distribution');

    foreach (ApplicationStatus::query()->pluck('name') as $statusName) {
        $response->assertSee($statusName);
    }
});

it('links status distribution rows to the filtered register', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $completed = ApplicationStatus::query()->where('name', 'Completed')->sole();

    Application::factory()->create(['application_status_id' => $pending->id]);

    $response = $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk();

    $response->assertSee('tab=active&amp;status='.(string) $pending->id, false);
    $response->assertSee('tab=active&amp;status='.(string) $completed->id, false);
    $response->assertSee('View pending applications', false);
});

it('shows no attention items when a record is complete and received', function () {
    $received = ApplicationStatus::query()->where('name', 'Received by PENRO')->sole();
    $municipality = Municipality::factory()->create();

    Application::factory()->create([
        'application_status_id' => $received->id,
        'municipality_id' => $municipality->id,
        'total_land_area' => 250.00,
        'annual_rental' => 5000.00,
        'date_of_application' => '2026-02-01',
        'date_received_by_penro' => '2026-02-05',
    ]);

    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Records with missing data', '0'])
        ->assertSee('No records currently need attention.');
});

it('shows recent application activity with status and occupant', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $received = ApplicationStatus::query()->where('name', 'Received by PENRO')->sole();

    $application = Application::factory()->create([
        'application_number' => 'FLA No. 2026-000123',
        'actual_occupant' => 'Juan Dela Cruz',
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
        ->assertSee('Recent application activity')
        ->assertSee('FLA No. 2026-000123')
        ->assertSee('Juan Dela Cruz')
        ->assertSee('Received by PENRO');
});

it('excludes soft-deleted applications from dashboard totals', function () {
    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();

    Application::factory()->create([
        'application_status_id' => $pending->id,
        'date_received_by_penro' => null,
        'date_of_application' => '2026-01-01',
    ]);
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
