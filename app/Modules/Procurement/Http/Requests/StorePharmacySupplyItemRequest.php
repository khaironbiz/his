<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Requests;

use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Modules\Procurement\Models\Manufacturer;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePharmacySupplyItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isObat = $this->input('supply_type') === PharmacySupplyType::OBAT->value;

        return [
            'sku' => [
                'required',
                'string',
                'max:64',
                Rule::unique(InventoryItem::class, 'sku')->where('tenant_id', TenantContext::id()),
            ],
            'name' => ['required', 'string', 'max:200'],
            'supply_type' => ['required', 'string', Rule::in(PharmacySupplyType::values())],
            'kfa_code' => ['nullable', 'string', 'max:64'],
            'kfa_type' => ['nullable', 'string', Rule::in(['poa', 'pov', 'bza'])],
            'kfa_pov_code' => ['nullable', 'string', 'max:64'],
            'kfa_display' => ['nullable', 'string', 'max:255'],
            'dosage_form' => ['nullable', 'string', 'max:24'],
            'kfa_dosage_form_code' => ['nullable', 'string', 'max:32'],
            'kfa_dosage_form_name' => ['nullable', 'string', 'max:120'],
            'nie_bpom' => ['nullable', 'string', 'max:64'],
            'manufacturer_id' => [
                'nullable',
                'uuid',
                Rule::exists(Manufacturer::class, 'id')->where('tenant_id', TenantContext::id()),
            ],
            'manufacturer_name' => ['nullable', 'string', 'max:180'],
            'is_generic' => ['nullable', 'boolean'],
            'is_high_alert' => ['nullable', 'boolean'],
            'is_lasa' => ['nullable', 'boolean'],
            'is_narcotic' => ['nullable', 'boolean'],
            'is_psychotropic' => ['nullable', 'boolean'],
            'drug_class' => ['nullable', 'string', Rule::in(DrugClass::values())],
            'is_fornas' => ['nullable', 'boolean'],
            'is_formularium_rs' => ['nullable', 'boolean'],
            'default_route_snomed' => ['nullable', 'string', 'max:20'],
            'base_uom' => ['required', 'string', 'max:32'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'reorder_point' => ['nullable', 'numeric', 'min:0'],
            'avg_cost' => ['nullable', 'numeric', 'min:0'],

            // Multi-barcode kemasan (EAN-13, GS1 DataMatrix GTIN 2D BPOM, Code 128, Internal)
            'barcodes' => ['nullable', 'array'],
            'barcodes.*.barcode_value' => [
                'required_with:barcodes.*.pack_uom',
                'nullable',
                'string',
                'max:100',
                'distinct',
                Rule::unique(InventoryItemBarcode::class, 'barcode_value')->where('tenant_id', TenantContext::id()),
            ],
            'barcodes.*.barcode_type' => ['nullable', 'string', Rule::in(BarcodeType::values())],
            'barcodes.*.pack_uom' => ['required_with:barcodes.*.barcode_value', 'nullable', 'string', 'max:30'],
            'barcodes.*.conversion_factor' => ['nullable', 'numeric', 'gt:0'],
            'barcodes.*.is_active' => ['nullable', 'boolean'],

            // Setiap obat wajib memiliki minimal 1 komposisi zat aktif sesuai standar KFA (BZA)
            'ingredients' => $isObat ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'ingredients.*.bza_concept_id' => [
                'nullable',
                'uuid',
                Rule::exists(TerminologyConcept::class, 'id')->where('parent_code', KfaSubstanceService::PARENT_CODE_BZA),
            ],
            'ingredients.*.kfa_substance_code' => ['nullable', 'string', 'max:64'],
            'ingredients.*.substance_code' => ['nullable', 'string', 'max:64'],
            'ingredients.*.substance_name' => $isObat ? ['required', 'string', 'max:200'] : ['nullable', 'string', 'max:200'],
            'ingredients.*.is_active' => ['nullable', 'boolean'],
            'ingredients.*.strength_numerator_value' => $isObat ? ['required', 'numeric', 'gt:0'] : ['nullable', 'numeric', 'gt:0'],
            'ingredients.*.strength_numerator_uom' => $isObat ? ['required', 'string', 'max:32'] : ['nullable', 'string', 'max:32'],
            'ingredients.*.strength_denominator_value' => ['nullable', 'numeric', 'gt:0'],
            'ingredients.*.strength_denominator_uom' => ['nullable', 'string', 'max:32'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ingredients.required' => 'Setiap item Obat wajib memiliki minimal 1 komposisi zat aktif sesuai standar KFA.',
            'ingredients.min' => 'Setiap item Obat wajib memiliki minimal 1 komposisi zat aktif sesuai standar KFA.',
            'ingredients.*.substance_name.required' => 'Nama zat aktif (BZA) pada komposisi obat wajib diisi.',
            'ingredients.*.strength_numerator_value.required' => 'Nilai kekuatan dosis pada komposisi obat wajib diisi.',
            'ingredients.*.strength_numerator_uom.required' => 'Satuan kekuatan dosis (UCUM, mis. mg) wajib diisi.',
            'barcodes.*.barcode_value.unique' => 'Kode barcode sudah terdaftar pada item lain di rumah sakit ini.',
            'barcodes.*.barcode_value.distinct' => 'Terdapat duplikasi kode barcode pada formulir yang sama.',
            'barcodes.*.conversion_factor.gt' => 'Faktor konversi satuan kemasan harus lebih besar dari 0.',
        ];
    }
}
