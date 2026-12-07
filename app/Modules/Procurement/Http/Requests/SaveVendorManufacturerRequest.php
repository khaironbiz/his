<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Domain\Enums\VendorDistributionType;
use App\Modules\Procurement\Models\Manufacturer;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVendorManufacturerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = TenantContext::id();

        return [
            'manufacturer_id' => ['required', 'uuid', Rule::exists(Manufacturer::class, 'id')->where('tenant_id', $tenantId)],
            'distribution_type' => ['required', 'string', Rule::in(VendorDistributionType::values())],
            'appointment_letter_number' => ['nullable', 'string', 'max:100'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'default_discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:180'],
            'is_primary' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
