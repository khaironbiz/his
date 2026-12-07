<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\VendorDistributionType;
use App\Shared\Models\BaseTenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorManufacturer extends BaseTenantModel
{
    protected $table = 'procurement.vendor_manufacturers';

    protected $fillable = [
        'tenant_id',
        'vendor_id',
        'manufacturer_id',
        'distribution_type',
        'appointment_letter_number',
        'valid_from',
        'valid_until',
        'default_discount_pct',
        'lead_time_days',
        'is_primary',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_until' => 'date',
            'default_discount_pct' => 'float',
            'lead_time_days' => 'integer',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    /** @return BelongsTo<Manufacturer, $this> */
    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class, 'manufacturer_id');
    }

    public function distributionTypeLabel(): string
    {
        return VendorDistributionType::tryFrom((string) $this->distribution_type)?->label()
            ?? ucfirst((string) $this->distribution_type);
    }

    public function isCurrentlyValid(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $today = CarbonImmutable::today();

        if ($this->valid_from !== null && $this->valid_from->gt($today)) {
            return false;
        }

        if ($this->valid_until !== null && $this->valid_until->lt($today)) {
            return false;
        }

        return true;
    }
}
