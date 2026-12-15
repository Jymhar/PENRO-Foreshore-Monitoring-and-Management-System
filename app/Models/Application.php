<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'public_id',
    'application_number',
    'application_type',
    'actual_use',
    'actual_occupant',
    'total_land_area',
    'market_zonal_value',
    'improvement_value',
    'barangay_id',
    'municipality_id',
    'cenro_id',
    'date_of_application',
    'date_received_by_penro',
    'date_released_by_penro',
    'date_received_by_ro',
    'date_approved_appraisal',
    'approved_provisional_permit',
    'provisional_permit_number',
    'annual_rental',
    'application_status_id',
    'remarks',
    'source_year',
    'source_sheet',
    'source_row',
    'version',
])]
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'total_land_area' => 'decimal:2',
            'market_zonal_value' => 'decimal:2',
            'improvement_value' => 'decimal:2',
            'annual_rental' => 'decimal:2',
            'date_of_application' => 'date',
            'date_received_by_penro' => 'date',
            'date_released_by_penro' => 'date',
            'date_received_by_ro' => 'date',
            'date_approved_appraisal' => 'date',
            'source_year' => 'integer',
            'source_row' => 'integer',
            'version' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function sourceYearLabel(): string
    {
        return $this->source_year !== null
            ? 'CY '.$this->source_year
            : 'Source year not recorded';
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsTo<Cenro, $this>
     */
    public function cenro(): BelongsTo
    {
        return $this->belongsTo(Cenro::class);
    }

    /**
     * @return BelongsTo<ApplicationStatus, $this>
     */
    public function applicationStatus(): BelongsTo
    {
        return $this->belongsTo(ApplicationStatus::class);
    }

    /**
     * @return HasMany<ApplicationStatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(ApplicationStatusLog::class)->latest('changed_at');
    }

    /**
     * @return HasMany<ApplicationRemark, $this>
     */
    public function remarks(): HasMany
    {
        return $this->hasMany(ApplicationRemark::class)->latest();
    }

    /**
     * @return HasMany<SyncConflict, $this>
     */
    public function syncConflicts(): HasMany
    {
        return $this->hasMany(SyncConflict::class);
    }
}
