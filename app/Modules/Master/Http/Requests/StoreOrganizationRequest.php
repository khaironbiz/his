<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveOrganizationDto;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreOrganizationRequest extends FormRequest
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
        /** @var Organization|null $current */
        $current = $this->route('organization');

        return [
            'parent_id' => ['nullable', 'uuid', Rule::exists(Organization::class, 'id')->where('tenant_id', $tenantId)],
            'code' => [
                'required',
                'string',
                'max:48',
                Rule::unique(Organization::class, 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($current?->id),
            ],
            'type_code' => ['required', Rule::enum(FhirOrganizationType::class)],
            'name' => ['required', 'string', 'max:180'],
            'alias' => ['nullable', 'string', 'max:180'],
            'fhir_id' => ['nullable', 'string', 'max:64'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:180'],
            'website' => ['nullable', 'url', 'max:180'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'province_code' => ['nullable', 'string', 'max:16'],
            'city_code' => ['nullable', 'string', 'max:16'],
            'district_code' => ['nullable', 'string', 'max:16'],
            'village_code' => ['nullable', 'string', 'max:16'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function toDto(): SaveOrganizationDto
    {
        $v = $this->validated();

        return new SaveOrganizationDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            type: FhirOrganizationType::from((string) $v['type_code']),
            parentId: $v['parent_id'] ?? null,
            alias: $v['alias'] ?? null,
            fhirId: $v['fhir_id'] ?? null,
            phone: $v['phone'] ?? null,
            email: $v['email'] ?? null,
            website: $v['website'] ?? null,
            addressLine: $v['address_line'] ?? null,
            provinceCode: $v['province_code'] ?? null,
            cityCode: $v['city_code'] ?? null,
            districtCode: $v['district_code'] ?? null,
            villageCode: $v['village_code'] ?? null,
            postalCode: $v['postal_code'] ?? null,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        );
    }
}
