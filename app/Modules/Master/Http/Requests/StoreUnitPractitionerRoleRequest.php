<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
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
        return [
            'organization_id' => ['required', 'uuid', Rule::exists(Organization::class, 'id')],
            'practitioner_id' => ['required', 'uuid', Rule::exists(Practitioner::class, 'id')],
            'healthcare_service_id' => ['nullable', 'uuid', Rule::exists(HealthcareService::class, 'id')],
        ];
    }
}
