<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Contracts\PatientAllergyCheckerInterface;
use App\Modules\Clinical\Models\AllergyIntolerance;

final class PatientAllergyChecker implements PatientAllergyCheckerInterface
{
    public function findMatchingActiveAllergies(string $patientId, array $substanceCodes): array
    {
        $codes = array_values(array_filter(array_unique($substanceCodes)));

        if ($codes === []) {
            return [];
        }

        return AllergyIntolerance::query()
            ->where('patient_id', $patientId)
            ->where('clinical_status', 'active')
            ->whereIn('substance_code', $codes)
            ->get(['substance_code', 'substance_name', 'criticality', 'reaction'])
            ->map(static fn (AllergyIntolerance $allergy): array => [
                'substance_code' => $allergy->substance_code,
                'substance_name' => $allergy->substance_name,
                'criticality' => $allergy->criticality,
                'reaction' => $allergy->reaction,
            ])
            ->all();
    }
}
