<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Clinical\Models\AllergyIntolerance;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\Observation;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Domain\Enums\KfaProductType;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationIngredient;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Seeder;

final class ClinicalDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('code', config('his.default_tenant_code', 'RS-DEMO'))->first();
        if ($tenant === null) {
            return;
        }

        TenantContext::run($tenant->id, function (): void {
            $patient = Patient::query()->updateOrCreate(
                ['mrn' => 'RM-000101'],
                ['full_name' => 'Budi Santoso', 'gender' => 'male', 'birth_date' => '1985-05-14'],
            );

            $encounter = Encounter::query()->updateOrCreate(
                ['encounter_number' => 'ENC-2026-0001'],
                ['patient_id' => $patient->id, 'class' => 'IGD', 'status' => 'in-progress', 'admitted_at' => now()],
            );

            AllergyIntolerance::query()->updateOrCreate(
                ['patient_id' => $patient->id, 'substance_code' => 'PENICILLIN'],
                [
                    'substance_name' => 'Penisilin / Amoksisilin',
                    'category' => 'medication',
                    'criticality' => 'high',
                    'reaction' => 'Anafilaksis / Urtikaria berat',
                    'clinical_status' => 'active',
                ],
            );

            Observation::query()->firstOrCreate(
                ['encounter_id' => $encounter->id, 'loinc_code' => '59408-5'],
                [
                    'patient_id' => $patient->id,
                    'display_name' => 'Saturasi Oksigen (SpO2)',
                    'value_numeric' => 98,
                    'unit' => '%',
                    'interpretation' => 'normal',
                    'effective_at' => now(),
                ],
            );

            $bzaIds = TerminologyConcept::query()
                ->where('parent_code', KfaSubstanceService::PARENT_CODE_BZA)
                ->pluck('id', 'code')
                ->all();

            $amox = Medication::query()->updateOrCreate(
                ['name' => 'Amoxicillin 500mg Kapsul'],
                [
                    'substance_code' => 'PENICILLIN',
                    'kfa_code' => '92000371',
                    'kfa_type' => KfaProductType::POV,
                    'kfa_pov_code' => '92000371',
                    'kfa_display' => 'Amoxicillin 500 mg Kapsul',
                    'dosage_form' => 'CAP',
                    'kfa_dosage_form_code' => 'BS019',
                    'kfa_dosage_form_name' => 'Kapsul',
                    'is_generic' => true,
                    'is_high_alert' => false,
                    'is_lasa' => true,
                    'is_active' => true,
                ],
            );
            MedicationIngredient::query()->updateOrCreate(
                ['medication_id' => $amox->id, 'sort_order' => 1],
                [
                    'bza_concept_id' => $bzaIds['91000018'] ?? null,
                    'kfa_substance_code' => '91000018',
                    'substance_code' => 'PENICILLIN',
                    'substance_name' => 'Amoxicillin Trihydrate',
                    'is_active' => true,
                    'strength_numerator_value' => 500,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'CAP',
                ],
            );

            $insulin = Medication::query()->updateOrCreate(
                ['name' => 'Insulin Glargine 100 IU/mL'],
                [
                    'substance_code' => 'INSULIN',
                    'kfa_code' => '92001053',
                    'kfa_type' => KfaProductType::POV,
                    'kfa_pov_code' => '92001053',
                    'kfa_display' => 'Insulin Glargine 100 IU/mL Cairan Injeksi',
                    'dosage_form' => 'VIAL',
                    'kfa_dosage_form_code' => 'BS023',
                    'kfa_dosage_form_name' => 'Cairan Injeksi',
                    'is_generic' => true,
                    'is_high_alert' => true,
                    'is_lasa' => true,
                    'is_active' => true,
                ],
            );
            MedicationIngredient::query()->updateOrCreate(
                ['medication_id' => $insulin->id, 'sort_order' => 1],
                [
                    'bza_concept_id' => $bzaIds['91000431'] ?? null,
                    'kfa_substance_code' => '91000431',
                    'substance_code' => 'INSULIN',
                    'substance_name' => 'Insulin Glargine',
                    'is_active' => true,
                    'strength_numerator_value' => 100,
                    'strength_numerator_uom' => 'IU',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'mL',
                ],
            );

            $pcm = Medication::query()->updateOrCreate(
                ['name' => 'Paracetamol 500mg Tablet'],
                [
                    'substance_code' => 'PARACETAMOL',
                    'kfa_code' => '92000283',
                    'kfa_type' => KfaProductType::POV,
                    'kfa_pov_code' => '92000283',
                    'kfa_display' => 'Paracetamol 500 mg Tablet',
                    'dosage_form' => 'TAB',
                    'kfa_dosage_form_code' => 'BS066',
                    'kfa_dosage_form_name' => 'Tablet',
                    'is_generic' => true,
                    'is_high_alert' => false,
                    'is_lasa' => false,
                    'is_active' => true,
                ],
            );
            MedicationIngredient::query()->updateOrCreate(
                ['medication_id' => $pcm->id, 'sort_order' => 1],
                [
                    'bza_concept_id' => $bzaIds['91000049'] ?? null,
                    'kfa_substance_code' => '91000049',
                    'substance_code' => 'PARACETAMOL',
                    'substance_name' => 'Paracetamol',
                    'is_active' => true,
                    'strength_numerator_value' => 500,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'TAB',
                ],
            );

            $ctm = Medication::query()->updateOrCreate(
                ['name' => 'Chlorphenamine Maleate 4mg Tablet'],
                [
                    'substance_code' => 'CHLORPHENAMINE',
                    'kfa_code' => '92000861',
                    'kfa_type' => KfaProductType::POV,
                    'kfa_pov_code' => '92000861',
                    'kfa_display' => 'Chlorpheniramine Maleate 4 mg Tablet',
                    'dosage_form' => 'TAB',
                    'kfa_dosage_form_code' => 'BS066',
                    'kfa_dosage_form_name' => 'Tablet',
                    'is_generic' => true,
                    'is_high_alert' => false,
                    'is_lasa' => false,
                    'is_active' => true,
                ],
            );
            MedicationIngredient::query()->updateOrCreate(
                ['medication_id' => $ctm->id, 'sort_order' => 1],
                [
                    'bza_concept_id' => $bzaIds['91000861'] ?? null,
                    'kfa_substance_code' => '91000861',
                    'substance_code' => 'CHLORPHENAMINE',
                    'substance_name' => 'Chlorpheniramine Maleate',
                    'is_active' => true,
                    'strength_numerator_value' => 4,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'TAB',
                ],
            );

            $coAmoxiclav = Medication::query()->updateOrCreate(
                ['name' => 'Co-Amoxiclav 625mg Tablet'],
                [
                    'substance_code' => 'PENICILLIN',
                    'kfa_code' => '92000512',
                    'kfa_type' => KfaProductType::POV,
                    'kfa_pov_code' => '92000512',
                    'kfa_display' => 'Amoxicillin 500 mg / Asam Klavulanat 125 mg Kaplet Salut Selaput',
                    'dosage_form' => 'TAB',
                    'kfa_dosage_form_code' => 'BS066',
                    'kfa_dosage_form_name' => 'Tablet',
                    'is_generic' => true,
                    'is_high_alert' => false,
                    'is_lasa' => true,
                    'is_active' => true,
                ],
            );
            MedicationIngredient::query()->updateOrCreate(
                ['medication_id' => $coAmoxiclav->id, 'sort_order' => 1],
                [
                    'bza_concept_id' => $bzaIds['91000018'] ?? null,
                    'kfa_substance_code' => '91000018',
                    'substance_code' => 'PENICILLIN',
                    'substance_name' => 'Amoxicillin Trihydrate',
                    'is_active' => true,
                    'strength_numerator_value' => 500,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'TAB',
                ],
            );
            MedicationIngredient::query()->updateOrCreate(
                ['medication_id' => $coAmoxiclav->id, 'sort_order' => 2],
                [
                    'bza_concept_id' => $bzaIds['91000142'] ?? null,
                    'kfa_substance_code' => '91000142',
                    'substance_code' => 'CLAVULANATE',
                    'substance_name' => 'Asam Klavulanat (Clavulanic Acid)',
                    'is_active' => true,
                    'strength_numerator_value' => 125,
                    'strength_numerator_uom' => 'mg',
                    'strength_denominator_value' => 1,
                    'strength_denominator_uom' => 'TAB',
                ],
            );
        });
    }
}
