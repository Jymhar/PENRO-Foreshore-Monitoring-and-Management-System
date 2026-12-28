<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'operation_id',
    'device_id',
    'user_id',
    'entity',
    'operation',
    'public_id',
    'application_id',
    'result',
    'response',
])]
class SyncOperation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response' => 'array',
        ];
    }

    /**
     * @return BelongsTo<RegisteredDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(RegisteredDevice::class);
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
