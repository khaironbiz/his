<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Models\Vendor;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVendorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:48',
                Rule::unique(Vendor::class, 'code')->where('tenant_id', TenantContext::id()),
            ],
            'name' => ['required', 'string', 'max:180'],
            'type' => ['required', 'string', Rule::in(['pbf', 'alkes', 'general'])],
            'npwp' => ['nullable', 'string', 'max:32'],
        ];
    }
}
