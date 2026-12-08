<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Billing\Models\Tariff;
use App\Modules\Master\Domain\DTOs\SaveLocationDto;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\WardEncounterClass;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['admin', 'org_manager']) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var Location|null $current */
        $current = $this->route('location');

        return [
            'organization_id' => ['nullable', 'uuid', Rule::exists(Organization::class, 'id')->where('tenant_id', $tenantId)],
            'parent_id' => ['nullable', 'uuid', Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId)],
            'room_tariff_id' => ['nullable', 'uuid', Rule::exists(Tariff::class, 'id')->where('tenant_id', $tenantId)],
            'code' => [
                'required',
                'string',
                'max:48',
                Rule::unique(Location::class, 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($current?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'physical_type' => ['required', Rule::enum(FhirLocationPhysicalType::class)],
            'encounter_class' => ['nullable', Rule::enum(WardEncounterClass::class)],
            'mode' => ['nullable', 'in:instance,kind'],
            'fhir_status' => ['nullable', 'in:active,suspended,inactive'],
            'operational_status' => ['nullable', Rule::enum(FhirLocationOperationalStatus::class)],
            'fhir_id' => ['nullable', 'string', 'max:64'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'altitude' => ['nullable', 'numeric'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:180'],
        ];
    }

    public function toDto(): SaveLocationDto
    {
        $v = $this->validated();

        return new SaveLocationDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            physicalType: FhirLocationPhysicalType::from((string) $v['physical_type']),
            organizationId: $v['organization_id'] ?? null,
            parentId: $v['parent_id'] ?? null,
            description: $v['description'] ?? null,
            mode: (string) ($v['mode'] ?? 'instance'),
            fhirStatus: (string) ($v['fhir_status'] ?? 'active'),
            operationalStatus: isset($v['operational_status'])
                ? FhirLocationOperationalStatus::from((string) $v['operational_status'])
                : FhirLocationOperationalStatus::UNOCCUPIED,
            fhirId: $v['fhir_id'] ?? null,
            longitude: isset($v['longitude']) ? (float) $v['longitude'] : null,
            latitude: isset($v['latitude']) ? (float) $v['latitude'] : null,
            altitude: isset($v['altitude']) ? (float) $v['altitude'] : null,
            phone: $v['phone'] ?? null,
            email: $v['email'] ?? null,
            roomTariffId: isset($v['room_tariff_id']) && $v['room_tariff_id'] !== '' ? (string) $v['room_tariff_id'] : null,
            encounterClass: isset($v['encounter_class']) && $v['encounter_class'] !== ''
                ? WardEncounterClass::from((string) $v['encounter_class'])
                : null,
        );
    }
}
