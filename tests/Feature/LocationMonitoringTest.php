<?php

use App\Models\Application;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Monitoring\LocationMonitoringService;
use Database\Seeders\MunicipalitySeeder;
use Livewire\Livewire;

it('requires authentication to open the location page', function () {
    $this->get(route('location.index'))->assertRedirect(route('login'));
});

it('shows the location link in the workspace navigation', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('href="'.route('location.index').'"', false);
});

it('lists all 19 southern leyte municipalities including those without applications', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    $response = $this->actingAs($user)
        ->get(route('location.index'))
        ->assertOk()
        ->assertSee('Southern Leyte Location Map')
        ->assertSee('OpenStreetMap Nominatim')
        ->assertSee("href=\\'https://www.openstreetmap.org/copyright\\'>", false)
        ->assertDontSee('href=\\"https://www.openstreetmap.org/copyright\\"', false);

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
        expect(Municipality::query()->where('name', $name)->exists())->toBeTrue();

        $response->assertSee($name);
    }
});

it('summarizes active applications by municipality and excludes archived records', function () {
    $this->seed(MunicipalitySeeder::class);

    $maasin = Municipality::query()->where('name', 'Maasin City')->sole();
    $sogod = Municipality::query()->where('name', 'Sogod')->sole();

    Application::factory()->count(2)->create([
        'municipality_id' => $maasin->id,
        'total_land_area' => 100.50,
    ]);

    Application::factory()->create([
        'municipality_id' => $maasin->id,
        'total_land_area' => 999.99,
    ])->delete();

    Application::factory()->create([
        'municipality_id' => $sogod->id,
        'total_land_area' => null,
    ]);

    Application::factory()->create([
        'municipality_id' => null,
        'total_land_area' => null,
    ]);

    $snapshot = (new LocationMonitoringService)->snapshot([]);

    expect($snapshot['application_count'])->toBe(4)
        ->and($snapshot['with_location_count'])->toBe(3)
        ->and($snapshot['missing_location_count'])->toBe(1)
        ->and($snapshot['represented_count'])->toBe(2)
        ->and($snapshot['area_total'])->toBe(201.0);

    $maasinRow = collect($snapshot['rows'])->firstWhere('name', 'Maasin City');
    $sogodRow = collect($snapshot['rows'])->firstWhere('name', 'Sogod');

    expect($maasinRow['application_count'])->toBe(2)
        ->and($maasinRow['area_total'])->toBe(201.0)
        ->and($maasinRow['missing_area_count'])->toBe(0)
        ->and($sogodRow['area_total'])->toBeNull()
        ->and($sogodRow['missing_area_count'])->toBe(1);
});

it('keeps missing location and land area visible as missing values on the page', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    Application::factory()->create([
        'municipality_id' => null,
        'total_land_area' => null,
    ]);

    Livewire::test('pages::location.index')
        ->assertSee('Location not recorded')
        ->assertSee('—')
        ->assertSee('No land areas recorded');
});

it('links filtered municipality rows to the application register', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    $municipality = Municipality::query()->where('name', 'Silago')->sole();

    $this->actingAs($user);

    Livewire::test('pages::location.index')
        ->set('municipality', (string) $municipality->id)
        ->assertSee(route('applications.index', [
            'tab' => 'active',
            'municipality' => (string) $municipality->id,
        ]));
});

it('renders a coordinate locator on the location page', function () {
    $user = User::factory()->create();

    $this->seed(MunicipalitySeeder::class);

    $this->actingAs($user)
        ->get(route('location.index'))
        ->assertOk()
        ->assertSee('Locate coordinates')
        ->assertSee('10.3150, 125.1500')
        ->assertSee('Within Southern Leyte only');
});

it('dispatches a locate event for coordinates within southern leyte', function () {
    $this->seed(MunicipalitySeeder::class);

    Livewire::test('pages::location.index')
        ->set('coordinateInput', '10.3150, 125.1500')
        ->call('locateCoordinate')
        ->assertDispatched('locate-coordinate', lat: 10.315, lng: 125.15)
        ->assertSet('locatedPoint', ['lat' => 10.315, 'lng' => 125.15]);
});

it('rejects invalid coordinate input', function (string $input, string $message) {
    $this->seed(MunicipalitySeeder::class);

    Livewire::test('pages::location.index')
        ->set('coordinateInput', $input)
        ->call('locateCoordinate')
        ->assertHasErrors(['coordinateInput' => [$message]])
        ->assertSet('locatedPoint', null);
})->with([
    'malformed' => ['not coordinates', 'Enter coordinates as latitude, longitude.'],
    'latitude outside valid range' => ['91, 125.15', 'Enter a latitude between -90 and 90 and a longitude between -180 and 180.'],
    'outside Southern Leyte' => ['14.5995, 120.9842', 'Coordinates must be within Southern Leyte.'],
]);
