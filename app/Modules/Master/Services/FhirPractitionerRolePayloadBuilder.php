<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Modules\Master\Models\PractitionerRole;

/**
 * Builds an HL7 FHIR R4 / SATUSEHAT PractitionerRole JSON resource.
 */
final class FhirPractitionerRolePayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(PractitionerRole $role): array
    {
        $role->loadMissing(['practitioner', 'organization', 'healthcareService', 'location']);

        $practitioner = $role->practitioner;
        $organization = $role->organization;
        $service = $role->healthcareService;
        $location = $role->location;
        $roleCode = $role->role_code instanceof FhirPractitionerRoleCode
            ? $role->role_code
            : (FhirPractitionerRoleCode::tryFrom((string) $role->role_code) ?? FhirPractitionerRoleCode::DOCTOR);

        $payload = [
            'resourceType' => 'PractitionerRole',
            'active' => (bool) $role->is_active,
        ];

        if ($role->fhir_id) {
            $payload['id'] = $role->fhir_id;
        }

        $period = array_filter([
            'start' => $role->effective_from?->format('Y-m-d'),
            'end' => $role->effective_to?->format('Y-m-d'),
        ]);
        if ($period !== []) {
            $payload['period'] = $period;
        }

        if ($practitioner !== null) {
            $payload['practitioner'] = [
                'reference' => 'Practitioner/'.($practitioner->ihs_practitioner_id ?: ($practitioner->fhir_id ?: $practitioner->id)),
                'display' => $practitioner->formattedName(),
            ];
        }

        if ($organization !== null) {
            $payload['organization'] = [
                'reference' => 'Organization/'.($organization->fhir_id ?: $organization->id),
                'display' => $organization->name,
            ];
        }

        $payload['code'] = [
            [
                'coding' => [
                    [
                        'system' => $roleCode->fhirSystem(),
                        'code' => $roleCode->fhirCode(),
                        'display' => $roleCode->fhirDisplay(),
                    ],
                ],
                'text' => $roleCode->label(),
            ],
        ];

        $specialtyCode = $role->specialty_code ?: $practitioner?->specialty_code;
        $specialtyDisplay = $role->specialty_display ?: $practitioner?->specialty;
        if ($specialtyCode || $specialtyDisplay) {
            $specialtyEntry = [];
            if ($specialtyCode) {
                $specialtyEntry['coding'] = [
                    [
                        'system' => 'http://snomed.info/sct',
                        'code' => $specialtyCode,
                        'display' => $specialtyDisplay ?: $specialtyCode,
                    ],
                ];
            }
            if ($specialtyDisplay) {
                $specialtyEntry['text'] = $specialtyDisplay;
            }
            $payload['specialty'] = [$specialtyEntry];
        }

        if ($location !== null) {
            $payload['location'] = [
                [
                    'reference' => 'Location/'.($location->fhir_id ?: $location->id),
                    'display' => $location->name,
                ],
            ];
        }

        if ($service !== null) {
            $payload['healthcareService'] = [
                [
                    'reference' => 'HealthcareService/'.($service->fhir_id ?: $service->id),
                    'display' => $service->name,
                ],
            ];
        }

        $telecom = [];
        if ($role->phone) {
            $telecom[] = [
                'system' => 'phone',
                'value' => $role->phone,
                'use' => 'work',
            ];
        }
        if ($role->email) {
            $telecom[] = [
                'system' => 'email',
                'value' => $role->email,
                'use' => 'work',
            ];
        }
        if ($telecom !== []) {
            $payload['telecom'] = $telecom;
        }

        return $payload;
    }
}
