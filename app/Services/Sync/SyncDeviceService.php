<?php

namespace App\Services\Sync;

use App\Models\RegisteredDevice;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Registers, renames, and revokes devices authorized for offline synchronization.
 */
final class SyncDeviceService
{
    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * @return array{device: RegisteredDevice, token: string}
     */
    public function register(User $user, string $deviceName, ?string $platform = null): array
    {
        return DB::transaction(function () use ($user, $deviceName, $platform): array {
            $device = RegisteredDevice::query()->create([
                'user_id' => $user->getKey(),
                'device_name' => trim($deviceName),
                'platform' => $platform !== null && trim($platform) !== '' ? trim($platform) : null,
                'last_seen_at' => now(),
            ]);

            $token = $device->createToken('sync-'.$device->public_id, ['sync'])->plainTextToken;

            $this->activityLogger->log(
                'device.registered',
                $device,
                "Device {$device->device_name} was registered for synchronization.",
                $user,
            );

            return ['device' => $device, 'token' => $token];
        });
    }

    public function rename(RegisteredDevice $device, string $deviceName, User $actor): RegisteredDevice
    {
        return DB::transaction(function () use ($device, $deviceName, $actor): RegisteredDevice {
            $device->forceFill(['device_name' => trim($deviceName)])->save();

            $this->activityLogger->log(
                'device.renamed',
                $device,
                "Device {$device->device_name} was renamed.",
                $actor,
            );

            return $device;
        });
    }

    public function revoke(RegisteredDevice $device, User $actor): void
    {
        DB::transaction(function () use ($device, $actor): void {
            $device->tokens()->delete();
            $device->forceFill(['revoked_at' => now()])->save();

            $this->activityLogger->log(
                'device.revoked',
                $device,
                "Device {$device->device_name} was revoked.",
                $actor,
            );
        });
    }
}
