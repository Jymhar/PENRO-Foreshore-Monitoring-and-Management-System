<?php

namespace App\Services\Applications;

use App\Models\Application;
use App\Models\ApplicationRemark;
use App\Models\ApplicationStatus;
use App\Models\ApplicationStatusLog;
use App\Models\User;
use App\Services\Sync\SyncChangeRecorder;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handles append-only workflow actions: status changes, notes, archiving.
 */
final class ApplicationWorkflow
{
    public function __construct(
        private ActivityLogger $activityLogger,
        private SyncChangeRecorder $syncChangeRecorder,
    ) {}

    public function changeStatus(
        Application $application,
        ApplicationStatus $toStatus,
        User $actor,
        ?string $remarks = null,
    ): ApplicationStatusLog {
        return DB::transaction(function () use ($application, $toStatus, $actor, $remarks): ApplicationStatusLog {
            $current = Application::query()
                ->with('applicationStatus')
                ->lockForUpdate()
                ->whereKey($application->getKey())
                ->firstOrFail();

            $fromStatusId = (int) $current->application_status_id;
            $fromName = $current->applicationStatus->name;

            if ($fromStatusId === $toStatus->id) {
                throw ValidationException::withMessages([
                    'newStatusId' => 'The application already has this status.',
                ]);
            }

            $log = ApplicationStatusLog::query()->create([
                'application_id' => $current->id,
                'from_status_id' => $fromStatusId,
                'to_status_id' => $toStatus->id,
                'remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);

            $current->application_status_id = $toStatus->id;
            $current->version = (int) $current->version + 1;
            $current->save();

            $this->activityLogger->log(
                'application.status_changed',
                $current,
                "Application {$current->application_number} changed from {$fromName} to {$toStatus->name}.",
                $actor,
            );
            $this->syncChangeRecorder->record($current);

            return $log;
        });
    }

    public function addRemark(Application $application, string $body, User $actor): ApplicationRemark
    {
        return DB::transaction(function () use ($application, $body, $actor): ApplicationRemark {
            $remark = ApplicationRemark::query()->create([
                'application_id' => $application->id,
                'body' => trim($body),
                'created_by' => $actor->id,
            ]);

            $this->activityLogger->log(
                'application.remark_added',
                $application,
                "A note was added to application {$application->application_number}.",
                $actor,
            );

            return $remark;
        });
    }

    public function archive(Application $application, User $actor): void
    {
        DB::transaction(function () use ($application, $actor): void {
            $application->version = (int) $application->version + 1;
            $application->save();
            $application->delete();

            $this->activityLogger->log(
                'application.archived',
                $application,
                "Application {$application->application_number} was archived.",
                $actor,
            );
            $this->syncChangeRecorder->record($application);
        });
    }

    public function restore(Application $application, User $actor): void
    {
        DB::transaction(function () use ($application, $actor): void {
            $application->restore();
            $application->version = (int) $application->version + 1;
            $application->save();

            $this->activityLogger->log(
                'application.restored',
                $application,
                "Application {$application->application_number} was restored.",
                $actor,
            );
            $this->syncChangeRecorder->record($application);
        });
    }

    public function deleteArchived(Application $application, User $actor): void
    {
        DB::transaction(function () use ($application, $actor): void {
            $record = Application::query()
                ->withTrashed()
                ->lockForUpdate()
                ->whereKey($application->getKey())
                ->firstOrFail();

            if (! $record->trashed()) {
                throw ValidationException::withMessages([
                    'application' => 'Only archived applications can be deleted permanently.',
                ]);
            }

            $this->activityLogger->log(
                'application.deleted',
                $record,
                "Application {$record->application_number} was permanently deleted.",
                $actor,
            );

            $record->forceDelete();
        });
    }
}
