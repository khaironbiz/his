<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Master\Models\CodeSystem;
use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use Illuminate\Database\Seeder;

final class CodeSystemSeeder extends Seeder
{
    public function run(): void
    {
        $systems = [
            ['code' => 'ICD-10', 'uri' => 'http://hl7.org/fhir/sid/icd-10', 'name' => 'ICD-10 (Diagnosis)'],
            ['code' => 'ICD-11', 'uri' => 'http://id.who.int/icd/release/11/mms', 'name' => 'ICD-11 MMS'],
            ['code' => 'ICD-9-CM', 'uri' => 'http://hl7.org/fhir/sid/icd-9-cm', 'name' => 'ICD-9-CM (Tindakan)'],
            ['code' => 'SNOMED-CT', 'uri' => 'http://snomed.info/sct', 'name' => 'SNOMED CT'],
            ['code' => 'LOINC', 'uri' => 'http://loinc.org', 'name' => 'LOINC (Observasi & Lab)'],
            ['code' => 'KFA', 'uri' => 'http://sys-ids.kemkes.go.id/kfa', 'name' => 'Kamus Farmasi & Alkes (Kemenkes)'],
            ['code' => 'UCUM', 'uri' => 'http://unitsofmeasure.org', 'name' => 'Unified Code for Units of Measure'],
        ];

        $kfaSystem = null;
        foreach ($systems as $system) {
            $saved = CodeSystem::query()->updateOrCreate(['code' => $system['code']], $system);
            if ($system['code'] === 'KFA') {
                $kfaSystem = $saved;
            }
        }

        if ($kfaSystem === null) {
            return;
        }

        $bzaSubstances = [
            ['code' => '91000049', 'display' => 'Paracetamol', 'substance_code' => 'PARACETAMOL', 'atc_code' => 'N02BE01', 'default_uom' => 'mg', 'definition' => 'Analgesik & antipiretik'],
            ['code' => '91000018', 'display' => 'Amoxicillin Trihydrate', 'substance_code' => 'PENICILLIN', 'atc_code' => 'J01CA04', 'default_uom' => 'mg', 'definition' => 'Antibiotik beta-laktam golongan penisilin'],
            ['code' => '91000142', 'display' => 'Asam Klavulanat (Clavulanic Acid)', 'substance_code' => 'CLAVULANATE', 'atc_code' => 'J01CR02', 'default_uom' => 'mg', 'definition' => 'Inhibitor beta-laktamase'],
            ['code' => '91000431', 'display' => 'Insulin Glargine', 'substance_code' => 'INSULIN', 'atc_code' => 'A10AE04', 'default_uom' => 'IU', 'definition' => 'Insulin analog kerja panjang (High-Alert)'],
            ['code' => '91000861', 'display' => 'Chlorpheniramine Maleate', 'substance_code' => 'CHLORPHENAMINE', 'atc_code' => 'R06AB04', 'default_uom' => 'mg', 'definition' => 'Antihistamin H1 generasi pertama'],
            ['code' => '91000115', 'display' => 'Omeprazole', 'substance_code' => 'OMEPRAZOLE', 'atc_code' => 'A02BC01', 'default_uom' => 'mg', 'definition' => 'Proton pump inhibitor (PPI)'],
            ['code' => '91000204', 'display' => 'Metformin HCl', 'substance_code' => 'METFORMIN', 'atc_code' => 'A10BA02', 'default_uom' => 'mg', 'definition' => 'Antidiabetik oral golongan biguanid'],
            ['code' => '91000312', 'display' => 'Amlodipine Besylate', 'substance_code' => 'AMLODIPINE', 'atc_code' => 'C08CA01', 'default_uom' => 'mg', 'definition' => 'Antihipertensi calcium channel blocker'],
            ['code' => '91000190', 'display' => 'Ceftriaxone Sodium', 'substance_code' => 'CEPHALOSPORIN', 'atc_code' => 'J01DD04', 'default_uom' => 'g', 'definition' => 'Antibiotik sefalosporin generasi ketiga'],
            ['code' => '91000072', 'display' => 'Ibuprofen', 'substance_code' => 'NSAID', 'atc_code' => 'M01AE01', 'default_uom' => 'mg', 'definition' => 'Antiinflamasi non-steroid (OAINS)'],
        ];

        foreach ($bzaSubstances as $bza) {
            TerminologyConcept::query()->updateOrCreate(
                ['code_system_id' => $kfaSystem->id, 'code' => $bza['code']],
                [
                    'display' => $bza['display'],
                    'definition' => $bza['definition'],
                    'parent_code' => KfaSubstanceService::PARENT_CODE_BZA,
                    'attributes' => [
                        'kfa_type' => 'bza',
                        'substance_code' => $bza['substance_code'],
                        'atc_code' => $bza['atc_code'],
                        'default_uom' => $bza['default_uom'],
                    ],
                    'is_active' => true,
                ],
            );
        }
    }
}
