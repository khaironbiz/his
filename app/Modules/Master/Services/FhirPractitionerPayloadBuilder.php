<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Models\Practitioner;
use App\Shared\Support\TenantContext;

/**
 * Builds an HL7 FHIR R4 / SATUSEHAT Kemenkes Practitioner JSON resource.
 */
final class FhirPractitionerPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(Practitioner $practitioner, bool $includeRawNik = false): array
    {
        $tenant = TenantContext::tenant();
        $tenantCode = $tenant?->code ?? 'default';

        $identifiers = [];

        if ($practitioner->ihs_practitioner_id) {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/ihs-number',
                'value' => $practitioner->ihs_practitioner_id,
            ];
        }

        if ($includeRawNik && is_string($practitioner->nik_encrypted) && $practitioner->nik_encrypted !== '') {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/nik',
                'value' => $practitioner->nik_encrypted,
            ];
        } elseif ($practitioner->maskedNik() !== null) {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/nik',
                'value' => $practitioner->maskedNik(),
            ];
        }

        if ($practitioner->str_number) {
            $identifiers[] = [
                'use' => 'official',
                'system' => 'https://fhir.kemkes.go.id/id/str',
                'value' => $practitioner->str_number,
            ];
        }

        if ($practitioner->sip_number) {
            $identifiers[] = [
                'use' => 'secondary',
                'system' => 'urn:oid:his:sip:'.$tenantCode,
                'value' => $practitioner->sip_number,
            ];
        }

        if ($practitioner->bpjs_dpjp_code) {
            $identifiers[] = [
                'use' => 'secondary',
                'system' => 'urn:oid:bpjs:dpjp',
                'value' => $practitioner->bpjs_dpjp_code,
            ];
        }

        $nameEntry = [
            'use' => 'official',
            'text' => $practitioner->formattedName(),
        ];

        if ($practitioner->prefix_title) {
            $nameEntry['prefix'] = [$practitioner->prefix_title];
        }

        if ($practitioner->suffix_title) {
            $nameEntry['suffix'] = [$practitioner->suffix_title];
        }

        $payload = [
            'resourceType' => 'Practitioner',
            'active' => (bool) $practitioner->is_active,
            'name' => [$nameEntry],
        ];

        if ($practitioner->fhir_id || $practitioner->ihs_practitioner_id) {
            $payload['id'] = $practitioner->fhir_id ?: $practitioner->ihs_practitioner_id;
        }

        if ($identifiers !== []) {
            $payload['identifier'] = $identifiers;
        }

        $telecom = [];
        if ($practitioner->phone) {
            $telecom[] = [
                'system' => 'phone',
                'value' => $practitioner->phone,
                'use' => 'work',
            ];
        }
        if ($practitioner->email) {
            $telecom[] = [
                'system' => 'email',
                'value' => $practitioner->email,
                'use' => 'work',
            ];
        }
        if ($telecom !== []) {
            $payload['telecom'] = $telecom;
        }

        if ($practitioner->gender) {
            $payload['gender'] = $practitioner->gender;
        }

        if ($practitioner->birth_date !== null) {
            $payload['birthDate'] = $practitioner->birth_date->format('Y-m-d');
        }

        $qualifications = [];
        if ($practitioner->str_number) {
            $strQual = [
                'identifier' => [
                    [
                        'system' => 'https://fhir.kemkes.go.id/id/str',
                        'value' => $practitioner->str_number,
                    ],
                ],
                'code' => [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/v2-0360',
                            'code' => 'STR',
                            'display' => $practitioner->str_is_lifetime
                                ? 'Surat Tanda Registrasi (Seumur Hidup)'
                                : 'Surat Tanda Registrasi',
                        ],
                    ],
                    'text' => $practitioner->str_is_lifetime ? 'STR Seumur Hidup' : 'STR',
                ],
            ];

            $period = array_filter([
                'start' => $practitioner->str_issued_at?->format('Y-m-d'),
                'end' => $practitioner->str_is_lifetime ? null : $practitioner->str_valid_until?->format('Y-m-d'),
            ]);
            if ($period !== []) {
                $strQual['period'] = $period;
            }

            $qualifications[] = $strQual;
        }

        if ($practitioner->sip_number) {
            $sipQual = [
                'identifier' => [
                    [
                        'system' => 'urn:oid:his:sip:'.$tenantCode,
                        'value' => $practitioner->sip_number,
                    ],
                ],
                'code' => [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/v2-0360',
                            'code' => 'SIP',
                            'display' => 'Surat Izin Praktik',
                        ],
                    ],
                    'text' => 'SIP',
                ],
            ];

            $period = array_filter([
                'start' => $practitioner->sip_issued_at?->format('Y-m-d'),
                'end' => $practitioner->sip_valid_until?->format('Y-m-d'),
            ]);
            if ($period !== []) {
                $sipQual['period'] = $period;
            }

            $qualifications[] = $sipQual;
        }

        if ($qualifications !== []) {
            $payload['qualification'] = $qualifications;
        }

        return $payload;
    }
}
