<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Procurement\Domain\Enums\StorageCondition;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\ItemCategory;
use App\Modules\Procurement\Models\Manufacturer;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSkuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var InventoryItem|null $skuItem */
        $skuItem = $this->route('inventoryItem');

        $skuUnique = Rule::unique(InventoryItem::class, 'sku')
            ->where('tenant_id', $tenantId);

        if ($skuItem instanceof InventoryItem) {
            $skuUnique->ignore($skuItem->id);
        }

        return [
            'sku' => ['nullable', 'string', 'max:64', $skuUnique],
            'name' => ['required', 'string', 'max:200'],
            'item_category_id' => ['nullable', 'uuid', Rule::exists(ItemCategory::class, 'id')->where('tenant_id', $tenantId)],
            'manufacturer_id' => ['nullable', 'uuid', Rule::exists(Manufacturer::class, 'id')->where('tenant_id', $tenantId)],
            'supply_type' => ['nullable', 'string', Rule::in(['obat', 'alkes_habis_pakai', 'bmhp', 'umum', 'gizi'])],
            'base_uom' => ['required', 'string', 'max:32'],
            'storage_condition' => ['nullable', 'string', Rule::in(StorageCondition::values())],
            'description' => ['nullable', 'string', 'max:1000'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_point' => ['nullable', 'numeric', 'min:0'],
            'avg_cost' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],

            // Metadata KFA / BPOM opsional (khusus Gudang Farmasi)
            'kfa_code' => ['nullable', 'string', 'max:64'],
            'kfa_type' => ['nullable', 'string', Rule::in(['pov', 'poa'])],
            'kfa_pov_code' => ['nullable', 'string', 'max:64'],
            'nie_bpom' => ['nullable', 'string', 'max:64'],
            'drug_class' => ['nullable', 'string', Rule::in(DrugClass::values())],
            'is_fornas' => ['nullable', 'boolean'],
            'is_formularium_rs' => ['nullable', 'boolean'],
            'ingredients' => ['nullable', 'array'],
            'ingredients.*.bza_concept_id' => ['nullable', 'uuid'],
            'ingredients.*.kfa_substance_code' => ['nullable', 'string', 'max:64'],
            'ingredients.*.substance_code' => ['nullable', 'string', 'max:64'],
            'ingredients.*.substance_name' => ['required_with:ingredients', 'string', 'max:200'],
            'ingredients.*.strength_numerator_value' => ['nullable', 'numeric', 'min:0'],
            'ingredients.*.strength_numerator_uom' => ['nullable', 'string', 'max:32'],
            'ingredients.*.strength_denominator_value' => ['nullable', 'numeric', 'gt:0'],
            'ingredients.*.strength_denominator_uom' => ['nullable', 'string', 'max:32'],
        ];
    }
}
