<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Contracts;

/**
 * Cross-module synchronous read contract for Allergy Clinical Decision Support (CDS).
 * Used by Pharmacy module during prescription creation without mutating Clinical models.
 */
interface PatientAllergyCheckerInterface
{
    /**
     * Find active patient allergies matching any of the given substance codes.
     *
     * @param  array<int, string>  $substanceCodes
     * @return array<int, array{substance_code: string, substance_name: string, criticality: string, reaction: ?string}>
     */
    public function findMatchingActiveAllergies(string $patientId, array $substanceCodes): array;
}
