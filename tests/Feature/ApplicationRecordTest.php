<?php

use App\Models\Application;
use App\Models\ApplicationRemark;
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

    $this->administrator = User::factory()->create(['name' => 'Maria Santos']);

    $this->pending = ApplicationStatus::query()->where('name', 'Pending')->sole();
    $this->received = ApplicationStatus::query()->where('name', 'Received by PENRO')->sole();
    $this->completed = ApplicationStatus::query()->where('name', 'Completed')->sole();

    $municipality = Municipality::factory()->create(['name' => 'Maasin']);
    $barangay = Barangay::factory()->for($municipality)->create(['name' => 'Tunga-tunga']);
    $cenro = Cenro::factory()->create(['name' => 'CENRO Maasin']);

    $this->application = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 086400-01',
        'actual_occupant' => 'Maria Concepcion',
        'actual_use' => 'Commercial Beach Resort',
        'total_land_area' => 1250.5,
        'annual_rental' => 25000,
        'municipality_id' => $municipality->id,
        'barangay_id' => $barangay->id,
        'cenro_id' => $cenro->id,
        'date_of_application' => '2026-01-15',
        'date_received_by_penro' => '2026-01-20',
        'source_year' => 2026,
        'source_sheet' => 'CY 2026',
        'source_row' => 4,
    ]);

    ApplicationStatusLog::factory()->for($this->application)->create([
        'from_status_id' => null,
        'to_status_id' => $this->pending->id,
        'remarks' => 'Initial status set when the application was created.',
        'changed_by' => $this->administrator->id,
        'changed_at' => now()->subDay(),
    ]);
});

it('requires authentication to open a record', function () {
    $this->get(route('applications.show', $this->application))
        ->assertRedirect(route('login'));
});

it('shows the stored record, status history, and source trace', function () {
    $this->actingAs($this->administrator)
        ->get(route('applications.show', $this->application))
        ->assertOk()
        ->assertSee('FLA No. 086400-01')
        ->assertSee('Maria Concepcion')
        ->assertSee('Commercial Beach Resort')
        ->assertSee('1,250.50')
        ->assertSee('₱25,000.00')
        ->assertSee('Maasin')
        ->assertSee('Tunga-tunga')
        ->assertSee('CENRO Maasin')
        ->assertSee('Status history')
        ->assertSee('Initial status set when the application was created.')
        ->assertSee('Maria Santos')
        ->assertSee($this->application->public_id);
});

it('returns not found for an unknown public identifier', function () {
    $this->actingAs($this->administrator)
        ->get('/applications/not-a-real-record')
        ->assertNotFound();
});

it('still opens an archived record for review and restore', function () {
    $this->application->delete();

    $this->actingAs($this->administrator)
        ->get(route('applications.show', $this->application))
        ->assertOk()
        ->assertSee('Archived')
        ->assertSee('Restore record');
});

it('flags missing values, date-order issues, and return-related remarks', function () {
    $incomplete = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'total_land_area' => null,
        'annual_rental' => null,
        'municipality_id' => null,
        'barangay_id' => null,
        'cenro_id' => null,
        'date_of_application' => '2026-02-01',
        'date_received_by_penro' => '2026-01-15',
        'remarks' => 'Returned to the applicant for compliance.',
    ]);

    $this->actingAs($this->administrator)
        ->get(route('applications.show', $incomplete))
        ->assertOk()
        ->assertSee('Needs review')
        ->assertSee('is earlier than')
        ->assertSee('Mentions a return')
        ->assertSee('Returned to the applicant for compliance.')
        ->assertSee('Missing values');
});

it('records a status change with the acting administrator in the history', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->set('newStatusId', (string) $this->received->id)
        ->set('statusRemarks', 'Received at the PENRO front desk.')
        ->call('changeStatus')
        ->assertHasNoErrors();

    $this->application->refresh();

    expect($this->application->application_status_id)->toBe($this->received->id)
        ->and($this->application->version)->toBe(2);

    $log = ApplicationStatusLog::query()
        ->where('application_id', $this->application->id)
        ->where('to_status_id', $this->received->id)
        ->sole();

    expect($log->from_status_id)->toBe($this->pending->id)
        ->and($log->changed_by)->toBe($this->administrator->id)
        ->and($log->remarks)->toBe('Received at the PENRO front desk.');

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.status_changed',
        'subject_type' => Application::class,
        'subject_id' => $this->application->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('rejects a status change to the current status', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->set('newStatusId', (string) $this->pending->id)
        ->call('changeStatus')
        ->assertHasErrors('newStatusId');

    expect($this->application->fresh()->version)->toBe(1)
        ->and(ApplicationStatusLog::query()->where('application_id', $this->application->id)->count())->toBe(1);
});

it('requires a status when changing the workflow state', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->call('changeStatus')
        ->assertHasErrors('newStatusId');
});

it('adds administrative notes to a record', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->set('remarkBody', 'Follow up with the Regional Office next week.')
        ->call('addRemark')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('application_remarks', [
        'application_id' => $this->application->id,
        'body' => 'Follow up with the Regional Office next week.',
        'created_by' => $this->administrator->id,
    ]);
});

it('requires note content before saving a note', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->set('remarkBody', '   ')
        ->call('addRemark')
        ->assertHasErrors('remarkBody');

    expect(ApplicationRemark::query()->count())->toBe(0);
});

it('archives a record without deleting its history', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->call('archive')
        ->assertRedirect(route('applications.index'));

    $this->assertSoftDeleted($this->application);

    expect(ApplicationStatusLog::query()->where('application_id', $this->application->id)->count())->toBe(1);

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.archived',
        'subject_id' => $this->application->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('restores an archived record', function () {
    $this->application->delete();

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->call('restore')
        ->assertHasNoErrors();

    expect($this->application->fresh()->deleted_at)->toBeNull();

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.restored',
        'subject_id' => $this->application->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('permanently deletes an archived application from the record page', function () {
    $this->application->delete();

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->call('deleteArchived')
        ->assertRedirect(route('applications.index', ['tab' => 'archived']));

    $this->assertDatabaseMissing('applications', [
        'id' => $this->application->id,
    ]);

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.deleted',
        'subject_id' => $this->application->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('does not permanently delete an active application from the record page', function () {
    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.show', ['application' => $this->application->public_id])
        ->call('deleteArchived')
        ->assertNoRedirect();

    $this->assertDatabaseHas('applications', [
        'id' => $this->application->id,
        'deleted_at' => null,
    ]);
});
