<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreUnitPractitionerRoleRequest extends FormRequest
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
            'organization_id' => ['required', 'uuid', Rule::exists(Organization::class, 'id')->where('tenant_id', $tenantId)],
            'practitioner_id' => ['required', 'uuid', Rule::exists(Practitioner::class, 'id')->where('tenant_id', $tenantId)],
            'healthcare_service_id' => ['nullable', 'uuid', Rule::exists(HealthcareService::class, 'id')->where('tenant_id', $tenantId)],
            'role_code' => ['nullable', Rule::in(FhirPractitionerRoleCode::values())],
            'location_id' => ['nullable', 'uuid', Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId)],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }
}
