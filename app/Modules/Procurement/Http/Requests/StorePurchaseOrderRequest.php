<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Domain\Enums\PharmacyOrderType;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseOrderRequest extends FormRequest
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
            'vendor_id' => ['required', 'uuid', Rule::exists(Vendor::class, 'id')->where('tenant_id', $tenantId)],
            'purchase_requisition_id' => ['nullable', 'uuid', Rule::exists(PurchaseRequisition::class, 'id')->where('tenant_id', $tenantId)],
            'warehouse_id' => ['nullable', 'uuid', Rule::exists(Warehouse::class, 'id')->where('tenant_id', $tenantId)],
            'order_type' => ['nullable', 'string', Rule::in(PharmacyOrderType::values())],
            'order_date' => ['nullable', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['required', 'uuid', Rule::exists(InventoryItem::class, 'id')->where('tenant_id', $tenantId)],
            'items.*.qty' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'items.*.tax_ppn' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
