<?php

namespace App\Services\Sync;

use App\Models\Application;
use App\Models\ApplicationStatus;
use App\Models\RegisteredDevice;
use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncLog;
use App\Models\SyncOperation;
use App\Models\User;
use App\Services\Applications\ApplicationWorkflow;
use App\Services\Applications\ApplicationWriter;
use App\Support\ActivityLogger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Implements the versioned pull/push protocol and conflict resolution for devices.
 */
final class SyncService
{
    public function __construct(
        private readonly SyncSerializer $serializer,
        private readonly ApplicationWriter $writer,
        private readonly ApplicationWorkflow $workflow,
        private readonly ActivityLogger $activityLogger,
        private readonly SyncChangeRecorder $changeRecorder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function pull(RegisteredDevice $device, ?string $cursor = null, int $limit = 500): array
    {
        $startedAt = now();
        $afterId = $this->parseCursor($cursor);
        $limit = max(1, min($limit, 1000));

        $this->changeRecorder->backfill();

        $rows = SyncChange::query()
            ->with('application')
            ->when($afterId !== null, fn (Builder $query): Builder => $query->where('id', '>', $afterId))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $rows->count() > $limit;
        $page = $rows->take($limit)->values();

        $latestByApplication = [];

        foreach ($page as $change) {
            $latestByApplication[$change->application_id] = $change;
        }

        $lastChange = $page->last();
        $nextCursor = $lastChange instanceof SyncChange
            ? $this->encodeCursor((int) $lastChange->id)
            : $cursor;

        $applications = [];

        foreach ($latestByApplication as $change) {
            $application = $change->application;

            if ($application instanceof Application) {
                $applications[] = $this->serializer->application($application);
            }
        }

        $lookups = $this->serializer->lookups();

        $device->forceFill(['last_sync_at' => now()])->save();

        $this->logSync(
            $device,
            'pull',
            'completed',
            0,
            count($applications),
            0,
            null,
            $startedAt,
        );

        return [
            'applications' => $applications,
            'cursor' => $nextCursor,
            'has_more' => $hasMore,
            'lookups' => $lookups,
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $operations
     * @return array<string, mixed>
     */
    public function push(RegisteredDevice $device, User $actor, array $operations): array
    {
        $startedAt = now();
        $results = [];
        $applied = 0;
        $conflicts = 0;
        $rejected = 0;
        $errors = [];

        try {
            foreach ($operations as $operation) {
                $result = $this->processOperation($device, $actor, $operation);
                $results[] = $result;

                $status = $result['status'];
                $applied += in_array($status, ['applied', 'duplicate'], true) ? 1 : 0;
                $conflicts += $status === 'conflict' ? 1 : 0;
                $rejected += $status === 'rejected' ? 1 : 0;

                if ($status === 'rejected') {
                    $errors[] = $result['message'] ?? 'Operation rejected.';
                }
            }
        } catch (Throwable $exception) {
            $this->logSync(
                $device,
                'push',
                'failed',
                $applied,
                0,
                $conflicts,
                $exception->getMessage(),
                $startedAt,
            );

            throw $exception;
        }

        $device->forceFill(['last_sync_at' => now()])->save();

        $this->logSync(
            $device,
            'push',
            $conflicts > 0 || $rejected > 0 ? 'partial' : 'completed',
            $applied,
            0,
            $conflicts,
            $errors !== [] ? implode('; ', $errors) : null,
            $startedAt,
        );

        return [
            'results' => $results,
            'summary' => [
                'applied' => $applied,
                'conflicts' => $conflicts,
                'rejected' => $rejected,
            ],
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function openConflicts(RegisteredDevice $device): array
    {
        return SyncConflict::query()
            ->with('application')
            ->where('device_id', $device->getKey())
            ->where('status', 'open')
            ->latest()
            ->get()
            ->map(fn (SyncConflict $conflict): array => $this->serializeConflict($conflict))
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function resolveConflict(RegisteredDevice $device, User $actor, SyncConflict $conflict, array $input): array
    {
        if ($conflict->device_id !== $device->getKey() || $conflict->status !== 'open') {
            throw ValidationException::withMessages([
                'conflict' => 'This conflict is not open for this device.',
            ]);
        }

        $validated = Validator::make($input, [
            'resolution' => ['required', Rule::in(['server', 'local', 'merged'])],
            'base_version' => ['required_if:resolution,local,merged', 'integer', 'min:1'],
            'payload' => ['required_if:resolution,merged', 'array'],
            'payload.*' => ['nullable'],
        ])->validate();

        $application = $conflict->application;

        if (! $application instanceof Application) {
            throw ValidationException::withMessages([
                'conflict' => 'The underlying application no longer exists.',
            ]);
        }

        $resolution = $validated['resolution'];

        return DB::transaction(function () use ($actor, $conflict, $application, $resolution, $validated): array {
            $current = Application::query()
                ->withTrashed()
                ->lockForUpdate()
                ->whereKey($application->getKey())
                ->firstOrFail();

            if ($resolution !== 'server') {
                if ((int) $validated['base_version'] !== (int) $current->version) {
                    return [
                        'status' => 'stale',
                        'message' => 'The server version changed while the conflict was open.',
                        'server_version' => (int) $current->version,
                        'application' => $this->serializer->application($current),
                    ];
                }

                $payload = $resolution === 'merged'
                    ? $validated['payload']
                    : ($conflict->local_payload['payload'] ?? []);

                $localOperation = (string) ($conflict->local_payload['operation'] ?? 'update');

                if ($localOperation === 'archive' && $resolution === 'local') {
                    if ($current->trashed()) {
                        $current = $this->writer->update($current, [], $actor);
                    } else {
                        $this->workflow->archive($current, $actor);
                        $current->refresh();
                    }
                } elseif ($localOperation === 'restore' && $resolution === 'local') {
                    if ($current->trashed()) {
                        $this->workflow->restore($current, $actor);
                        $current->refresh();
                    } else {
                        $current = $this->writer->update($current, [], $actor);
                    }
                } elseif ($localOperation === 'status_change') {
                    $current = $this->resolveStatusChangeConflict($current, $payload, $actor);
                } else {
                    $fields = array_intersect_key($payload, $this->fieldUpdateRules());

                    if ($fields === []) {
                        throw ValidationException::withMessages([
                            'payload' => 'No application fields were supplied for this resolution.',
                        ]);
                    }

                    Validator::make($fields, $this->fieldUpdateRules())->validate();
                    $current = $this->writer->update($current, $this->normalizeAttributes($fields), $actor);
                }
            }

            $conflict->forceFill([
                'status' => 'resolved',
                'resolution' => $resolution,
                'resolved_by' => $actor->getKey(),
                'resolved_at' => now(),
            ])->save();

            $this->activityLogger->log(
                'sync.conflict_resolved',
                $current,
                "Sync conflict resolved with the {$resolution} version.",
                $actor,
            );

            return [
                'status' => 'resolved',
                'resolution' => $resolution,
                'application' => $this->serializer->application($current),
                'conflict' => $this->serializeConflict($conflict->refresh()),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveStatusChangeConflict(Application $current, array $payload, User $actor): Application
    {
        $validated = Validator::make($payload, [
            'application_status_id' => ['required', 'integer', Rule::exists('application_statuses', 'id')],
            'remarks' => ['nullable', 'string', 'max:65535'],
        ])->validate();

        $statusId = (int) $validated['application_status_id'];

        if ((int) $current->application_status_id === $statusId) {
            return $this->writer->update($current, [], $actor);
        }

        $status = ApplicationStatus::query()->findOrFail($statusId);
        $this->workflow->changeStatus($current, $status, $actor, $validated['remarks'] ?? null);

        return $current->refresh();
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function processOperation(RegisteredDevice $device, User $actor, array $operation): array
    {
        $validator = Validator::make($operation, [
            'operation_id' => ['required', 'string', 'max:64'],
            'entity' => ['required', Rule::in(['application'])],
            'operation' => ['required', Rule::in(['create', 'update', 'archive', 'restore', 'status_change'])],
            'public_id' => ['required', 'string', 'size:26', 'regex:/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/i'],
            'base_version' => ['nullable', 'integer', 'min:0'],
            'payload' => ['present', 'array'],
        ]);

        if ($validator->fails()) {
            return [
                'operation_id' => is_string($operation['operation_id'] ?? null) ? $operation['operation_id'] : null,
                'status' => 'rejected',
                'message' => 'The operation payload is invalid.',
                'errors' => $validator->errors()->toArray(),
            ];
        }

        $validated = $validator->validated();
        $operationId = $validated['operation_id'];

        $existing = SyncOperation::query()->where('operation_id', $operationId)->first();

        if ($existing !== null) {
            return [
                ...(array) $existing->response,
                'replayed' => true,
            ];
        }

        $result = match ($validated['operation']) {
            'create' => $this->applyCreate($device, $actor, $validated),
            'update' => $this->applyUpdate($device, $actor, $validated),
            'archive' => $this->applyArchive($device, $actor, $validated),
            'restore' => $this->applyRestore($device, $actor, $validated),
            'status_change' => $this->applyStatusChange($device, $actor, $validated),
        };

        if (($result['record_operation'] ?? true) === true) {
            $applicationId = isset($result['application']['id']) ? (int) $result['application']['id'] : null;
            unset($result['record_operation']);

            SyncOperation::query()->create([
                'operation_id' => $operationId,
                'device_id' => $device->getKey(),
                'user_id' => $actor->getKey(),
                'entity' => 'application',
                'operation' => $validated['operation'],
                'public_id' => $validated['public_id'],
                'application_id' => $applicationId,
                'result' => $result['status'],
                'response' => $result,
            ]);
        } else {
            unset($result['record_operation']);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function applyCreate(RegisteredDevice $device, User $actor, array $operation): array
    {
        $existing = Application::query()->withTrashed()->where('public_id', $operation['public_id'])->first();

        if ($existing instanceof Application) {
            return [
                'operation_id' => $operation['operation_id'],
                'status' => 'duplicate',
                'message' => 'An application with this public_id already exists.',
                'application' => $this->serializer->application($existing),
            ];
        }

        $rules = $this->applicationRules(true);
        $payload = $operation['payload'];
        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return [
                'operation_id' => $operation['operation_id'],
                'status' => 'rejected',
                'message' => 'The application payload failed validation.',
                'errors' => $validator->errors()->toArray(),
            ];
        }

        $attributes = $this->normalizeAttributes($validator->validated());
        $attributes['public_id'] = $operation['public_id'];

        $application = DB::transaction(fn (): Application => $this->writer->create($attributes, $actor));

        return [
            'operation_id' => $operation['operation_id'],
            'status' => 'applied',
            'application' => $this->serializer->application($application),
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function applyUpdate(RegisteredDevice $device, User $actor, array $operation): array
    {
        return DB::transaction(function () use ($device, $actor, $operation): array {
            $current = Application::query()
                ->withTrashed()
                ->lockForUpdate()
                ->where('public_id', $operation['public_id'])
                ->first();

            if (! $current instanceof Application) {
                return $this->reject($operation, 'The application does not exist on the server.', 'public_id');
            }

            $conflict = $this->conflictIfStale($device, $current, $operation);

            if ($conflict !== null) {
                return $conflict;
            }

            $rules = $this->fieldUpdateRules();
            $fields = array_intersect_key($operation['payload'], $rules);

            if ($fields === []) {
                return $this->reject($operation, 'No application fields were supplied.', 'payload');
            }

            $validator = Validator::make($fields, $rules);

            if ($validator->fails()) {
                return [
                    'operation_id' => $operation['operation_id'],
                    'status' => 'rejected',
                    'message' => 'The application payload failed validation.',
                    'errors' => $validator->errors()->toArray(),
                ];
            }

            $updated = $this->writer->update($current, $this->normalizeAttributes($validator->validated()), $actor);

            return [
                'operation_id' => $operation['operation_id'],
                'status' => 'applied',
                'application' => $this->serializer->application($updated),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function applyArchive(RegisteredDevice $device, User $actor, array $operation): array
    {
        return DB::transaction(function () use ($device, $actor, $operation): array {
            $current = Application::query()
                ->withTrashed()
                ->lockForUpdate()
                ->where('public_id', $operation['public_id'])
                ->first();

            if (! $current instanceof Application) {
                return $this->reject($operation, 'The application does not exist on the server.', 'public_id');
            }

            if ($current->trashed()) {
                return [
                    'operation_id' => $operation['operation_id'],
                    'status' => 'duplicate',
                    'message' => 'The application is already archived.',
                    'application' => $this->serializer->application($current),
                ];
            }

            $conflict = $this->conflictIfStale($device, $current, $operation);

            if ($conflict !== null) {
                return $conflict;
            }

            $this->workflow->archive($current, $actor);

            return [
                'operation_id' => $operation['operation_id'],
                'status' => 'applied',
                'application' => $this->serializer->application($current->refresh()),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function applyRestore(RegisteredDevice $device, User $actor, array $operation): array
    {
        return DB::transaction(function () use ($device, $actor, $operation): array {
            $current = Application::query()
                ->withTrashed()
                ->lockForUpdate()
                ->where('public_id', $operation['public_id'])
                ->first();

            if (! $current instanceof Application) {
                return $this->reject($operation, 'The application does not exist on the server.', 'public_id');
            }

            $conflict = $this->conflictIfStale($device, $current, $operation, true);

            if ($conflict !== null) {
                return $conflict;
            }

            if (! $current->trashed()) {
                return [
                    'operation_id' => $operation['operation_id'],
                    'status' => 'duplicate',
                    'message' => 'The application is already active.',
                    'application' => $this->serializer->application($current),
                ];
            }

            $this->workflow->restore($current, $actor);

            return [
                'operation_id' => $operation['operation_id'],
                'status' => 'applied',
                'application' => $this->serializer->application($current->refresh()),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function applyStatusChange(RegisteredDevice $device, User $actor, array $operation): array
    {
        return DB::transaction(function () use ($device, $actor, $operation): array {
            $current = Application::query()
                ->withTrashed()
                ->lockForUpdate()
                ->where('public_id', $operation['public_id'])
                ->first();

            if (! $current instanceof Application) {
                return $this->reject($operation, 'The application does not exist on the server.', 'public_id');
            }

            $conflict = $this->conflictIfStale($device, $current, $operation);

            if ($conflict !== null) {
                return $conflict;
            }

            $validator = Validator::make($operation['payload'], [
                'application_status_id' => ['required', 'integer', Rule::exists('application_statuses', 'id')],
                'remarks' => ['nullable', 'string', 'max:65535'],
            ]);

            if ($validator->fails()) {
                return [
                    'operation_id' => $operation['operation_id'],
                    'status' => 'rejected',
                    'message' => 'The status change payload failed validation.',
                    'errors' => $validator->errors()->toArray(),
                ];
            }

            $status = ApplicationStatus::query()->findOrFail($validator->validated()['application_status_id']);

            if ((int) $current->application_status_id === $status->id) {
                return [
                    'operation_id' => $operation['operation_id'],
                    'status' => 'duplicate',
                    'message' => 'The application already has this status.',
                    'application' => $this->serializer->application($current),
                ];
            }

            $this->workflow->changeStatus(
                $current,
                $status,
                $actor,
                $validator->validated()['remarks'] ?? null,
            );

            return [
                'operation_id' => $operation['operation_id'],
                'status' => 'applied',
                'application' => $this->serializer->application($current->refresh()),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>|null
     */
    private function conflictIfStale(RegisteredDevice $device, Application $current, array $operation, bool $allowTrashed = false): ?array
    {
        $baseVersion = $operation['base_version'] ?? null;

        if ($baseVersion !== null && (int) $baseVersion === (int) $current->version && ($allowTrashed || ! $current->trashed())) {
            return null;
        }

        $conflict = SyncConflict::query()->create([
            'device_id' => $device->getKey(),
            'application_id' => $current->getKey(),
            'base_version' => (int) ($baseVersion ?? 0),
            'server_version' => (int) $current->version,
            'local_payload' => $operation,
            'server_payload' => $this->serializer->application($current),
            'status' => 'open',
        ]);

        return [
            'operation_id' => $operation['operation_id'],
            'status' => 'conflict',
            'message' => 'The server has a newer version of this application.',
            'conflict_public_id' => $conflict->public_id,
            'conflict' => $this->serializeConflict($conflict),
            'application' => $this->serializer->application($current),
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function reject(array $operation, string $message, string $field): array
    {
        return [
            'operation_id' => $operation['operation_id'],
            'status' => 'rejected',
            'message' => $message,
            'errors' => [$field => [$message]],
        ];
    }

    /**
     * Update rules excluding status so status history stays append-only through status_change.
     *
     * @return array<string, array<int, mixed>>
     */
    private function fieldUpdateRules(): array
    {
        $rules = $this->applicationRules(false);
        unset($rules['application_status_id']);

        return $rules;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function applicationRules(bool $creating): array
    {
        $required = $creating ? ['required'] : ['sometimes', 'required'];

        return [
            'application_number' => [...$required, 'string', 'max:100'],
            'application_type' => ['nullable', 'string', Rule::in(['FLA', 'MLA'])],
            'actual_use' => ['nullable', 'string', 'max:255'],
            'actual_occupant' => ['nullable', 'string', 'max:255'],
            'total_land_area' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'market_zonal_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'improvement_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'barangay_id' => ['nullable', 'integer', Rule::exists('barangays', 'id')],
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')],
            'cenro_id' => ['nullable', 'integer', Rule::exists('cenros', 'id')],
            'date_of_application' => ['nullable', 'date'],
            'date_received_by_penro' => ['nullable', 'date'],
            'date_released_by_penro' => ['nullable', 'date'],
            'date_received_by_ro' => ['nullable', 'date'],
            'date_approved_appraisal' => ['nullable', 'date'],
            'approved_provisional_permit' => ['nullable', 'string', 'max:255'],
            'provisional_permit_number' => ['nullable', 'string', 'max:100'],
            'annual_rental' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'application_status_id' => [...$required, 'integer', Rule::exists('application_statuses', 'id')],
            'source_year' => [...$required, 'integer', 'min:1900', 'max:2100'],
            'source_sheet' => ['nullable', 'string', 'max:50'],
            'source_row' => ['nullable', 'integer', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:65535'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizeAttributes(array $attributes): array
    {
        foreach ($attributes as $key => $value) {
            if (is_string($value)) {
                $attributes[$key] = trim($value) === '' ? null : trim($value);
            }
        }

        return $attributes;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeConflict(SyncConflict $conflict): array
    {
        return [
            'public_id' => $conflict->public_id,
            'application_public_id' => $conflict->application?->public_id,
            'base_version' => (int) $conflict->base_version,
            'server_version' => (int) $conflict->server_version,
            'local_payload' => $conflict->local_payload,
            'server_payload' => $conflict->server_payload,
            'status' => $conflict->status,
            'resolution' => $conflict->resolution,
            'created_at' => $conflict->created_at?->toIso8601String(),
            'resolved_at' => $conflict->resolved_at?->toIso8601String(),
        ];
    }

    private function parseCursor(?string $cursor): ?int
    {
        if ($cursor === null || trim($cursor) === '') {
            return null;
        }

        $decoded = base64_decode($cursor, true);
        $json = $decoded !== false ? json_decode($decoded, true) : null;

        if (is_array($json) && isset($json['id']) && is_int($json['id']) && $json['id'] >= 0) {
            return $json['id'];
        }

        if (ctype_digit($cursor)) {
            return (int) $cursor;
        }

        throw ValidationException::withMessages(['cursor' => 'The sync cursor is invalid.']);
    }

    private function encodeCursor(int $changeId): string
    {
        return base64_encode((string) json_encode(['id' => $changeId]));
    }

    private function logSync(
        RegisteredDevice $device,
        string $direction,
        string $status,
        int $pushed,
        int $pulled,
        int $conflicts,
        ?string $error,
        CarbonInterface $startedAt,
    ): void {
        SyncLog::query()->create([
            'device_id' => $device->getKey(),
            'direction' => $direction,
            'status' => $status,
            'records_pushed' => $pushed,
            'records_pulled' => $pulled,
            'conflicts' => $conflicts,
            'error_message' => $error,
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);
    }
}
