<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\ApplicationStatusLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'public_id',
    'application_id',
    'from_status_id',
    'to_status_id',
    'remarks',
    'changed_by',
    'changed_at',
])]
class ApplicationStatusLog extends Model
{
    /** @use HasFactory<ApplicationStatusLogFactory> */
    use HasFactory, HasPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<ApplicationStatus, $this>
     */
    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(ApplicationStatus::class, 'from_status_id');
    }

    /**
     * @return BelongsTo<ApplicationStatus, $this>
     */
    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(ApplicationStatus::class, 'to_status_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
