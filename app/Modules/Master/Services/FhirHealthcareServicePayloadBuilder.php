<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Domain\DTOs\SaveHealthcareServiceDto;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Collection;

/**
 * Builds an HL7 FHIR R4 / SATUSEHAT HealthcareService JSON resource.
 */
final class FhirHealthcareServicePayloadBuilder
{
    /**
     * @param  Collection<int, Location>  $locations
     * @return array<string, mixed>
     */
    public function build(
        SaveHealthcareServiceDto $dto,
        ?Organization $organization = null,
        ?Collection $locations = null,
    ): array {
        $tenant = TenantContext::tenant();
        $serviceNamespace = $tenant?->satusehat_org_id
            ? 'http://sys-ids.kemkes.go.id/healthcare-service/'.$tenant->satusehat_org_id
            : 'urn:oid:his:healthcare-service:'.($tenant?->code ?? 'default');

        $identifiers = [
            [
                'use' => 'official',
                'system' => $serviceNamespace,
                'value' => strtoupper($dto->code),
            ],
        ];

        if ($dto->bpjsPoliCode) {
            $identifiers[] = [
                'use' => 'secondary',
                'system' => 'urn:oid:bpjs:poli',
                'value' => strtoupper($dto->bpjsPoliCode),
            ];
        }

        $payload = [
            'resourceType' => 'HealthcareService',
            'identifier' => $identifiers,
            'active' => $dto->isActive,
        ];

        if ($dto->fhirId) {
            $payload['id'] = $dto->fhirId;
        }

        // providedBy -> Organization
        if ($organization !== null) {
            $payload['providedBy'] = [
                'reference' => 'Organization/'.($organization->fhir_id ?: $organization->id),
                'display' => $organization->name,
            ];
        } elseif ($tenant?->satusehat_org_id) {
            $payload['providedBy'] = [
                'reference' => 'Organization/'.$tenant->satusehat_org_id,
                'display' => $tenant->name,
            ];
        }

        // category -> http://terminology.hl7.org/CodeSystem/service-category
        $payload['category'] = [
            [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/service-category',
                        'code' => $dto->category->fhirCode(),
                        'display' => $dto->category->fhirDisplay(),
                    ],
                ],
                'text' => $dto->category->label(),
            ],
        ];

        // type -> http://terminology.hl7.org/CodeSystem/service-type
        if ($dto->serviceTypeCode) {
            $payload['type'] = [
                [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/service-type',
                            'code' => $dto->serviceTypeCode,
                            'display' => $dto->serviceTypeDisplay ?: $dto->serviceTypeCode,
                        ],
                    ],
                ],
            ];
        }

        // specialty -> http://snomed.info/sct
        if ($dto->specialtyCode) {
            $payload['specialty'] = [
                [
                    'coding' => [
                        [
                            'system' => 'http://snomed.info/sct',
                            'code' => $dto->specialtyCode,
                            'display' => $dto->specialtyDisplay ?: $dto->specialtyCode,
                        ],
                    ],
                ],
            ];
        }

        // location -> Location[]
        if ($locations !== null && $locations->isNotEmpty()) {
            $payload['location'] = $locations
                ->map(static fn (Location $loc): array => [
                    'reference' => 'Location/'.($loc->fhir_id ?: $loc->id),
                    'display' => $loc->name,
                ])
                ->values()
                ->all();
        }

        $payload['name'] = $dto->name;

        if ($dto->comment) {
            $payload['comment'] = $dto->comment;
        }

        if ($dto->extraDetails) {
            $payload['extraDetails'] = $dto->extraDetails;
        }

        $telecom = [];
        if ($dto->phone) {
            $telecom[] = ['system' => 'phone', 'value' => $dto->phone, 'use' => 'work'];
        }
        if ($dto->email) {
            $telecom[] = ['system' => 'email', 'value' => $dto->email, 'use' => 'work'];
        }
        if ($telecom !== []) {
            $payload['telecom'] = $telecom;
        }

        $payload['appointmentRequired'] = $dto->appointmentRequired;

        if ($dto->availableTimes !== []) {
            $payload['availableTime'] = array_values(array_map(
                static function (array $slot): array {
                    $entry = [
                        'daysOfWeek' => array_values($slot['daysOfWeek']),
                        'allDay' => (bool) ($slot['allDay'] ?? false),
                    ];

                    if (! $entry['allDay']) {
                        if (! empty($slot['availableStartTime'])) {
                            $entry['availableStartTime'] = $slot['availableStartTime'];
                        }
                        if (! empty($slot['availableEndTime'])) {
                            $entry['availableEndTime'] = $slot['availableEndTime'];
                        }
                    }

                    return $entry;
                },
                $dto->availableTimes,
            ));
        }

        if ($dto->notAvailable !== []) {
            $payload['notAvailable'] = array_values(array_map(
                static function (array $entry): array {
                    $item = [
                        'description' => $entry['description'],
                    ];

                    $during = [];
                    if (! empty($entry['during']['start'])) {
                        $during['start'] = $entry['during']['start'];
                    }
                    if (! empty($entry['during']['end'])) {
                        $during['end'] = $entry['during']['end'];
                    }
                    if ($during !== []) {
                        $item['during'] = $during;
                    }

                    return $item;
                },
                $dto->notAvailable,
            ));
        }

        if ($dto->availabilityExceptions) {
            $payload['availabilityExceptions'] = $dto->availabilityExceptions;
        }

        return $payload;
    }
}
