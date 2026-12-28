<?php

use App\Models\Application;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Monitoring\RentalMonitoringService;
use Database\Seeders\MunicipalitySeeder;
use Livewire\Livewire;

it('requires authentication to open the rental page', function () {
    $this->get(route('rental.index'))->assertRedirect(route('login'));
});

it('shows the rental link in the workspace navigation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('rental.index').'"', false);
});

it('lists all 19 southern leyte municipalities on the rental page', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    $response = $this->actingAs($user)
        ->get(route('rental.index'))
        ->assertOk()
        ->assertSee('Annual Rental Monitoring')
        ->assertSee('Municipality rental breakdown');

    foreach ([
        'Anahawan',
        'Bontoc',
        'Hinunangan',
        'Hinundayan',
        'Libagon',
        'Liloan',
        'Limasawa',
        'Maasin City',
        'Macrohon',
        'Malitbog',
        'Padre Burgos',
        'Pintuyan',
        'Saint Bernard',
        'San Francisco',
        'San Juan',
        'San Ricardo',
        'Silago',
        'Sogod',
        'Tomas Oppus',
    ] as $name) {
        $response->assertSee($name);
    }
});

it('summarizes active annual rental by municipality and excludes archived records', function () {
    $this->seed(MunicipalitySeeder::class);

    $maasin = Municipality::query()->where('name', 'Maasin City')->sole();
    $sogod = Municipality::query()->where('name', 'Sogod')->sole();

    Application::factory()->count(2)->create([
        'municipality_id' => $maasin->id,
        'annual_rental' => 12500.75,
    ]);

    Application::factory()->create([
        'municipality_id' => $maasin->id,
        'annual_rental' => 999999.99,
    ])->delete();

    Application::factory()->create([
        'municipality_id' => $sogod->id,
        'annual_rental' => null,
    ]);

    Application::factory()->create([
        'municipality_id' => null,
        'annual_rental' => null,
    ]);

    $snapshot = (new RentalMonitoringService)->snapshot([]);

    expect($snapshot['application_count'])->toBe(4)
        ->and($snapshot['with_rental_count'])->toBe(2)
        ->and($snapshot['missing_rental_count'])->toBe(2)
        ->and($snapshot['represented_count'])->toBe(2)
        ->and($snapshot['rental_total'])->toBe(25001.5);

    $maasinRow = collect($snapshot['rows'])->firstWhere('name', 'Maasin City');
    $sogodRow = collect($snapshot['rows'])->firstWhere('name', 'Sogod');
    $unassignedRow = collect($snapshot['rows'])->firstWhere('id', null);
    $unassignedCenroRow = collect($snapshot['cenro_rows'])->firstWhere('id', null);

    expect($maasinRow['application_count'])->toBe(2)
        ->and($maasinRow['rental_total'])->toBe(25001.5)
        ->and($maasinRow['missing_rental_count'])->toBe(0)
        ->and($sogodRow['rental_total'])->toBeNull()
        ->and($sogodRow['missing_rental_count'])->toBe(1)
        ->and($unassignedRow['name'])->toBe('Location not recorded')
        ->and($unassignedRow['rental_total'])->toBeNull()
        ->and($unassignedCenroRow['name'])->toBe('CENRO not recorded')
        ->and($unassignedCenroRow['application_count'])->toBe(4);
});

it('keeps missing rental visible as missing values on the page', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    Application::factory()->create([
        'municipality_id' => null,
        'annual_rental' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::rental.index')
        ->assertSee('Missing rental')
        ->assertSee('Location not recorded')
        ->assertSee('—')
        ->assertSee('No rental recorded');
});

it('links filtered municipality rows to the application register', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    $municipality = Municipality::query()->where('name', 'Silago')->sole();

    $this->actingAs($user);

    Livewire::test('pages::rental.index')
        ->set('municipality', (string) $municipality->id)
        ->assertSee(route('applications.index', [
            'tab' => 'active',
            'municipality' => (string) $municipality->id,
        ]));
});

it('links missing rental rows to the register missing-rental filter', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    $municipality = Municipality::query()->where('name', 'Silago')->sole();

    $this->actingAs($user);

    Livewire::test('pages::rental.index')
        ->set('municipality', (string) $municipality->id)
        ->set('missingRentalOnly', true)
        ->assertSee(route('applications.index', [
            'tab' => 'active',
            'municipality' => (string) $municipality->id,
            'missing-rental' => '1',
        ]));
});

it('filters the rental page to missing rental records', function () {
    $this->seed(MunicipalitySeeder::class);

    $maasin = Municipality::query()->where('name', 'Maasin City')->sole();
    $sogod = Municipality::query()->where('name', 'Sogod')->sole();

    Application::factory()->create([
        'municipality_id' => $maasin->id,
        'annual_rental' => 1000,
    ]);

    Application::factory()->create([
        'municipality_id' => $sogod->id,
        'annual_rental' => null,
    ]);

    Livewire::test('pages::rental.index')
        ->set('missingRentalOnly', true)
        ->assertSet('missingRentalOnly', true)
        ->assertSee('Sogod')
        ->assertDontSee('₱1,000.00');
});
