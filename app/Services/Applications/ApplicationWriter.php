<?php

namespace App\Services\Applications;

use App\Models\Application;
use App\Models\ApplicationStatusLog;
use App\Models\User;
use App\Services\Sync\SyncChangeRecorder;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Creates and updates application records while keeping the audit trail consistent.
 */
final class ApplicationWriter
{
    public function __construct(
        private ActivityLogger $activityLogger,
        private SyncChangeRecorder $syncChangeRecorder,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor): Application
    {
        return DB::transaction(function () use ($attributes, $actor): Application {
            $application = Application::query()->create([
                ...$attributes,
                'version' => 1,
            ]);

            ApplicationStatusLog::query()->create([
                'application_id' => $application->id,
                'from_status_id' => null,
                'to_status_id' => $application->application_status_id,
                'remarks' => 'Initial status set when the application was created.',
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);

            $this->activityLogger->log(
                'application.created',
                $application,
                "Application {$application->application_number} was created.",
                $actor,
            );
            $this->syncChangeRecorder->record($application);

            return $application;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Application $application, array $attributes, User $actor): Application
    {
        return DB::transaction(function () use ($application, $attributes, $actor): Application {
            $application->fill($attributes);
            $application->version = (int) $application->version + 1;
            $application->save();

            $this->activityLogger->log(
                'application.updated',
                $application,
                "Application {$application->application_number} was updated.",
                $actor,
            );
            $this->syncChangeRecorder->record($application);

            return $application;
        });
    }
}
