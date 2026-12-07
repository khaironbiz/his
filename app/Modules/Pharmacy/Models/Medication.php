<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Models;

use App\Modules\Pharmacy\Domain\Enums\DrugClass;
use App\Modules\Pharmacy\Domain\Enums\KfaProductType;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master Klinis Obat & Mapping SATUSEHAT Kemenkes RI.
 *
 * Aturan Single Source of Truth (SSoT):
 * - Kode KFA: `kfa_pov_code` untuk e-Resep (MedicationRequest), `kfa_code` untuk produk aktual (MedicationDispense).
 * - Produsen: `manufacturer_id` (FK `procurement.manufacturers`); `manufacturer_name` hanya cached display.
 * - Bentuk Sediaan: `kfa_dosage_form_code` & `kfa_dosage_form_name`; kolom `dosage_form` bersifat @deprecated (legacy).
 * - Zat Aktif (BZA): relasi `ingredients` (`pharmacy.medication_ingredients`); kolom `substance_code` bersifat @deprecated (legacy).
 */
class Medication extends BaseTenantModel
{
    protected $table = 'pharmacy.medications';

    protected $fillable = [
        'tenant_id',
        'inventory_item_id',
        'name',
        'substance_code',
        'kfa_code',
        'kfa_type',
        'kfa_pov_code',
        'kfa_display',
        'snomed_code',
        'atc_code',
        'dosage_form',
        'kfa_dosage_form_code',
        'kfa_dosage_form_name',
        'nie_bpom',
        'manufacturer_id',
        'manufacturer_name',
        'is_generic',
        'is_high_alert',
        'is_lasa',
        'is_narcotic',
        'is_psychotropic',
        'drug_class',
        'is_fornas',
        'is_formularium_rs',
        'default_route_snomed',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kfa_type' => KfaProductType::class,
            'drug_class' => DrugClass::class,
            'is_generic' => 'boolean',
            'is_high_alert' => 'boolean',
            'is_lasa' => 'boolean',
            'is_narcotic' => 'boolean',
            'is_psychotropic' => 'boolean',
            'is_fornas' => 'boolean',
            'is_formularium_rs' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<MedicationIngredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(MedicationIngredient::class, 'medication_id')->orderBy('sort_order');
    }

    /** @return HasMany<MedicationIngredient, $this> */
    public function activeIngredients(): HasMany
    {
        return $this->ingredients()->where('is_active', true);
    }

    /**
     * Gabungan seluruh kode zat aktif (kolom legacy `substance_code` + `activeIngredients`)
     * untuk pengecekan Allergy CDS dan Drug-Drug Interaction pada obat tunggal maupun kombinasi.
     *
     * @return list<string>
     */
    public function allSubstanceCodes(): array
    {
        $codes = [];

        if (is_string($this->substance_code) && trim($this->substance_code) !== '') {
            $codes[] = strtoupper(trim($this->substance_code));
        }

        $ingredients = $this->relationLoaded('activeIngredients')
            ? $this->activeIngredients
            : ($this->relationLoaded('ingredients')
                ? $this->ingredients->where('is_active', true)
                : $this->activeIngredients()->get());

        foreach ($ingredients as $ingredient) {
            if (is_string($ingredient->substance_code) && trim($ingredient->substance_code) !== '') {
                $codes[] = strtoupper(trim($ingredient->substance_code));
            }
        }

        return array_values(array_unique($codes));
    }
}
