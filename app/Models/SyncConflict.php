<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\SyncConflictFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'public_id',
    'device_id',
    'application_id',
    'base_version',
    'server_version',
    'local_payload',
    'server_payload',
    'status',
    'resolution',
    'resolved_by',
    'resolved_at',
])]
class SyncConflict extends Model
{
    /** @use HasFactory<SyncConflictFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_version' => 'integer',
            'server_version' => 'integer',
            'local_payload' => 'array',
            'server_payload' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * @return BelongsTo<RegisteredDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(RegisteredDevice::class, 'device_id');
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
