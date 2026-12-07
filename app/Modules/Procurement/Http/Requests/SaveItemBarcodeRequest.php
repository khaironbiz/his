<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveItemBarcodeRequest extends FormRequest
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
            'barcode_value' => [
                'required',
                'string',
                'max:100',
                Rule::unique(InventoryItemBarcode::class, 'barcode_value')->where('tenant_id', $tenantId),
            ],
            'barcode_type' => ['required', 'string', Rule::in(BarcodeType::values())],
            'pack_uom' => ['required', 'string', 'max:32'],
            'conversion_factor' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
