<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\HealthcareServiceLocationRole;
use App\Shared\Models\BaseTenantModel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HealthcareServiceLocation extends BaseTenantModel
{
    protected $table = 'master.healthcare_service_locations';

    protected $fillable = [
        'tenant_id',
        'healthcare_service_id',
        'location_id',
        'location_role',
        'is_primary',
        'is_active',
        'sort_order',
        'effective_from',
        'effective_to',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'location_role' => HealthcareServiceLocationRole::class,
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrentlyEffective(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $date = ($at ?? now())->toDateString();

        return $query
            ->where('is_active', true)
            ->where(static function (Builder $q) use ($date): void {
                $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(static function (Builder $q) use ($date): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            });
    }

    public function isCurrentlyEffective(?CarbonInterface $at = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $date = ($at ?? now())->startOfDay();

        if ($this->effective_from !== null && $this->effective_from->gt($date)) {
            return false;
        }

        if ($this->effective_to !== null && $this->effective_to->lt($date)) {
            return false;
        }

        return true;
    }

    /**
     * @return BelongsTo<HealthcareService, $this>
     */
    public function healthcareService(): BelongsTo
    {
        return $this->belongsTo(HealthcareService::class, 'healthcare_service_id');
    }

    /**
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
}
