<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Domain\Enums\VendorType;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Models\Vendor;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var Vendor|null $vendor */
        $vendor = $this->route('vendor');

        $codeUnique = Rule::unique(Vendor::class, 'code')
            ->where('tenant_id', $tenantId);

        if ($vendor instanceof Vendor) {
            $codeUnique->ignore($vendor->id);
        }

        return [
            'code' => ['required', 'string', 'max:48', $codeUnique],
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'string', Rule::in(VendorType::values())],
            'npwp' => ['nullable', 'string', 'max:32'],
            'nib' => ['nullable', 'string', 'max:32'],
            'pbf_license_number' => ['nullable', 'string', 'max:80'],
            'pbf_license_expired_at' => ['nullable', 'date'],
            'cdob_certificate_number' => ['nullable', 'string', 'max:80'],
            'cdob_expired_at' => ['nullable', 'date'],
            'pharmacist_name' => ['nullable', 'string', 'max:150'],
            'pharmacist_sipa' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:120'],
            'contact_person_name' => ['nullable', 'string', 'max:120'],
            'contact_person_phone' => ['nullable', 'string', 'max:32'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:64'],
            'bank_account_holder' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'manufacturer_ids' => ['nullable', 'array'],
            'manufacturer_ids.*' => ['uuid', Rule::exists(Manufacturer::class, 'id')->where('tenant_id', $tenantId)],
        ];
    }
}
