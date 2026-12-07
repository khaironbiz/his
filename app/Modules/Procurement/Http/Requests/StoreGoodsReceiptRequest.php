<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoodsReceiptRequest extends FormRequest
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
            'warehouse_id' => ['required', 'uuid', Rule::exists(Warehouse::class, 'id')->where('tenant_id', $tenantId)],
            'vendor_id' => ['required', 'uuid', Rule::exists(Vendor::class, 'id')->where('tenant_id', $tenantId)],
            'purchase_order_id' => ['nullable', 'uuid', Rule::exists(PurchaseOrder::class, 'id')->where('tenant_id', $tenantId)],
            'vendor_invoice_number' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['required', 'uuid', Rule::exists(InventoryItem::class, 'id')->where('tenant_id', $tenantId)],
            'items.*.batch_number' => ['required', 'string', 'max:64'],
            'items.*.expired_date' => ['nullable', 'date'],
            'items.*.qty_received' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }
}
