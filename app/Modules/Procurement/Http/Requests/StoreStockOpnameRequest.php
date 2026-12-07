<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockOpnameRequest extends FormRequest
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
            'opname_date' => ['required', 'date'],
            'ba_title' => ['nullable', 'string', 'max:200'],
            'witness_1_name' => ['required', 'string', 'max:120'],
            'witness_2_name' => ['nullable', 'string', 'max:120'],
            'supervisor_name' => ['required', 'string', 'max:120'],
            'adjustment_notes' => ['nullable', 'string', 'max:2000'],
            'finalize_immediately' => ['nullable', 'boolean'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.stock_batch_id' => ['required', 'uuid', Rule::exists(StockBatch::class, 'id')->where('tenant_id', $tenantId)],
            'entries.*.physical_qty' => ['required', 'numeric', 'min:0'],
            'entries.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
