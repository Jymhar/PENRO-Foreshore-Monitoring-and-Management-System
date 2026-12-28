<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\ApplicationStatusSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(ApplicationStatusSeeder::class);

    $this->administrator = User::factory()->create();

    $this->pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $this->completed = ApplicationStatus::query()->where('name', 'Completed')->sole();

    $this->municipality = Municipality::factory()->create(['name' => 'Maasin']);
    $this->barangay = Barangay::factory()->for($this->municipality)->create(['name' => 'Tunga-tunga']);
    $this->cenro = Cenro::factory()->create(['name' => 'CENRO Maasin']);
});

it('renders the create form for the administrator', function () {
    $this->actingAs($this->administrator)
        ->get(route('applications.create'))
        ->assertOk()
        ->assertSee('New application')
        ->assertSee('Application number')
        ->assertSee('Source year')
        ->assertSee('Create application');
});

it('creates an application with an initial status history entry', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 123456-01')
        ->set('applicationType', 'FLA')
        ->set('actualOccupant', 'Juan Dela Cruz')
        ->set('actualUse', 'Commercial Beach Resort')
        ->set('totalLandArea', '120.50')
        ->set('municipalityId', (string) $this->municipality->id)
        ->set('barangayName', $this->barangay->name)
        ->set('cenroId', (string) $this->cenro->id)
        ->set('dateOfApplication', '2026-01-15')
        ->set('annualRental', '5000.00')
        ->set('provisionalPermitNumber', 'R8-028-2026 (PSL)')
        ->set('sourceYear', '2022')
        ->set('applicationStatusId', (string) $this->pending->id)
        ->set('remarks', 'Recorded from the intake form.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $application = Application::query()
        ->where('application_number', 'FLA No. 123456-01')
        ->sole();

    expect($application->application_type)->toBe('FLA')
        ->and($application->actual_occupant)->toBe('Juan Dela Cruz')
        ->and($application->total_land_area)->toBe('120.50')
        ->and($application->municipality_id)->toBe($this->municipality->id)
        ->and($application->barangay_id)->toBe($this->barangay->id)
        ->and($application->cenro_id)->toBe($this->cenro->id)
        ->and($application->date_of_application?->format('Y-m-d'))->toBe('2026-01-15')
        ->and($application->annual_rental)->toBe('5000.00')
        ->and($application->provisional_permit_number)->toBe('R8-028-2026 (PSL)')
        ->and($application->source_year)->toBe(2022)
        ->and($application->remarks)->toBe('Recorded from the intake form.')
        ->and($application->application_status_id)->toBe($this->pending->id)
        ->and($application->version)->toBe(1);

    $this->assertDatabaseHas('application_status_logs', [
        'application_id' => $application->id,
        'from_status_id' => null,
        'to_status_id' => $this->pending->id,
        'changed_by' => $this->administrator->id,
    ]);

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.created',
        'subject_type' => Application::class,
        'subject_id' => $application->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('computes annual rental from land area, market zonal value, and total improvement value', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 555555-01')
        ->set('sourceYear', '2026')
        ->set('totalLandArea', '100')
        ->set('marketZonalValue', '500')
        ->set('improvementValue', '20000')
        ->assertSet('annualRental', '1700.00')
        ->call('save')
        ->assertHasNoErrors();

    $application = Application::query()->where('application_number', 'FLA No. 555555-01')->sole();

    expect($application->market_zonal_value)->toBe('500.00')
        ->and($application->improvement_value)->toBe('20000.00')
        ->and($application->annual_rental)->toBe('1700.00');
});

it('allows a manual annual rental override and still stores appraisal inputs', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 555555-02')
        ->set('sourceYear', '2026')
        ->set('totalLandArea', '100')
        ->set('marketZonalValue', '500')
        ->set('improvementValue', '20000')
        ->set('annualRental', '1800.00')
        ->call('save')
        ->assertHasNoErrors();

    $application = Application::query()->where('application_number', 'FLA No. 555555-02')->sole();

    expect($application->market_zonal_value)->toBe('500.00')
        ->and($application->improvement_value)->toBe('20000.00')
        ->and($application->annual_rental)->toBe('1800.00');
});

it('validates the required application number and status', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationStatusId', '')
        ->call('save')
        ->assertHasErrors(['applicationNumber', 'applicationStatusId', 'sourceYear']);

    expect(Application::query()->count())->toBe(0);
});

