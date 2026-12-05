<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Domain\DTOs\SaveOrganizationDto;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;

/**
 * Builds an HL7 FHIR R4 / SATUSEHAT Organization JSON resource.
 */
final class FhirOrganizationPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(SaveOrganizationDto $dto, ?Organization $parent = null): array
    {
        $tenant = TenantContext::tenant();
        $orgNamespace = $tenant?->satusehat_org_id
            ? 'http://sys-ids.kemkes.go.id/organization/'.$tenant->satusehat_org_id
            : 'urn:oid:his:organization:'.($tenant?->code ?? 'default');

        $payload = [
            'resourceType' => 'Organization',
            'active' => $dto->isActive,
            'identifier' => [
                [
                    'use' => 'official',
                    'system' => $orgNamespace,
                    'value' => $dto->code,
                ],
            ],
            'type' => [
                [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/organization-type',
                            'code' => $dto->type->value,
                            'display' => $dto->type->display(),
                        ],
                    ],
                ],
            ],
            'name' => $dto->name,
        ];

        if ($dto->fhirId) {
            $payload['id'] = $dto->fhirId;
        }

        if ($dto->alias) {
            $payload['alias'] = [$dto->alias];
        }

        $telecom = [];
        if ($dto->phone) {
            $telecom[] = ['system' => 'phone', 'value' => $dto->phone, 'use' => 'work'];
        }
        if ($dto->email) {
            $telecom[] = ['system' => 'email', 'value' => $dto->email, 'use' => 'work'];
        }
        if ($dto->website) {
            $telecom[] = ['system' => 'url', 'value' => $dto->website, 'use' => 'work'];
        }
        if ($telecom !== []) {
            $payload['telecom'] = $telecom;
        }

        if ($dto->addressLine || $dto->provinceCode) {
            $adminExt = [];
            foreach ([
                'province' => $dto->provinceCode,
                'city' => $dto->cityCode,
                'district' => $dto->districtCode,
                'village' => $dto->villageCode,
            ] as $key => $val) {
                if ($val) {
                    $adminExt[] = ['url' => $key, 'valueCode' => $val];
                }
            }

            $payload['address'] = [[
                'use' => 'work',
                'type' => 'both',
                'line' => array_values(array_filter([$dto->addressLine])),
                'postalCode' => $dto->postalCode,
                'country' => 'ID',
                'extension' => $adminExt !== [] ? [[
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode',
                    'extension' => $adminExt,
                ]] : [],
            ]];
        }

        $partOfRef = null;
        if ($parent !== null) {
            $partOfRef = 'Organization/'.($parent->fhir_id ?: $parent->id);
        } elseif ($tenant?->satusehat_org_id) {
            $partOfRef = 'Organization/'.$tenant->satusehat_org_id;
        }

        if ($partOfRef !== null) {
            $payload['partOf'] = [
                'reference' => $partOfRef,
                'display' => $parent?->name ?? $tenant?->name,
            ];
        }

        return $payload;
    }
}
