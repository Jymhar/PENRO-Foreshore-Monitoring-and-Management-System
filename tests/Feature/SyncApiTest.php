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

    $this->app['auth']->forgetGuards();
    $this->flushHeaders()->withCredentials()->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->getJson(route('sync.pull'))
        ->assertOk();

    $this->app['auth']->forgetGuards();
    $this->flushHeaders()->withCredentials()->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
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

test('browser device cookie allows same-origin sync posts and blocks cross-site posts', function () {
    $user = User::factory()->create();
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create(['version' => 2]);

    $cookie = $this->actingAs($user)
        ->postJson(route('sync.device.register'), ['device_name' => 'Browser phone', 'platform' => 'Android'])
        ->assertCreated()
        ->getCookie(ResolveDeviceToken::COOKIE_NAME, false);

    $token = $cookie?->getValue();
    expect($token)->toBeString()->not->toBeEmpty()
        ->and($cookie?->isHttpOnly())->toBeTrue();

    $cookiePost = function (array $headers, array $payload) use ($token) {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $this->flushHeaders()
            ->withCredentials()
            ->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
            ->withHeaders($headers)
            ->postJson(route('sync.push'), ['operations' => [$payload]]);
    };

    $cookiePost(
        ['Origin' => 'http://localhost:8000', 'Sec-Fetch-Site' => 'same-origin'],
        syncOperation('update', $application->public_id, 2, ['actual_occupant' => 'Same origin occupant']),
    )->assertOk()->assertJsonPath('results.0.status', 'applied');

    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->flushHeaders()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->withHeader('Origin', 'http://localhost:8000')
        ->withHeader('Sec-Fetch-Site', 'same-origin')
        ->patchJson(route('sync.device.rename'), ['device_name' => 'Renamed via cookie'])
        ->assertOk()
        ->assertJsonPath('device.name', 'Renamed via cookie');

    $cookiePost(
        ['Origin' => 'https://evil.example', 'Sec-Fetch-Site' => 'cross-site'],
        syncOperation('update', $application->public_id, 3, ['actual_occupant' => 'Cross site occupant']),
    )->assertForbidden();

    $cookiePost(
        ['Sec-Fetch-Site' => 'cross-site'],
        syncOperation('update', $application->public_id, 3, ['actual_occupant' => 'Cross site without origin']),
    )->assertForbidden();

    $cookiePost(
        ['Origin' => 'https://evil.example'],
        syncOperation('update', $application->public_id, 3, ['actual_occupant' => 'Cross site origin only']),
    )->assertForbidden();

    $cookiePost(
        [],
        syncOperation('update', $application->public_id, 3, ['actual_occupant' => 'No origin headers']),
    )->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->flushHeaders()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->getJson(route('sync.pull'))
        ->assertOk();

    expect($application->fresh()->actual_occupant)->toBe('Same origin occupant')
        ->and((int) $application->fresh()->version)->toBe(3);
});

test('explicit bearer tokens and default-port origins behave correctly on unsafe sync requests', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create(['version' => 1]);

    $this->withToken($token)
        ->withHeader('Origin', 'https://external-client.example')
        ->withHeader('Sec-Fetch-Site', 'cross-site')
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('update', $application->public_id, 1, ['actual_occupant' => 'Bearer client occupant']),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'applied');

    $this->app['auth']->forgetGuards();
    $this->flushHeaders()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->withHeader('Origin', 'https://localhost')
        ->withHeader('Sec-Fetch-Site', 'same-origin')
        ->postJson('https://localhost/api/v1/sync/push', ['operations' => [
            syncOperation('update', $application->public_id, 2, ['actual_occupant' => 'Default port occupant']),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'applied');

    $this->app['auth']->forgetGuards();
    $this->flushHeaders()
        ->withCredentials()
        ->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $token)
        ->withHeader('Origin', 'https://localhost:444')
        ->postJson('https://localhost/api/v1/sync/push', ['operations' => [
            syncOperation('update', $application->public_id, 3, ['actual_occupant' => 'Wrong port occupant']),
        ]])
        ->assertForbidden();

    expect($application->fresh()->actual_occupant)->toBe('Default port occupant')
        ->and((int) $application->fresh()->version)->toBe(3);
});

test('signing out deletes this browser device token and forgets the sync cookie', function () {
    $user = User::factory()->create();
    ['device' => $device] = syncDeviceFor($user);
    ['device' => $otherDevice, 'token' => $otherToken] = syncDeviceFor($user);

    $this->assertDatabaseCount('personal_access_tokens', 2);

    $this->app['auth']->forgetGuards();
    $this->withCredentials()
        ->withUnencryptedCookie(ResolveDeviceToken::COOKIE_NAME, $otherToken)
        ->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'))
        ->assertCookieExpired(ResolveDeviceToken::COOKIE_NAME);

    expect($otherDevice->fresh()->tokens()->count())->toBe(0)
        ->and($device->fresh()->tokens()->count())->toBe(1);
});

test('device cookie is secure when registration goes through the trusted loopback HTTPS proxy', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeader('X-Forwarded-Proto', 'https')
        ->withHeader('X-Forwarded-Port', '8443')
        ->postJson(route('sync.device.register'), [
            'device_name' => 'Field phone',
        ])
        ->assertCreated();

    $cookie = $response->getCookie(ResolveDeviceToken::COOKIE_NAME, false);

    expect($cookie?->isSecure())->toBeTrue()
        ->and($cookie?->isHttpOnly())->toBeTrue();
});

