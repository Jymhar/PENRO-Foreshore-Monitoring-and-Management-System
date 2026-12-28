<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ResolveDeviceToken;
use App\Models\RegisteredDevice;
use App\Models\SyncConflict;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\Sync\SyncDeviceService;
use App\Services\Sync\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Device-scoped synchronization endpoints under /api/v1/sync.
 */
final class SyncController extends Controller
{
    public function registerDevice(Request $request, SyncDeviceService $service): JsonResponse
    {
        $validated = $request->validate([
            'device_name' => ['required', 'string', 'max:100'],
            'platform' => ['nullable', 'string', 'max:50'],
        ]);

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $registration = $service->register(
            $user,
            $validated['device_name'],
            $validated['platform'] ?? null,
        );

        return response()->json([
            'device' => $this->serializeDevice($registration['device']),
        ], 201)->withCookie($this->deviceCookie($request, $registration['token']));
    }

    public function device(Request $request): JsonResponse
    {
        $device = $this->activeDevice($request);

        return response()->json([
            'device' => $this->serializeDevice($device),
            'open_conflicts' => SyncConflict::query()
                ->where('device_id', $device->getKey())
                ->where('status', 'open')
                ->count(),
            'last_sync' => SyncLog::query()
                ->where('device_id', $device->getKey())
                ->latest('finished_at')
                ->first(['direction', 'status', 'records_pushed', 'records_pulled', 'conflicts', 'finished_at']),
        ]);
    }

    public function renameDevice(Request $request, SyncDeviceService $service): JsonResponse
    {
        $validated = $request->validate([
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $device = $service->rename(
            $this->activeDevice($request),
            $validated['device_name'],
            $this->activeUser($request),
        );

        return response()->json(['device' => $this->serializeDevice($device)]);
    }

    public function revokeDevice(Request $request, SyncDeviceService $service): JsonResponse
    {
        $service->revoke($this->activeDevice($request), $this->activeUser($request));

        return response()->json(['message' => 'Device revoked.'])
            ->withCookie(Cookie::forget(ResolveDeviceToken::COOKIE_NAME));
    }

    public function pull(Request $request, SyncService $service): JsonResponse
    {
        $validated = $request->validate([
            'cursor' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        return response()->json($service->pull(
            $this->activeDevice($request),
            $validated['cursor'] ?? null,
            (int) ($validated['limit'] ?? 500),
        ));
    }

    public function push(Request $request, SyncService $service): JsonResponse
    {
        $validated = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:50'],
            'operations.*' => ['required', 'array'],
        ]);

        return response()->json($service->push(
            $this->activeDevice($request),
            $this->activeUser($request),
            array_values($validated['operations']),
        ));
    }

    public function conflicts(Request $request, SyncService $service): JsonResponse
    {
        return response()->json([
            'conflicts' => $service->openConflicts($this->activeDevice($request)),
        ]);
    }

    public function resolveConflict(Request $request, SyncConflict $conflict, SyncService $service): JsonResponse
    {
        $result = $service->resolveConflict(
            $this->activeDevice($request),
            $this->activeUser($request),
            $conflict,
            $request->all(),
        );

        if (($result['status'] ?? null) === 'stale') {
            return response()->json($result, 409);
        }

        return response()->json($result);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDevice(RegisteredDevice $device): array
    {
        return [
            'public_id' => $device->public_id,
            'name' => $device->device_name,
            'platform' => $device->platform,
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'last_sync_at' => $device->last_sync_at?->toIso8601String(),
            'revoked_at' => $device->revoked_at?->toIso8601String(),
        ];
    }

    private function activeDevice(Request $request): RegisteredDevice
    {
        $device = $request->attributes->get('syncDevice');
        abort_unless($device instanceof RegisteredDevice, 401);

        return $device;
    }

    private function activeUser(Request $request): User
    {
        $user = $request->attributes->get('syncUser');
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function deviceCookie(Request $request, string $token): SymfonyCookie
    {
        return Cookie::make(
            ResolveDeviceToken::COOKIE_NAME,
            $token,
            60 * 24 * 365,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'Lax',
        );
    }
}
