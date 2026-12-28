<?php

use App\Http\Middleware\ResolveDeviceToken;
use App\Models\ActivityLog;
use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\RegisteredDevice;
use App\Models\SyncConflict;
use App\Models\SyncLog;
use App\Models\SyncOperation;
use App\Models\User;
use App\Services\Applications\ApplicationWriter;
use App\Services\Sync\SyncDeviceService;
use Illuminate\Support\Str;

function syncDeviceFor(User $user): array
{
    return app(SyncDeviceService::class)->register($user, 'Field tablet', 'Android');
}

function syncOperation(string $operation, string $publicId, ?int $baseVersion = null, array $payload = []): array
{
    return [
        'operation_id' => (string) Str::ulid(),
        'entity' => 'application',
        'operation' => $operation,
        'public_id' => $publicId,
        'base_version' => $baseVersion,
        'payload' => $payload,
    ];
}

function syncApplicationPayload(ApplicationStatus $status, array $overrides = []): array
{
    return [
        'application_number' => 'FLA-2026-0001',
        'application_type' => 'FLA',
        'actual_occupant' => 'Juan Dela Cruz',
        'application_status_id' => $status->id,
        'source_year' => 2026,
        ...$overrides,
    ];
}

test('device registration issues an HttpOnly token and revoked devices are rejected', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson(route('sync.device.register'), [
            'device_name' => 'Field tablet',
            'platform' => 'Android',
        ])
        ->assertCreated()
        ->assertJsonPath('device.name', 'Field tablet')
        ->assertCookie(ResolveDeviceToken::COOKIE_NAME);

    $cookie = $response->getCookie(ResolveDeviceToken::COOKIE_NAME, false);

    expect($cookie?->isHttpOnly())->toBeTrue()
        ->and($cookie?->getSameSite())->toBe('lax');

    $plainToken = (string) $cookie->getValue();
    $device = RegisteredDevice::query()->sole();
    $token = $device->tokens()->sole();

    expect($token->abilities)->toBe(['sync'])
        ->and($device->user_id)->toBe($user->id)
        ->and($plainToken)->toMatch('/^\d+\|[A-Za-z0-9]+$/');

    $this->app['auth']->forgetGuards();

    $this->assertDatabaseHas('activity_logs', [
        'action' => 'device.registered',
        'subject_id' => $device->id,
        'user_id' => $user->id,
    ]);

    $this->getJson(route('sync.pull'))->assertUnauthorized();

    $this->withToken($plainToken)
        ->getJson(route('sync.pull'))
        ->assertOk()
        ->assertJsonStructure(['applications', 'cursor', 'lookups']);

    $this->withToken($plainToken)
        ->deleteJson(route('sync.device.revoke'))
        ->assertOk();

    $this->withToken($plainToken)
        ->getJson(route('sync.pull'))
        ->assertForbidden()
        ->assertJsonPath('code', 'device_revoked');

    expect($device->fresh()->isRevoked())->toBeTrue();
});

test('sync endpoints require a device token with the sync ability', function () {
    $user = User::factory()->create();
    ['device' => $device] = syncDeviceFor($user);
    $weakToken = $device->createToken('read-only', ['read'])->plainTextToken;

    $this->withToken($weakToken)
        ->getJson(route('sync.pull'))
        ->assertUnauthorized();

    $this->actingAs($user)
        ->getJson(route('sync.pull'))
        ->assertUnauthorized();
});

test('pull returns changed active and archived applications, lookups, and an advancing cursor', function () {
    $user = User::factory()->create();
    ['device' => $device, 'token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);

    $active = Application::factory()->for($status, 'applicationStatus')->create();
    $archived = Application::factory()->for($status, 'applicationStatus')->create();
    $archived->delete();

    $initial = $this->withToken($token)->getJson(route('sync.pull'))->assertOk()->json();

    expect($initial['applications'])->toHaveCount(2)
        ->and(collect($initial['applications'])->pluck('public_id')->all())
        ->toContain($active->public_id, $archived->public_id)
        ->and(collect($initial['applications'])->firstWhere('public_id', $archived->public_id)['deleted_at'])
        ->not->toBeNull()
        ->and($initial['lookups']['statuses'])->toHaveCount(1)
        ->and($initial['cursor'])->not->toBeNull();

    $second = $this->withToken($token)
        ->getJson(route('sync.pull', ['cursor' => $initial['cursor']]))
        ->assertOk();

    $second->assertJsonCount(0, 'applications');

    app(ApplicationWriter::class)->update($active, ['actual_occupant' => 'Updated Occupant'], $user);

    $third = $this->withToken($token)
        ->getJson(route('sync.pull', ['cursor' => $initial['cursor']]))
        ->assertOk();

    $third->assertJsonCount(1, 'applications')
        ->assertJsonPath('applications.0.version', 2)
        ->assertJsonPath('applications.0.actual_occupant', 'Updated Occupant');

    expect($device->fresh()->last_sync_at)->not->toBeNull()
        ->and(SyncLog::query()->where('device_id', $device->id)->where('direction', 'pull')->count())->toBe(3);
});

test('push creates an application idempotently by operation_id and public_id', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $publicId = (string) Str::ulid();
    $operation = syncOperation('create', $publicId, null, syncApplicationPayload($status));

    $first = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [$operation]])
        ->assertOk()
        ->json('results.0');

    expect($first['status'])->toBe('applied')
        ->and($first['application']['version'])->toBe(1)
        ->and($first['application']['public_id'])->toBe($publicId);

    $replay = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [$operation]])
        ->assertOk()
        ->json('results.0');

    expect($replay['status'])->toBe('applied')
        ->and($replay['replayed'])->toBeTrue();

    $duplicate = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [syncOperation('create', $publicId, null, syncApplicationPayload($status))]])
        ->assertOk()
        ->json('results.0');

    expect($duplicate['status'])->toBe('duplicate');

    expect(Application::query()->where('public_id', $publicId)->count())->toBe(1)
        ->and(ApplicationStatusLog::query()->count())->toBe(1)
        ->and(SyncOperation::query()->where('operation_id', $operation['operation_id'])->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'application.created')->count())->toBe(1);
});