it('rejects numeric fields that are not numbers', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 123456-01')
        ->set('sourceYear', '2026')
        ->set('totalLandArea', 'one hundred')
        ->set('marketZonalValue', 'bad')
        ->set('improvementValue', 'bad')
        ->set('annualRental', 'free')
        ->call('save')
        ->assertHasErrors(['totalLandArea', 'marketZonalValue', 'improvementValue', 'annualRental']);

    expect(Application::query()->count())->toBe(0);
});

it('requires a municipality before entering a barangay name', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 654321-01')
        ->set('sourceYear', '2026')
        ->set('barangayName', 'Tunga-tunga')
        ->call('save')
        ->assertHasErrors('barangayName');

    expect(Application::query()->count())->toBe(0);
});

it('clears the barangay name when the municipality changes', function () {
    $otherMunicipality = Municipality::factory()->create(['name' => 'San Juan']);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('municipalityId', (string) $this->municipality->id)
        ->set('barangayName', $this->barangay->name)
        ->set('municipalityId', (string) $otherMunicipality->id)
        ->assertSet('barangayName', '');
});

it('creates a new barangay on save when the typed name does not exist in the selected municipality', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 700001-01')
        ->set('sourceYear', '2026')
        ->set('municipalityId', (string) $this->municipality->id)
        ->set('barangayName', 'Bagong Barangay')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $application = Application::query()->where('application_number', 'FLA No. 700001-01')->sole();

    expect($application->barangay?->name)->toBe('Bagong Barangay')
        ->and($application->barangay?->municipality_id)->toBe($this->municipality->id);

    $this->assertDatabaseHas('barangays', [
        'municipality_id' => $this->municipality->id,
        'name' => 'Bagong Barangay',
    ]);
});

it('renders the edit form with the stored record', function () {
    $application = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 777777-01',
        'actual_occupant' => 'Maria Concepcion',
    ]);

    $this->actingAs($this->administrator)
        ->get(route('applications.edit', $application))
        ->assertOk()
        ->assertSee('Edit application')
        ->assertSee('FLA No. 777777-01')
        ->assertSee('Maria Concepcion');
});

it('updates record details without rewriting the status history', function () {
    $application = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 888888-01',
        'actual_occupant' => 'Old Occupant',
        'source_year' => 2026,
    ]);

    ApplicationStatusLog::factory()->for($application)->create([
        'from_status_id' => null,
        'to_status_id' => $this->pending->id,
        'changed_by' => $this->administrator->id,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form', ['application' => $application->public_id])
        ->assertSet('editing', true)
        ->assertSet('applicationNumber', 'FLA No. 888888-01')
        ->assertSet('sourceYear', '2026')
        ->set('actualOccupant', 'Updated Occupant')
        ->set('annualRental', '15000.00')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('applications.show', $application));

    $application->refresh();

    expect($application->actual_occupant)->toBe('Updated Occupant')
        ->and($application->annual_rental)->toBe('15000.00')
        ->and($application->version)->toBe(2)
        ->and($application->application_status_id)->toBe($this->pending->id)
        ->and(ApplicationStatusLog::query()->where('application_id', $application->id)->count())->toBe(1);

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.updated',
        'subject_type' => Application::class,
        'subject_id' => $application->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('does not allow archived records to be edited', function () {
    $application = Application::factory()->for($this->pending, 'applicationStatus')->create();
    $application->delete();

    $this->actingAs($this->administrator)
        ->get(route('applications.edit', $application))
        ->assertNotFound();
});

it('requires a valid source year', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 123456-99')
        ->set('sourceYear', '22')
        ->call('save')
        ->assertHasErrors(['sourceYear']);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 123456-99')
        ->set('sourceYear', 'abcd')
        ->call('save')
        ->assertHasErrors(['sourceYear']);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 123456-99')
        ->set('sourceYear', '1899')
        ->call('save')
        ->assertHasErrors(['sourceYear']);

    expect(Application::query()->count())->toBe(0);
});

it('updates the source year on an existing record', function () {
    $application = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 202200-01',
        'source_year' => 2022,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form', ['application' => $application->public_id])
        ->assertSet('sourceYear', '2022')
        ->set('sourceYear', '2023')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('applications.show', $application));

    expect($application->refresh()->source_year)->toBe(2023);
});
