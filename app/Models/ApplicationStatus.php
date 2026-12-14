<?php

namespace App\Models;

use Database\Factories\ApplicationStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read int|null $applications_count
 */
#[Fillable(['name', 'description', 'sort_order', 'is_active'])]
class ApplicationStatus extends Model
{
    /** @use HasFactory<ApplicationStatusFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Application, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @return HasMany<ApplicationStatusLog, $this>
     */
    public function statusLogsFrom(): HasMany
    {
        return $this->hasMany(ApplicationStatusLog::class, 'from_status_id');
    }

    /**
     * @return HasMany<ApplicationStatusLog, $this>
     */
    public function statusLogsTo(): HasMany
    {
        return $this->hasMany(ApplicationStatusLog::class, 'to_status_id');
    }
}
