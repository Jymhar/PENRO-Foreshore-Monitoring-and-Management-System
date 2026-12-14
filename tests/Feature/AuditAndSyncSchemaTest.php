<?php

use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\RegisteredDevice;
use App\Models\SyncConflict;
use App\Models\SyncLog;
use App\Models\User;
use Carbon\CarbonInterface;

it('records an activity log against its actor and subject without an updated timestamp', function () {
    $user = User::factory()->create();
    $application = Application::factory()->create();

    $log = ActivityLog::factory()->create([
        'user_id' => $user->id,
        'action' => 'application.status_changed',
        'subject_type' => Application::class,
        'subject_id' => $application->id,
        'description' => 'Status changed to Received by PENRO.',
    ]);

    $log->load(['user', 'subject']);

    expect($log->user->is($user))->toBeTrue()
        ->and($log->subject?->is($application))->toBeTrue()
        ->and($log->updated_at)->toBeNull()
        ->and($log->created_at)->toBeInstanceOf(CarbonInterface::class);
});

it('reports device revocation and exposes its sync history', function () {
    $device = RegisteredDevice::factory()->create();
    $syncLog = SyncLog::factory()->create(['device_id' => $device->id]);

    expect($device->isRevoked())->toBeFalse()
        ->and($device->syncLogs()->count())->toBe(1)
        ->and($device->syncLogs->first()->is($syncLog))->toBeTrue();

    $device->update(['revoked_at' => now()]);

    expect($device->refresh()->isRevoked())->toBeTrue();
});

it('casts sync conflict payloads and tracks open and resolved states', function () {
    $conflict = SyncConflict::factory()->create([
        'local_payload' => ['remarks' => 'Local edit'],
        'server_payload' => ['remarks' => 'Server edit'],
    ]);

    $conflict->refresh();

    expect($conflict->local_payload)->toBe(['remarks' => 'Local edit'])
        ->and($conflict->server_payload)->toBe(['remarks' => 'Server edit'])
        ->and($conflict->isOpen())->toBeTrue();

    $resolved = SyncConflict::factory()->resolved()->create();

    expect($resolved->isOpen())->toBeFalse()
        ->and($resolved->resolution)->toBe('server')
        ->and($resolved->resolved_at)->toBeInstanceOf(CarbonInterface::class);
});