test('push applies version-matched update, archive, and restore with version increments', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create(['version' => 3]);

    $update = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('update', $application->public_id, 3, ['actual_occupant' => 'Synced Occupant']),
        ]])
        ->assertOk()
        ->json('results.0');

    expect($update['status'])->toBe('applied')
        ->and($update['application']['version'])->toBe(4);

    $archive = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('archive', $application->public_id, 4),
        ]])
        ->assertOk()
        ->json('results.0');

    expect($archive['status'])->toBe('applied')
        ->and($archive['application']['version'])->toBe(5)
        ->and($archive['application']['deleted_at'])->not->toBeNull();

    $restore = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('restore', $application->public_id, 5),
        ]])
        ->assertOk()
        ->json('results.0');

    expect($restore['status'])->toBe('applied')
        ->and($restore['application']['version'])->toBe(6)
        ->and($restore['application']['deleted_at'])->toBeNull()
        ->and($application->fresh()->actual_occupant)->toBe('Synced Occupant');
});

test('stale push creates a conflict and merged resolution increments the version', function () {
    $user = User::factory()->create();
    ['device' => $device, 'token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create([
        'version' => 3,
        'actual_occupant' => 'Server Occupant',
    ]);

    $operation = syncOperation('update', $application->public_id, 2, ['actual_occupant' => 'Offline Occupant']);

    $response = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [$operation]])
        ->assertOk()
        ->json('results.0');

    expect($response['status'])->toBe('conflict')
        ->and($response['application']['version'])->toBe(3);

    $conflict = SyncConflict::query()->sole();

    expect($conflict->isOpen())->toBeTrue()
        ->and($conflict->base_version)->toBe(2)
        ->and($conflict->server_version)->toBe(3)
        ->and($conflict->local_payload['payload']['actual_occupant'])->toBe('Offline Occupant')
        ->and($application->fresh()->actual_occupant)->toBe('Server Occupant');

    $this->withToken($token)
        ->getJson(route('sync.conflicts'))
        ->assertOk()
        ->assertJsonCount(1, 'conflicts');

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), [
            'resolution' => 'merged',
            'base_version' => 2,
            'payload' => ['actual_occupant' => 'Merged Occupant'],
        ])
        ->assertStatus(409);

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), [
            'resolution' => 'merged',
            'base_version' => 3,
            'payload' => ['actual_occupant' => 'Merged Occupant'],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('application.version', 4);

    expect($conflict->fresh()->isOpen())->toBeFalse()
        ->and($conflict->fresh()->resolution)->toBe('merged')
        ->and($application->fresh()->actual_occupant)->toBe('Merged Occupant')
        ->and(ActivityLog::query()->where('action', 'sync.conflict_resolved')->count())->toBe(1);
});

test('server resolution closes a conflict without changing the application', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create(['version' => 3]);

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('update', $application->public_id, 2, ['actual_occupant' => 'Stale']),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'conflict');

    $conflict = SyncConflict::query()->sole();

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), ['resolution' => 'server'])
        ->assertOk()
        ->assertJsonPath('resolution', 'server');

    expect($application->fresh()->version)->toBe(3)
        ->and($conflict->fresh()->isOpen())->toBeFalse();
});

test('status change operations append a status log and cookie requests enforce same origin', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $pending = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $received = ApplicationStatus::query()->create(['name' => 'Received by PENRO', 'sort_order' => 2, 'is_active' => true]);
    $application = Application::factory()->for($pending, 'applicationStatus')->create();

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('status_change', $application->public_id, 1, [
                'application_status_id' => $received->id,
                'remarks' => 'Received offline.',
            ]),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'applied')
        ->assertJsonPath('results.0.application.version', 2);

    expect($application->fresh()->application_status_id)->toBe($received->id)
        ->and(ApplicationStatusLog::query()->where('application_id', $application->id)->count())->toBe(1)
        ->and(ApplicationStatusLog::query()->where('application_id', $application->id)->sole()->remarks)->toBe('Received offline.');

    $this->flushHeaders()
        ->withCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->getJson(route('sync.pull'))
        ->assertOk();

    $this->flushHeaders()
        ->withCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->withHeader('Origin', 'https://evil.test')
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('status_change', $application->public_id, 2, [
                'application_status_id' => $pending->id,
            ]),
        ]])
        ->assertForbidden();

    expect($application->fresh()->application_status_id)->toBe($received->id);
});

test('rejected operations report validation errors and are logged', function () {
    $user = User::factory()->create();
    ['device' => $device, 'token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $operation = syncOperation('create', (string) Str::ulid(), null, syncApplicationPayload($status, ['application_number' => '']));

    $response = $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [$operation]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'rejected');

    expect($response->json('results.0.errors'))->toHaveKey('application_number');

    $log = SyncLog::query()->where('device_id', $device->id)->where('direction', 'push')->sole();

    expect($log->status)->toBe('partial')
        ->and($log->records_pushed)->toBe(0)
        ->and(SyncOperation::query()->where('operation_id', $operation['operation_id'])->first()?->result)->toBe('rejected');
});