test('local resolution of a status change conflict appends a status log', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $pending = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $received = ApplicationStatus::query()->create(['name' => 'Received by PENRO', 'sort_order' => 2, 'is_active' => true]);
    $application = Application::factory()->for($pending, 'applicationStatus')->create(['version' => 3]);

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('status_change', $application->public_id, 2, [
                'application_status_id' => $received->id,
                'remarks' => 'Received offline.',
            ]),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'conflict');

    $conflict = SyncConflict::query()->sole();

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), [
            'resolution' => 'local',
            'base_version' => 3,
        ])
        ->assertOk()
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('application.version', 4)
        ->assertJsonPath('application.application_status_id', $received->id);

    expect($application->fresh()->application_status_id)->toBe($received->id)
        ->and(ApplicationStatusLog::query()->where('application_id', $application->id)->where('to_status_id', $received->id)->sole()->remarks)
        ->toBe('Received offline.');
});

test('local resolution of an archive conflict archives without requiring field payload', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create(['version' => 4]);

    app(ApplicationWriter::class)->update($application, ['actual_occupant' => 'Server occupant'], $user);
    $serverVersion = $application->fresh()->version;

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('archive', $application->public_id, $serverVersion - 1),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'conflict');

    $conflict = SyncConflict::query()->sole();

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), [
            'resolution' => 'local',
            'base_version' => $serverVersion,
        ])
        ->assertOk()
        ->assertJsonPath('status', 'resolved');

    expect($application->fresh()->trashed())->toBeTrue()
        ->and($conflict->fresh()->isOpen())->toBeFalse();
});

test('stale conflict resolution returns 409 with the fresh server copy and keeps conflict open', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $status = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $application = Application::factory()->for($status, 'applicationStatus')->create(['version' => 3]);

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('update', $application->public_id, 2, ['actual_occupant' => 'Offline occupant']),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'conflict');

    app(ApplicationWriter::class)->update($application, ['actual_occupant' => 'Newer server occupant'], $user);

    $conflict = SyncConflict::query()->sole();

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), [
            'resolution' => 'local',
            'base_version' => 3,
        ])
        ->assertStatus(409)
        ->assertJsonPath('status', 'stale')
        ->assertJsonPath('server_version', 4)
        ->assertJsonPath('application.actual_occupant', 'Newer server occupant');

    expect($conflict->fresh()->isOpen())->toBeTrue()
        ->and($application->fresh()->actual_occupant)->toBe('Newer server occupant');
});

test('update operations cannot change status outside the status change workflow', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $pending = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $received = ApplicationStatus::query()->create(['name' => 'Received by PENRO', 'sort_order' => 2, 'is_active' => true]);
    $application = Application::factory()->for($pending, 'applicationStatus')->create(['version' => 2]);
    $second = Application::factory()->for($pending, 'applicationStatus')->create(['version' => 1]);

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('update', $application->public_id, 2, [
                'application_status_id' => $received->id,
                'actual_occupant' => 'Offline occupant',
            ]),
            syncOperation('update', $second->public_id, 1, [
                'application_status_id' => $received->id,
            ]),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'applied')
        ->assertJsonPath('results.1.status', 'rejected');

    expect($application->fresh()->application_status_id)->toBe($pending->id)
        ->and($application->fresh()->actual_occupant)->toBe('Offline occupant')
        ->and($second->fresh()->application_status_id)->toBe($pending->id)
        ->and(ApplicationStatusLog::query()->where('application_id', $application->id)->count())->toBe(0)
        ->and(ApplicationStatusLog::query()->where('application_id', $second->id)->count())->toBe(0);
});

test('merged conflict resolution for update ignores application_status_id', function () {
    $user = User::factory()->create();
    ['token' => $token] = syncDeviceFor($user);
    $pending = ApplicationStatus::query()->create(['name' => 'Pending', 'sort_order' => 1, 'is_active' => true]);
    $received = ApplicationStatus::query()->create(['name' => 'Received by PENRO', 'sort_order' => 2, 'is_active' => true]);
    $application = Application::factory()->for($pending, 'applicationStatus')->create(['version' => 3]);

    $this->withToken($token)
        ->postJson(route('sync.push'), ['operations' => [
            syncOperation('update', $application->public_id, 2, [
                'actual_occupant' => 'Offline occupant',
                'application_status_id' => $received->id,
            ]),
        ]])
        ->assertOk()
        ->assertJsonPath('results.0.status', 'conflict');

    $conflict = SyncConflict::query()->sole();

    $this->withToken($token)
        ->postJson(route('sync.conflicts.resolve', $conflict->public_id), [
            'resolution' => 'merged',
            'base_version' => 3,
            'payload' => [
                'actual_occupant' => 'Merged occupant',
                'application_status_id' => $received->id,
            ],
        ])
        ->assertOk()
        ->assertJsonPath('status', 'resolved')
        ->assertJsonPath('application.actual_occupant', 'Merged occupant')
        ->assertJsonPath('application.application_status_id', $pending->id);

    expect($application->fresh()->application_status_id)->toBe($pending->id)
        ->and($application->fresh()->actual_occupant)->toBe('Merged occupant')
        ->and(ApplicationStatusLog::query()->where('application_id', $application->id)->count())->toBe(0);
});
