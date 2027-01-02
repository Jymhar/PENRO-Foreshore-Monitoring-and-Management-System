<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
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
});

it('requires authentication to open the register', function () {
    $this->get(route('applications.index'))->assertRedirect(route('login'));
});

it('lists applications with their status and location', function () {
    $municipality = Municipality::factory()->create(['name' => 'Maasin']);
    $barangay = Barangay::factory()->for($municipality)->create(['name' => 'Tunga-tunga']);
    $cenro = Cenro::factory()->create(['name' => 'CENRO Maasin']);

    Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 086400-01',
        'actual_occupant' => 'Maria Concepcion',
        'actual_use' => 'Commercial Beach Resort',
        'municipality_id' => $municipality->id,
        'barangay_id' => $barangay->id,
        'cenro_id' => $cenro->id,
    ]);

    $this->actingAs($this->administrator)
        ->get(route('applications.index'))
        ->assertOk()
        ->assertSee('Application register')
        ->assertSee('FLA No. 086400-01')
        ->assertSee('Maria Concepcion')
        ->assertSee('Maasin')
        ->assertSee('Tunga-tunga')
        ->assertSee('Pending');
});

it('shows the applications link in the workspace navigation', function () {
    $this->actingAs($this->administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('applications.index').'"', false);
});

it('shows a workflow notice after an archive action', function () {
    $this->actingAs($this->administrator)
        ->withSession(['application_notice' => 'Application archived. It can be restored from the register.'])
        ->get(route('applications.index'))
        ->assertOk()
        ->assertSee('Application archived. It can be restored from the register.');
});

it('searches by application number, occupant, and actual use', function () {
    $match = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 086400-01',
        'actual_occupant' => 'Maria Concepcion',
        'actual_use' => 'Bathing and swimming',
    ]);

    $other = Application::factory()->for($this->completed, 'applicationStatus')->create([
        'application_number' => 'MLA No. 099999-02',
        'actual_occupant' => 'Pedro Reyes',
        'actual_use' => 'Docking',
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('search', '086400')
        ->assertSee($match->application_number)
        ->assertDontSee($other->application_number);

    Livewire::test('pages::applications.index')
        ->set('search', 'Concepcion')
        ->assertSee($match->application_number)
        ->assertDontSee($other->application_number);

    Livewire::test('pages::applications.index')
        ->set('search', 'Docking')
        ->assertSee($other->application_number)
        ->assertDontSee($match->application_number);
});

it('filters the register by status, municipality, and source year', function () {
    $maasin = Municipality::factory()->create(['name' => 'Maasin']);
    $sanJuan = Municipality::factory()->create(['name' => 'San Juan']);

    $maasinApplication = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000001-01',
        'municipality_id' => $maasin->id,
        'source_year' => 2025,
    ]);

    $sanJuanApplication = Application::factory()->for($this->completed, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000002-01',
        'municipality_id' => $sanJuan->id,
        'source_year' => 2026,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('status', (string) $this->pending->id)
        ->assertSee($maasinApplication->application_number)
        ->assertDontSee($sanJuanApplication->application_number);

    Livewire::test('pages::applications.index')
        ->set('municipality', (string) $sanJuan->id)
        ->assertSee($sanJuanApplication->application_number)
        ->assertDontSee($maasinApplication->application_number);

    Livewire::test('pages::applications.index')
        ->set('year', '2025')
        ->assertSee($maasinApplication->application_number)
        ->assertDontSee($sanJuanApplication->application_number);
});

it('filters records with missing core values', function () {
    $municipality = Municipality::factory()->create();

    $complete = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000010-01',
        'municipality_id' => $municipality->id,
    ]);

    $incomplete = Application::factory()->for($this->pending, 'applicationStatus')->withoutRental()->create([
        'application_number' => 'FLA No. 000010-02',
        'total_land_area' => null,
        'municipality_id' => null,
        'date_of_application' => null,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('missingOnly', true)
        ->assertSee($incomplete->application_number)
        ->assertDontSee($complete->application_number);
});

it('filters records with missing annual rental', function () {
    $withRental = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000010-03',
        'annual_rental' => 1250.50,
        'total_land_area' => null,
        'municipality_id' => null,
        'date_of_application' => null,
    ]);

    $missingRental = Application::factory()->for($this->pending, 'applicationStatus')->withoutRental()->create([
        'application_number' => 'FLA No. 000010-04',
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('missingRentalOnly', true)
        ->assertSee($missingRental->application_number)
        ->assertDontSee($withRental->application_number);

    Livewire::test('pages::applications.index')
        ->assertSeeHtml('Only records with no annual rental');
});

