<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Clinical\Models\AllergyIntolerance;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\Observation;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Medication;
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

            Medication::query()->updateOrCreate(
                ['name' => 'Amoxicillin 500mg Kapsul'],
                ['substance_code' => 'PENICILLIN', 'kfa_code' => 'KFA-AMOX-500', 'is_high_alert' => false, 'is_lasa' => true],
            );

            Medication::query()->updateOrCreate(
                ['name' => 'Insulin Glargine 100 IU/mL'],
                ['substance_code' => 'INSULIN', 'kfa_code' => 'KFA-INS-100', 'is_high_alert' => true, 'is_lasa' => true],
            );

            Medication::query()->updateOrCreate(
                ['name' => 'Paracetamol 500mg Tablet'],
                ['substance_code' => 'PARACETAMOL', 'kfa_code' => 'KFA-PCM-500', 'is_high_alert' => false, 'is_lasa' => false],
            );
        });
    }
}
