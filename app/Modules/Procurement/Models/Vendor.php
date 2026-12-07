<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Models;

use App\Modules\Procurement\Domain\Enums\VendorType;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends BaseTenantModel
{
    protected $table = 'procurement.vendors';

    protected $fillable = [
        'tenant_id',
        'code',
        'name',
        'type',
        'npwp',
        'nib',
        'pbf_license_number',
        'pbf_license_expired_at',
        'cdob_certificate_number',
        'cdob_expired_at',
        'pharmacist_name',
        'pharmacist_sipa',
        'address',
        'city',
        'province',
        'phone',
        'email',
        'contact_person_name',
        'contact_person_phone',
        'payment_term_days',
        'bank_name',
        'bank_account_number',
        'bank_account_holder',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'pbf_license_expired_at' => 'date',
            'cdob_expired_at' => 'date',
            'payment_term_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<VendorManufacturer, $this> */
    public function vendorManufacturers(): HasMany
    {
        return $this->hasMany(VendorManufacturer::class, 'vendor_id');
    }

    /** @return BelongsToMany<Manufacturer, $this> */
    public function manufacturers(): BelongsToMany
    {
        return $this->belongsToMany(
            Manufacturer::class,
            SchemaTable::name('procurement.vendor_manufacturers'),
            'vendor_id',
            'manufacturer_id',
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

    /** @return HasMany<PurchaseOrder, $this> */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'vendor_id');
    }

    public function typeLabel(): string
    {
        return VendorType::tryFrom((string) $this->type)?->label()
            ?? strtoupper((string) $this->type);
    }

    public function shortTypeLabel(): string
    {
        return VendorType::tryFrom((string) $this->type)?->shortLabel()
            ?? strtoupper((string) $this->type);
    }

    /**
     * Status legalitas izin PBF / CDOB: 'valid' | 'expiring' | 'expired' | 'inactive'
     */
    public function licenseStatus(): string
    {
        if (! $this->is_active) {
            return 'inactive';
        }

        $today = CarbonImmutable::today();
        $warnDate = $today->addDays(60);

        $dates = array_filter([
            $this->pbf_license_expired_at,
            $this->cdob_expired_at,
        ]);

        foreach ($dates as $date) {
            if ($date->lt($today)) {
                return 'expired';
            }
        }

        foreach ($dates as $date) {
            if ($date->lte($warnDate)) {
                return 'expiring';
            }
        }

        return 'valid';
    }

    public function isEligibleForOrder(): bool
    {
        return ! in_array($this->licenseStatus(), ['inactive', 'expired'], true);
    }
}