it('separates active and archived records with tabs', function () {
    $active = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000020-01',
    ]);

    $archived = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000020-02',
    ]);

    $archived->delete();

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->assertSee($active->application_number)
        ->assertDontSee($archived->application_number);

    Livewire::test('pages::applications.index')
        ->set('tab', 'archived')
        ->assertSee($archived->application_number)
        ->assertDontSee($active->application_number)
        ->assertSee('Archived');
});

it('sorts records by the selected column and direction', function () {
    $first = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000001-01',
        'total_land_area' => 10,
    ]);

    $second = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000002-01',
        'total_land_area' => 20,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('sort', 'number')
        ->set('direction', 'asc')
        ->assertSeeInOrder([$first->application_number, $second->application_number]);

    Livewire::test('pages::applications.index')
        ->set('sort', 'area')
        ->set('direction', 'desc')
        ->assertSeeInOrder([$second->application_number, $first->application_number]);
});

it('clears every filter at once', function () {
    Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000030-01',
        'source_year' => 2025,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('search', 'mismatch')
        ->set('status', (string) $this->pending->id)
        ->set('year', '2025')
        ->set('missingOnly', true)
        ->set('tab', 'archived')
        ->call('resetFilters')
        ->assertSet('search', '')
        ->assertSet('status', '')
        ->assertSet('year', '')
        ->assertSet('missingOnly', false)
        ->assertSet('tab', 'active')
        ->assertSee('FLA No. 000030-01');
});

it('permanently deletes an archived application from the archived tab', function () {
    $active = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000030-01',
    ]);

    $archived = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000030-02',
    ]);

    $archived->delete();

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->set('tab', 'archived')
        ->assertSee('Delete')
        ->call('confirmDelete', $archived->getKey())
        ->assertSet('deletingApplicationId', $archived->id)
        ->assertSee('Permanently delete application?')
        ->call('deleteArchivedConfirmed')
        ->assertHasNoErrors()
        ->assertSet('deletingApplicationId', null)
        ->assertSee('was permanently deleted.');

    $this->assertDatabaseMissing('applications', [
        'id' => $archived->id,
    ]);

    $this->assertDatabaseHas('applications', [
        'id' => $active->id,
        'deleted_at' => null,
    ]);

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'application.deleted',
        'subject_id' => $archived->id,
        'user_id' => $this->administrator->id,
    ]);
});

it('does not permanently delete an active application from the register action', function () {
    $active = Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 000040-01',
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->call('confirmDelete', $active->getKey())
        ->assertSet('deletingApplicationId', null);

    $this->assertDatabaseHas('applications', [
        'id' => $active->id,
        'deleted_at' => null,
    ]);
});

it('includes the offline and PWA shell hooks on the register page', function () {
    $this->actingAs($this->administrator)
        ->get(route('applications.index'))
        ->assertOk()
        ->assertSee('name="csrf-token"', false)
        ->assertSee('manifest.webmanifest', false)
        ->assertSee('id="offline-workspace"', false)
        ->assertSee('id="offline-modal-root"', false)
        ->assertSee('data-open-sync', false);
});

it('ships a web app manifest with installable icons and offline fallback files', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['start_url'])->toBe('/applications')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['icons'])->toBeArray();

    foreach (['sw.js', 'offline.html', 'manifest.webmanifest', 'icons/icon-192.png', 'icons/icon-512.png', 'icons/icon-maskable-512.png'] as $asset) {
        expect(is_file(public_path($asset)))->toBeTrue();
    }

    foreach ($manifest['icons'] as $icon) {
        expect(is_file(public_path(ltrim($icon['src'], '/'))))->toBeTrue();
    }
});

it('shows a 2022 source year in the filter and filters the register by it', function () {
    Application::factory()->for($this->pending, 'applicationStatus')->create([
        'application_number' => 'FLA No. 2022-0001',
        'source_year' => 2022,
    ]);

    Application::factory()->for($this->completed, 'applicationStatus')->create([
        'application_number' => 'FLA No. 2026-0001',
        'source_year' => 2026,
    ]);

    $this->actingAs($this->administrator);

    Livewire::test('pages::applications.index')
        ->assertSee('CY 2022')
        ->set('year', '2022')
        ->assertSee('FLA No. 2022-0001')
        ->assertDontSee('FLA No. 2026-0001');
});
