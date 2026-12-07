<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\ManufacturerType;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Manufacturer extends BaseTenantModel
{
    protected $table = 'procurement.manufacturers';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'type',
        'satusehat_org_id',
        'country_code',
        'country',
        'bpom_code',
        'address',
        'phone',
        'email',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<VendorManufacturer, $this> */
    public function vendorManufacturers(): HasMany
    {
        return $this->hasMany(VendorManufacturer::class, 'manufacturer_id');
    }

    /** @return BelongsToMany<Vendor, $this> */
    public function vendors(): BelongsToMany
    {
        return $this->belongsToMany(
            Vendor::class,
            SchemaTable::name('procurement.vendor_manufacturers'),
            'manufacturer_id',
            'vendor_id',
        )->withPivot([
            'id',
            'tenant_id',
            'distribution_type',
            'appointment_letter_number',
            'valid_from',
            'valid_until',
            'default_discount_pct',
            'lead_time_days',
            'is_primary',
            'is_active',
            'notes',
        ])->withTimestamps();
    }

    public function typeLabel(): string
    {
        return ManufacturerType::tryFrom((string) $this->type)?->label()
            ?? ucfirst((string) $this->type);
    }
}
