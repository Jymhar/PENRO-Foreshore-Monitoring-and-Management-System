<?php

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\Municipality;
use App\Models\User;
use Database\Seeders\ApplicationStatusSeeder;

it('renders the dashboard shell for the administrator', function () {
    $administrator = User::factory()->create(['name' => 'Maria Santos']);

    $this->actingAs($administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Workspace overview')
        ->assertSee('Maria')
        ->assertSee('Sign out')
        ->assertSee('The register is empty')
        ->assertSee('No sample or placeholder records are generated');
});

it('shows register totals from the database instead of hardcoded values', function () {
    $administrator = User::factory()->create();

    $this->seed(ApplicationStatusSeeder::class);

    $pending = ApplicationStatus::query()->where('name', 'Pending')->sole();

    Municipality::factory()->create();

    Application::factory()->count(2)->create([
        'application_status_id' => $pending->id,
    ]);

    $this->actingAs($administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Applications on record', '2'])
        ->assertSeeInOrder(['Municipalities covered', '1'])
        ->assertSeeInOrder(['Statuses configured', '8'])
        ->assertSee('applications currently on record.')
        ->assertDontSee('The register is empty');
});

it('reports incomplete readiness when reference data is missing', function () {
    $administrator = User::factory()->create();

    $this->actingAs($administrator)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('No municipality, barangay, or CENRO records have been added yet.')
        ->assertSee('No foreshore applications have been recorded yet.');
});
