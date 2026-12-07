<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Models\Condition;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterLocation;
use App\Modules\Clinical\Models\EncounterParticipant;

/**
 * Membangun payload HL7 FHIR R4 Encounter sesuai profil SATUSEHAT Kemenkes RI.
 *
 * Memastikan tidak ada atribut bernilai `null` pada root maupun sub-objek JSON FHIR.
 */
final class FhirEncounterPayloadBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(Encounter $encounter): array
    {
        $encounter->loadMissing([
            'patient',
            'dpjp',
            'location',
            'serviceProvider',
            'participants.practitioner',
            'encounterLocations.location',
            'conditions',
        ]);

        $class = $encounter->class instanceof FhirEncounterClass
            ? $encounter->class
            : FhirEncounterClass::from((string) $encounter->class);

        $status = $encounter->status instanceof FhirEncounterStatus
            ? $encounter->status
            : FhirEncounterStatus::from((string) $encounter->status);

        $priority = $encounter->priority_code instanceof FhirEncounterPriority
            ? $encounter->priority_code
            : FhirEncounterPriority::tryFrom((string) $encounter->priority_code) ?? FhirEncounterPriority::ROUTINE;

        $orgRefId = $encounter->serviceProvider?->fhir_id ?: ($encounter->serviceProvider?->id ?? $encounter->tenant_id);

        $payload = [
            'resourceType' => 'Encounter',
            'id' => $encounter->fhir_id ?: $encounter->id,
            'identifier' => [
                [
                    'system' => 'http://sys-ids.kemkes.go.id/encounter/'.$orgRefId,
                    'value' => $encounter->encounter_number,
                ],
            ],
            'status' => $status->value,
            'class' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code' => $class->fhirCode(),
                'display' => $class->fhirDisplay(),
            ],
            'priority' => [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActPriority',
                        'code' => $priority->value,
                        'display' => $priority->fhirDisplay(),
                    ],
                ],
            ],
            'subject' => [
                'reference' => 'Patient/'.($encounter->patient?->ihs_patient_id ?: $encounter->patient_id),
                'display' => $encounter->patient?->full_name ?? 'Pasien',
            ],
        ];

        $participants = $this->buildParticipants($encounter);
        if ($participants !== []) {
            $payload['participant'] = $participants;
        }

        if ($encounter->appointment_id !== null) {
            $payload['appointment'] = [
                [
                    'reference' => 'Appointment/'.$encounter->appointment_id,
                ],
            ];
        }

        $period = [
            'start' => ($encounter->admitted_at ?? now())->toIso8601String(),
        ];
        if ($encounter->discharged_at !== null) {
            $period['end'] = $encounter->discharged_at->toIso8601String();
        }
        $payload['period'] = $period;

        if ($encounter->reason_text !== null && trim($encounter->reason_text) !== '') {
            $payload['reasonCode'] = [
                [
                    'text' => trim($encounter->reason_text),
                ],
            ];
        }

        $diagnoses = $this->buildDiagnoses($encounter);
        if ($diagnoses !== []) {
            $payload['diagnosis'] = $diagnoses;
        }

        $hospitalization = $this->buildHospitalization($encounter);
        if ($hospitalization !== []) {
            $payload['hospitalization'] = $hospitalization;
        }

        $locations = $this->buildLocations($encounter);
        if ($locations !== []) {
            $payload['location'] = $locations;
        }

        $statusHistory = $this->buildStatusHistory($encounter);
        if ($statusHistory !== []) {
            $payload['statusHistory'] = $statusHistory;
        }

        if ($encounter->serviceProvider !== null) {
            $payload['serviceProvider'] = [
                'reference' => 'Organization/'.($encounter->serviceProvider->fhir_id ?: $encounter->serviceProvider->id),
                'display' => $encounter->serviceProvider->name,
            ];
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildParticipants(Encounter $encounter): array
    {
        $entries = [];

        foreach ($encounter->participants as $participant) {
            /** @var EncounterParticipant $participant */
            $code = match ($participant->role) {
                'dpjp' => ['ATND', 'attender'],
                'consultant' => ['CON', 'consultant'],
                'primary_nurse' => ['SPRF', 'secondary performer'],
                default => ['PART', 'Participation'],
            };

            $prac = $participant->practitioner;
            $refId = $prac?->ihs_practitioner_id ?: $participant->practitioner_id;

            $entry = [
                'type' => [
                    [
                        'coding' => [
                            [
                                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                                'code' => $code[0],
                                'display' => $code[1],
                            ],
                        ],
                    ],
                ],
                'individual' => [
                    'reference' => 'Practitioner/'.$refId,
                ],
            ];

            if ($prac?->full_name) {
                $entry['individual']['display'] = $prac->full_name;
            }

            $entries[] = $entry;
        }

        if ($entries === [] && $encounter->dpjp_practitioner_id !== null) {
            $refId = $encounter->dpjp?->ihs_practitioner_id ?: $encounter->dpjp_practitioner_id;
            $individual = ['reference' => 'Practitioner/'.$refId];
            if ($encounter->dpjp?->full_name) {
                $individual['display'] = $encounter->dpjp->full_name;
            }

            $entries[] = [
                'type' => [
                    [
                        'coding' => [
                            [
                                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                                'code' => 'ATND',
                                'display' => 'attender',
                            ],
                        ],
                    ],
                ],
                'individual' => $individual,
            ];
        }

        return $entries;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildDiagnoses(Encounter $encounter): array
    {
        $diagnoses = [];
        $rank = 1;

        foreach ($encounter->conditions as $condition) {
            /** @var Condition $condition */
            $roleCode = match ($condition->type) {
                'admission' => ['AD', 'Admission diagnosis'],
                'discharge' => ['DD', 'Discharge diagnosis'],
                default => ['CC', 'Chief complaint'],
            };

            $diagnoses[] = [
                'condition' => [
                    'reference' => 'Condition/'.$condition->id,
                    'display' => $condition->display,
                ],
                'use' => [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                            'code' => $roleCode[0],
                            'display' => $roleCode[1],
                        ],
                    ],
                ],
                'rank' => $rank++,
            ];
        }

        return $diagnoses;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHospitalization(Encounter $encounter): array
    {
        $hosp = [];

        if ($encounter->admission_source !== null && $encounter->admission_source !== '') {
            $admitMap = match ($encounter->admission_source) {
                'referral' => ['hosp-trans', 'Transferred from other hospital'],
                'igd_transfer' => ['emd', 'From accident/emergency department'],
                'outpatient_transfer' => ['outp', 'From outpatient department'],
                default => ['other', 'Other'],
            };

            $hosp['admitSource'] = [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/admit-source',
                        'code' => $admitMap[0],
                        'display' => $admitMap[1],
                    ],
                ],
            ];
        }

        if ($encounter->discharge_disposition !== null && $encounter->discharge_disposition !== '') {
            $dispMap = match ($encounter->discharge_disposition) {
                'home' => ['home', 'Home'],
                'referred' => ['other-hcf', 'Other healthcare facility'],
                'aps' => ['aadvice', 'Left against advice'],
                'deceased' => ['exp', 'Expired'],
                default => ['oth', 'Other'],
            };

            $hosp['dischargeDisposition'] = [
                'coding' => [
                    [
                        'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
                        'code' => $dispMap[0],
                        'display' => $dispMap[1],
                    ],
                ],
            ];
        }

        return $hosp;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildLocations(Encounter $encounter): array
    {
        $locations = [];

        foreach ($encounter->encounterLocations as $encLocation) {
            /** @var EncounterLocation $encLocation */
            $loc = $encLocation->location;
            $locRef = ['reference' => 'Location/'.($loc?->fhir_id ?: $encLocation->location_id)];
            if ($loc?->name) {
                $locRef['display'] = $loc->name;
            }

            $period = [
                'start' => $encLocation->started_at->toIso8601String(),
            ];
            if ($encLocation->ended_at !== null) {
                $period['end'] = $encLocation->ended_at->toIso8601String();
            }

            $locations[] = [
                'location' => $locRef,
                'status' => $encLocation->status ?: ($encLocation->ended_at ? 'completed' : 'active'),
                'period' => $period,
            ];
        }

        if ($locations === [] && $encounter->location_id !== null) {
            $locRef = ['reference' => 'Location/'.($encounter->location?->fhir_id ?: $encounter->location_id)];
            if ($encounter->location?->name) {
                $locRef['display'] = $encounter->location->name;
            }

            $locations[] = [
                'location' => $locRef,
                'status' => $encounter->discharged_at !== null ? 'completed' : 'active',
                'period' => [
                    'start' => ($encounter->admitted_at ?? now())->toIso8601String(),
                ],
            ];
        }

        return $locations;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildStatusHistory(Encounter $encounter): array
    {
        $raw = $encounter->status_history ?? [];
        $sanitized = [];

        foreach ($raw as $entry) {
            if (! is_array($entry) || empty($entry['status']) || empty($entry['period']['start'])) {
                continue;
            }

            $period = ['start' => (string) $entry['period']['start']];
            if (! empty($entry['period']['end'])) {
                $period['end'] = (string) $entry['period']['end'];
            }

            $sanitized[] = [
                'status' => (string) $entry['status'],
                'period' => $period,
            ];
        }

        return $sanitized;
    }
}
