<?php

namespace App\Services\Sync;

use App\Models\Application;
use App\Models\SyncChange;
use Illuminate\Support\Facades\DB;

/**
 * Maintains a monotonic change log used as the pull cursor for devices.
 */
final class SyncChangeRecorder
{
    public function record(Application $application): SyncChange
    {
        return SyncChange::query()->create([
            'application_id' => $application->getKey(),
            'version' => (int) $application->version,
            'deleted_at' => $application->deleted_at,
        ]);
    }

    /**
     * Populates the change log once for records created before sync was enabled.
     */
    public function backfill(): void
    {
        if (SyncChange::query()->exists()) {
            return;
        }

        DB::transaction(function (): void {
            Application::query()
                ->withTrashed()
                ->orderBy('id')
                ->chunkById(200, function ($applications): void {
                    foreach ($applications as $application) {
                        $this->record($application);
                    }
                });
        });
    }
}
