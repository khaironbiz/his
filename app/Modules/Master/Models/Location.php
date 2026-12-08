<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\WardEncounterClass;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends BaseTenantModel
{
    protected $table = 'master.locations';

    protected $fillable = [
        'tenant_id', 'parent_id', 'organization_id', 'room_tariff_id', 'code', 'name', 'description',
        'physical_type', 'encounter_class', 'mode', 'fhir_status', 'operational_status', 'status',
        'fhir_id', 'longitude', 'latitude', 'altitude', 'phone', 'email', 'fhir_payload',
    ];

    protected function casts(): array
    {
        return [
            'physical_type' => FhirLocationPhysicalType::class,
            'encounter_class' => WardEncounterClass::class,
            'operational_status' => FhirLocationOperationalStatus::class,
            'fhir_payload' => 'array',
            'longitude' => 'float',
            'latitude' => 'float',
            'altitude' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsToMany<HealthcareService, $this>
     */
    public function healthcareServices(): BelongsToMany
    {
        return $this->belongsToMany(
            HealthcareService::class,
            SchemaTable::name('master.healthcare_service_locations'),
            'location_id',
            'healthcare_service_id',
        )
            ->withPivot([
                'id',
                'location_role',
                'is_primary',
                'is_active',
                'sort_order',
                'effective_from',
                'effective_to',
                'notes',
            ])
            ->withTimestamps();
    }

    /**
     * @return HasMany<HealthcareServiceLocation, $this>
     */
    public function serviceLocations(): HasMany
    {
        return $this->hasMany(HealthcareServiceLocation::class, 'location_id')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order');
    }

    /**
     * Resolve the room (`physical_type = 'ro'`) that governs this location's inpatient tariff.
     * - For a Room (`ro`), it is the room itself (each room has at most one tariff).
     * - For a Bed (`bd`), it walks up `parent` to the enclosing Room so bed price always follows the room's price.
     * - For other location types (`si`, `bu`, `lvl`, `wa`, `area`), returns null.
     */
    public function effectiveRoomLocation(): ?self
    {
        if ($this->physical_type === FhirLocationPhysicalType::RO) {
            return $this;
        }

        if ($this->physical_type !== FhirLocationPhysicalType::BD) {
            return null;
        }

        $cursor = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();
        $depth = 0;

        while ($cursor !== null && $depth < 5) {
            if ($cursor->physical_type === FhirLocationPhysicalType::RO) {
                return $cursor;
            }

            $cursor = $cursor->relationLoaded('parent') ? $cursor->parent : $cursor->parent()->first();
            $depth++;
        }

        return null;
    }

    /**
     * Effective inpatient room tariff UUID (direct for Room, inherited from parent Room for Bed).
     */
    public function effectiveRoomTariffId(): ?string
    {
        return $this->effectiveRoomLocation()?->room_tariff_id;
    }

    /**
     * Resolve the enclosing Ward (`physical_type = 'wa'`) for this location.
     * - For a Ward (`wa`), returns itself.
     * - For a Room (`ro`), Bed (`bd`), or Area (`area`), walks up `parent` to the enclosing Ward.
     */
    public function effectiveWardLocation(): ?self
    {
        if ($this->physical_type === FhirLocationPhysicalType::WA) {
            return $this;
        }

        if (! in_array($this->physical_type, [
            FhirLocationPhysicalType::RO,
            FhirLocationPhysicalType::BD,
            FhirLocationPhysicalType::AREA,
        ], true)) {
            return null;
        }

        $cursor = $this->relationLoaded('parent') ? $this->parent : $this->parent()->first();
        $depth = 0;

        while ($cursor !== null && $depth < 6) {
            if ($cursor->physical_type === FhirLocationPhysicalType::WA) {
                return $cursor;
            }

            $cursor = $cursor->relationLoaded('parent') ? $cursor->parent : $cursor->parent()->first();
            $depth++;
        }

        return null;
    }

    /**
     * Effective Ward encounter class (`RJ`, `RI`, `IGD`): direct on Ward, inherited by child Rooms & Beds.
     */
    public function effectiveEncounterClass(): ?WardEncounterClass
    {
        return $this->effectiveWardLocation()?->encounter_class;
    }
}
