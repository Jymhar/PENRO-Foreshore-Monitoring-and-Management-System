<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\SyncLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'public_id',
    'device_id',
    'direction',
    'status',
    'records_pushed',
    'records_pulled',
    'conflicts',
    'error_message',
    'started_at',
    'finished_at',
])]
class SyncLog extends Model
{
    /** @use HasFactory<SyncLogFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'records_pushed' => 'integer',
            'records_pulled' => 'integer',
            'conflicts' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RegisteredDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(RegisteredDevice::class, 'device_id');
    }
}
