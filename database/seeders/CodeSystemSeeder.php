<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Master\Models\CodeSystem;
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

        foreach ($systems as $system) {
            CodeSystem::query()->updateOrCreate(['code' => $system['code']], $system);
        }
    }
}
