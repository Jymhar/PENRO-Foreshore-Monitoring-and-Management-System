<?php

use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use Livewire\Livewire;

test('guests are redirected from reports page', function () {
    $this->get(route('reports.index'))->assertRedirect(route('login'));
});

test('authenticated users can view the reports page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('reports.index'))
        ->assertOk()
        ->assertSee('Reports and analytics')
        ->assertSee('Master list');
});

test('reports page renders filtered master list rows and missing values as dash', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $otherStatus = ApplicationStatus::query()->create(['name' => 'Completed', 'sort_order' => 2, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Macrohon', 'is_active' => true]);
    $otherMunicipality = Municipality::query()->create(['name' => 'Padre Burgos', 'is_active' => true]);
    $cenro = Cenro::query()->create(['name' => 'CENRO Maasin', 'code' => 'CM', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2026-0001',
        'actual_occupant' => null,
        'municipality_id' => $municipality->id,
        'cenro_id' => $cenro->id,
        'application_status_id' => $status->id,
        'date_of_application' => '2026-01-10',
        'annual_rental' => null,
        'source_year' => 2026,
    ]);

    Application::query()->create([
        'application_number' => 'FLA-2026-0002',
        'actual_occupant' => 'Other Person',
        'municipality_id' => $otherMunicipality->id,
        'cenro_id' => $cenro->id,
        'application_status_id' => $otherStatus->id,
        'date_of_application' => '2026-01-11',
        'annual_rental' => 1000,
        'source_year' => 2026,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::reports.index')
        ->set('report', 'master-list')
        ->set('status', (string) $status->id)
        ->assertSee('FLA-2026-0001')
        ->assertSee('Macrohon')
        ->assertSee('?')
        ->assertDontSee('FLA-2026-0002')
        ->assertDontSee('Other Person');
});

test('reports page paginates 15 rows and resets page when filters change', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Macrohon', 'is_active' => true]);
    $cenro = Cenro::query()->create(['name' => 'CENRO Maasin', 'code' => 'CM', 'is_active' => true]);

    foreach (range(1, 20) as $number) {
        Application::query()->create([
            'application_number' => sprintf('FLA-2026-%04d', $number),
            'actual_occupant' => 'Person '.$number,
            'municipality_id' => $municipality->id,
            'cenro_id' => $cenro->id,
            'application_status_id' => $status->id,
            'date_of_application' => sprintf('2026-01-%02d', min($number, 28)),
            'source_year' => 2026,
        ]);
    }

    $this->actingAs($user);

    Livewire::test('pages::reports.index')
        ->set('report', 'master-list')
        ->assertSee('FLA-2026-0020')
        ->assertSee('FLA-2026-0006')
        ->assertDontSee('FLA-2026-0005')
        ->call('gotoPage', 2)
        ->assertSee('FLA-2026-0005')
        ->assertDontSee('FLA-2026-0020')
        ->set('municipality', (string) $municipality->id)
        ->assertSet('paginators.page', 1);
});

test('reports page can switch tabs and show summary report rows', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Macrohon', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2026-0003',
        'actual_occupant' => 'Juan Dela Cruz',
        'municipality_id' => $municipality->id,
        'application_status_id' => $status->id,
        'date_of_application' => '2026-02-01',
        'annual_rental' => 2500,
        'source_year' => 2026,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::reports.index')
        ->call('setReport', 'status')
        ->assertSet('report', 'status')
        ->assertSee('Status report')
        ->assertSee('Pending');

    Livewire::test('pages::reports.index')
        ->call('setReport', 'municipality')
        ->assertSet('report', 'municipality')
        ->assertSee('Municipality report')
        ->assertSee('Macrohon');
});

test('reports export endpoints return downloads and log activity', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $municipality = Municipality::query()->create(['name' => 'Macrohon', 'is_active' => true]);

    Application::query()->create([
        'application_number' => 'FLA-2026-0004',
        'actual_occupant' => 'Ana Santos',
        'municipality_id' => $municipality->id,
        'application_status_id' => $status->id,
        'date_of_application' => '2026-03-01',
        'annual_rental' => 900,
        'source_year' => 2026,
    ]);

    $this->actingAs($user)
        ->get(route('reports.export.excel', ['report' => 'master-list']))
        ->assertOk()
        ->assertDownload();

    $this->actingAs($user)
        ->get(route('reports.export.pdf', ['report' => 'master-list']))
        ->assertOk()
        ->assertDownload();

    $this->actingAs($user)
        ->get(route('reports.export.print', ['report' => 'master-list']))
        ->assertOk()
        ->assertSee('Master list')
        ->assertSee('Print / Save PDF');

    expect(ActivityLog::query()->where('action', 'report.exported')->count())->toBe(3);
});
