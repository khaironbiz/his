<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Domain\DTOs\SaveLocationDto;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;

/**
 * Builds an HL7 FHIR R4 / SATUSEHAT Location JSON resource.
 */
final class FhirLocationPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(SaveLocationDto $dto, ?Organization $organization = null, ?Location $parent = null): array
    {
        $tenant = TenantContext::tenant();
        $idSystem = $tenant?->satusehat_org_id
            ? 'http://sys-ids.kemkes.go.id/location/'.$tenant->satusehat_org_id
            : 'urn:oid:his:location:'.($tenant?->code ?? 'default');

        $payload = [
            'resourceType' => 'Location',
            'identifier' => [
                [
                    'system' => $idSystem,
                    'value' => $dto->code,
                ],
            ],
            'status' => $dto->fhirStatus,
            'operationalStatus' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v2-0116',
                'code' => $dto->operationalStatus->value,
                'display' => $dto->operationalStatus->display(),
            ],
            'name' => $dto->name,
            'mode' => $dto->mode,
            'physicalType' => [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type',
                        'code' => $dto->physicalType->value,
                        'display' => $dto->physicalType->display(),
                    ],
                ],
            ],
        ];

        if ($dto->fhirId) {
            $payload['id'] = $dto->fhirId;
        }

        if ($dto->description) {
            $payload['description'] = $dto->description;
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

        if ($dto->longitude !== null && $dto->latitude !== null) {
            $position = [
                'longitude' => $dto->longitude,
                'latitude' => $dto->latitude,
            ];
            if ($dto->altitude !== null) {
                $position['altitude'] = $dto->altitude;
            }
            $payload['position'] = $position;
        }

        if ($organization !== null) {
            $payload['managingOrganization'] = [
                'reference' => 'Organization/'.($organization->fhir_id ?: $organization->id),
                'display' => $organization->name,
            ];
        } elseif ($tenant?->satusehat_org_id) {
            $payload['managingOrganization'] = [
                'reference' => 'Organization/'.$tenant->satusehat_org_id,
                'display' => $tenant->name,
            ];
        }

        if ($parent !== null) {
            $payload['partOf'] = [
                'reference' => 'Location/'.($parent->fhir_id ?: $parent->id),
                'display' => $parent->name,
            ];
        }

        return $payload;
    }
}
