<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequisitionRequest extends FormRequest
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
            'warehouse_id' => ['nullable', 'uuid', Rule::exists(Warehouse::class, 'id')->where('tenant_id', $tenantId)],
            'priority' => ['nullable', 'string', Rule::in(['normal', 'urgent', 'cito'])],
            'needed_by_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['required', 'uuid', Rule::exists(InventoryItem::class, 'id')->where('tenant_id', $tenantId)],
            'items.*.qty_requested' => ['required', 'numeric', 'gt:0'],
            'items.*.preferred_vendor_id' => ['nullable', 'uuid', Rule::exists(Vendor::class, 'id')->where('tenant_id', $tenantId)],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
        ];
    }
}
