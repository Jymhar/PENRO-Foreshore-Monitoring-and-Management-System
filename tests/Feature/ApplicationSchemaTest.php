<?php

use App\Models\Application;
use App\Models\ApplicationRemark;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\Barangay;
use App\Models\Cenro;
use App\Models\Municipality;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Seeders\ApplicationStatusSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

it('seeds the eight required application statuses in order', function () {
    $this->seed(ApplicationStatusSeeder::class);

    expect(ApplicationStatus::query()->orderBy('sort_order')->pluck('name')->all())
        ->toBe([
            'Pending',
            'Received by PENRO',
            'Released from PENRO',
            'Received by RO',
            'Approved Appraisal',
            'On Hold',
            'Returned / For Compliance',
            'Completed',
        ]);
});

it('seeds statuses idempotently', function () {
    $this->seed(ApplicationStatusSeeder::class);
    $this->seed(ApplicationStatusSeeder::class);

    expect(ApplicationStatus::query()->count())->toBe(8);
});

it('allows duplicate application numbers to preserve the source records', function () {
    $status = ApplicationStatus::factory()->create();

    Application::factory()->for($status, 'applicationStatus')->create([
        'application_number' => 'FLA No. 086410-09',
    ]);

    Application::factory()->for($status, 'applicationStatus')->create([
        'application_number' => 'FLA No. 086410-09',
    ]);

    expect(Application::query()->where('application_number', 'FLA No. 086410-09')->count())
        ->toBe(2);
});

it('keeps missing land area and rental as null instead of zero', function () {
    $application = Application::factory()->withoutRental()->create([
        'total_land_area' => null,
    ]);

    $application->refresh();

    expect($application->total_land_area)->toBeNull()
        ->and($application->annual_rental)->toBeNull()
        ->and(Application::query()->whereNull('annual_rental')->count())->toBe(1)
        ->and(Application::query()->where('annual_rental', 0)->count())->toBe(0);
});

it('generates a unique ULID for every application', function () {
    $first = Application::factory()->create();
    $second = Application::factory()->create();

    expect(Str::isUlid($first->public_id))->toBeTrue()
        ->and(Str::isUlid($second->public_id))->toBeTrue()
        ->and($first->public_id)->not->toBe($second->public_id);
});

it('resolves application location and status relationships', function () {
    $municipality = Municipality::factory()->create();
    $barangay = Barangay::factory()->for($municipality)->create();
    $cenro = Cenro::factory()->create();
    $status = ApplicationStatus::factory()->create();

    $application = Application::factory()->create([
        'municipality_id' => $municipality->id,
        'barangay_id' => $barangay->id,
        'cenro_id' => $cenro->id,
        'application_status_id' => $status->id,
    ]);

    $application->load(['municipality', 'barangay', 'cenro', 'applicationStatus']);

    expect($application->municipality->is($municipality))->toBeTrue()
        ->and($application->barangay->is($barangay))->toBeTrue()
        ->and($application->cenro->is($cenro))->toBeTrue()
        ->and($application->applicationStatus->is($status))->toBeTrue();
});

it('soft deletes and restores an application', function () {
    $application = Application::factory()->create();

    $application->delete();

    expect(Application::query()->find($application->id))->toBeNull()
        ->and(Application::query()->withTrashed()->find($application->id))->not->toBeNull();

    $application->restore();

    expect(Application::query()->find($application->id)?->is($application))->toBeTrue();
});

it('records status history with the actor and a timestamp', function () {
    $user = User::factory()->create();
    $fromStatus = ApplicationStatus::factory()->create();
    $toStatus = ApplicationStatus::factory()->create();
    $application = Application::factory()->for($fromStatus, 'applicationStatus')->create();

    $log = ApplicationStatusLog::factory()->create([
        'application_id' => $application->id,
        'from_status_id' => $fromStatus->id,
        'to_status_id' => $toStatus->id,
        'changed_by' => $user->id,
        'remarks' => 'Status changed after review.',
        'changed_at' => now(),
    ]);

    $log->load(['application', 'fromStatus', 'toStatus', 'changedBy']);

    expect($log->application->is($application))->toBeTrue()
        ->and($log->fromStatus->is($fromStatus))->toBeTrue()
        ->and($log->toStatus->is($toStatus))->toBeTrue()
        ->and($log->changedBy->is($user))->toBeTrue()
        ->and($log->changed_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($log->remarks)->toBe('Status changed after review.');
});

it('stores remarks separately from the current application remarks', function () {
    $application = Application::factory()->create(['remarks' => 'Current remark']);
    $user = User::factory()->create();

    $remark = ApplicationRemark::factory()->create([
        'application_id' => $application->id,
        'created_by' => $user->id,
        'body' => 'Follow-up note',
    ]);

    expect($remark->application->is($application))->toBeTrue()
        ->and($remark->createdBy->is($user))->toBeTrue()
        ->and($application->remarks()->count())->toBe(1)
        ->and($application->fresh()->remarks)->toBe('Current remark');
});

it('prevents deleting a municipality that still has applications', function () {
    $municipality = Municipality::factory()->create();

    Application::factory()->create([
        'municipality_id' => $municipality->id,
    ]);

    expect(fn () => $municipality->delete())->toThrow(QueryException::class);
});
