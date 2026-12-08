<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SavePractitionerRoleDto;
use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePractitionerRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();

        return [
            'organization_id' => [
                'nullable',
                'uuid',
                Rule::exists(Organization::class, 'id')->where('tenant_id', $tenantId),
            ],
            'healthcare_service_id' => [
                'nullable',
                'uuid',
                Rule::exists(HealthcareService::class, 'id')->where('tenant_id', $tenantId),
            ],
            'role_code' => ['required', Rule::in(FhirPractitionerRoleCode::values())],
            'specialty_code' => ['nullable', 'string', 'max:64'],
            'specialty_display' => ['nullable', 'string', 'max:160'],
            'location_id' => [
                'nullable',
                'uuid',
                Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId),
            ],
            'sip_number' => ['nullable', 'string', 'max:64'],
            'sip_valid_until' => ['nullable', 'date'],
            'is_primary' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:180'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'fhir_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function toDto(): SavePractitionerRoleDto
    {
        return new SavePractitionerRoleDto(
            organizationId: $this->filled('organization_id') ? $this->string('organization_id')->toString() : null,
            healthcareServiceId: $this->filled('healthcare_service_id') ? $this->string('healthcare_service_id')->toString() : null,
            roleCode: FhirPractitionerRoleCode::from((string) $this->string('role_code')),
            specialtyCode: $this->filled('specialty_code') ? $this->string('specialty_code')->toString() : null,
            specialtyDisplay: $this->filled('specialty_display') ? $this->string('specialty_display')->toString() : null,
            locationId: $this->filled('location_id') ? $this->string('location_id')->toString() : null,
            sipNumber: $this->filled('sip_number') ? $this->string('sip_number')->toString() : null,
            sipValidUntil: $this->filled('sip_valid_until') ? $this->string('sip_valid_until')->toString() : null,
            isPrimary: $this->boolean('is_primary'),
            effectiveFrom: $this->filled('effective_from') ? $this->string('effective_from')->toString() : null,
            effectiveTo: $this->filled('effective_to') ? $this->string('effective_to')->toString() : null,
            phone: $this->filled('phone') ? $this->string('phone')->toString() : null,
            email: $this->filled('email') ? $this->string('email')->toString() : null,
            notes: $this->filled('notes') ? $this->string('notes')->toString() : null,
            isActive: $this->has('is_active') ? $this->boolean('is_active') : true,
            fhirId: $this->filled('fhir_id') ? $this->string('fhir_id')->toString() : null,
        );
    }
}
