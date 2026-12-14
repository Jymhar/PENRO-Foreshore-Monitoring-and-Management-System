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
        ->set('barangayId', (string) $this->barangay->id)
        ->set('cenroId', (string) $this->cenro->id)
        ->set('dateOfApplication', '2026-01-15')
        ->set('annualRental', '5000.00')
        ->set('provisionalPermitNumber', 'R8-028-2026 (PSL)')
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

it('validates the required application number and status', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationStatusId', '')
        ->call('save')
        ->assertHasErrors(['applicationNumber', 'applicationStatusId']);

    expect(Application::query()->count())->toBe(0);
});

it('rejects numeric fields that are not numbers', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 123456-01')
        ->set('totalLandArea', 'one hundred')
        ->set('annualRental', 'free')
        ->call('save')
        ->assertHasErrors(['totalLandArea', 'annualRental']);

    expect(Application::query()->count())->toBe(0);
});

it('requires the barangay to belong to the selected municipality', function () {
    $otherMunicipality = Municipality::factory()->create(['name' => 'San Juan']);
    $foreignBarangay = Barangay::factory()->for($otherMunicipality)->create(['name' => 'Cabalian']);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('applicationNumber', 'FLA No. 654321-01')
        ->set('municipalityId', (string) $this->municipality->id)
        ->set('barangayId', (string) $foreignBarangay->id)
        ->call('save')
        ->assertHasErrors('barangayId');

    expect(Application::query()->count())->toBe(0);
});

it('clears a barangay that does not belong to a newly selected municipality', function () {
    $otherMunicipality = Municipality::factory()->create(['name' => 'San Juan']);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.form')
        ->set('municipalityId', (string) $this->municipality->id)
        ->set('barangayId', (string) $this->barangay->id)
        ->set('municipalityId', (string) $otherMunicipality->id)
        ->assertSet('barangayId', '');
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
