<?php

declare(strict_types=1);

namespace App\Modules\Patient\Services;

use App\Modules\Patient\Domain\DTOs\RegisterPatientDto;
use App\Modules\Patient\Domain\Enums\KemenkesCodebook;

/**
 * Builds a SATUSEHAT-compliant HL7 FHIR R4 Patient JSON payload from Kemenkes RME data.
 */
final class FhirPatientPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(string $mrn, RegisterPatientDto $dto): array
    {
        $identifiers = [
            [
                'use' => 'official',
                'system' => 'urn:oid:his:mrn',
                'value' => $mrn,
            ],
        ];

        if ($dto->nik) {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/nik',
                'value' => $dto->nik,
            ];
        }

        if ($dto->motherNik) {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/nik-ibu',
                'value' => $dto->motherNik,
            ];
        }

        $telecom = [];
        if ($dto->mobilePhone) {
            $telecom[] = ['system' => 'phone', 'value' => $dto->mobilePhone, 'use' => 'mobile'];
        }
        if ($dto->homePhone) {
            $telecom[] = ['system' => 'phone', 'value' => $dto->homePhone, 'use' => 'home'];
        }
        if ($dto->email) {
            $telecom[] = ['system' => 'email', 'value' => $dto->email, 'use' => 'home'];
        }

        $payload = [
            'resourceType' => 'Patient',
            'active' => true,
            'identifier' => $identifiers,
            'name' => [['use' => 'official', 'text' => $dto->fullName]],
            'gender' => $dto->gender,
            'deceasedBoolean' => false,
            'communication' => [
                [
                    'language' => [
                        'coding' => [[
                            'system' => 'urn:ietf:bcp:47',
                            'code' => $dto->languageCode,
                        ]],
                    ],
                    'preferred' => true,
                ],
            ],
        ];

        if ($dto->birthDate) {
            $payload['birthDate'] = $dto->birthDate;
        }

        if ($telecom !== []) {
            $payload['telecom'] = $telecom;
        }

        if ($dto->maritalStatusCode && isset(KemenkesCodebook::MARITAL_STATUSES[$dto->maritalStatusCode])) {
            $m = KemenkesCodebook::MARITAL_STATUSES[$dto->maritalStatusCode];
            $payload['maritalStatus'] = [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/v3-MaritalStatus',
                    'code' => $m['fhir_code'],
                    'display' => $m['fhir_display'],
                ]],
                'text' => $m['label'],
            ];
        }

        if ($dto->multipleBirthOrder !== null) {
            $payload['multipleBirthInteger'] = $dto->multipleBirthOrder;
        }

        if ($dto->ktpAddressLine || $dto->ktpProvinceCode) {
            $adminExtensions = [];
            foreach ([
                'province' => $dto->ktpProvinceCode,
                'city' => $dto->ktpCityCode,
                'district' => $dto->ktpDistrictCode,
                'village' => $dto->ktpVillageCode,
                'rt' => $dto->ktpRt,
                'rw' => $dto->ktpRw,
            ] as $url => $val) {
                if ($val) {
                    $adminExtensions[] = ['url' => $url, 'valueCode' => $val];
                }
            }

            $payload['address'] = [[
                'use' => 'home',
                'line' => array_values(array_filter([$dto->ktpAddressLine])),
                'postalCode' => $dto->ktpPostalCode,
                'country' => $dto->countryCode,
                'extension' => $adminExtensions !== [] ? [[
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode',
                    'extension' => $adminExtensions,
                ]] : [],
            ]];
        }

        return $payload;
    }
}
