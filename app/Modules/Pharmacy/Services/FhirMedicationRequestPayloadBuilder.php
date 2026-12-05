<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Services;

use App\Modules\Pharmacy\Domain\Enums\FhirMedicationRoute;
use App\Modules\Pharmacy\Domain\Enums\FhirOrderableDrugForm;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\MedicationRequestItem;
use App\Shared\Support\TenantContext;

/**
 * Builds HL7 FHIR R4 `MedicationRequest` payloads compliant with SATUSEHAT Kemenkes (KFA).
 *
 * Per FHIR R4 specification, each prescribed medication item becomes one `MedicationRequest`
 * resource linked together via `groupIdentifier` (`prescription_number`).
 */
final class FhirMedicationRequestPayloadBuilder
{
    /**
     * Build a FHIR R4 `Bundle` (`type: collection`) containing one `MedicationRequest` per item.
     *
     * @return array<string, mixed>
     */
    public function buildBundle(MedicationRequest $request): array
    {
        $request->loadMissing([
            'encounter.patient',
            'prescriber',
            'items.medication',
            'items.ingredients.medication',
        ]);

        $entries = [];
        foreach ($request->items->values() as $index => $item) {
            $resource = $this->buildForItem($request, $item, $index + 1);
            $entries[] = [
                'fullUrl' => 'urn:uuid:'.$item->id,
                'resource' => $resource,
            ];
        }

        return [
            'resourceType' => 'Bundle',
            'type' => 'collection',
            'timestamp' => now()->toIso8601String(),
            'entry' => $entries,
        ];
    }

    /**
     * Build a single HL7 FHIR R4 `MedicationRequest` resource for one prescribed item.
     *
     * @return array<string, mixed>
     */
    public function buildForItem(MedicationRequest $request, MedicationRequestItem $item, int $sequence = 1): array
    {
        $orgId = TenantContext::tenant()?->satusehat_org_id ?: TenantContext::tenant()?->code ?: 'RS';
        $encounter = $request->encounter;
        $patient = $encounter?->patient;
        $prescriber = $request->prescriber;

        $categoryCode = strtoupper((string) $encounter?->class) === 'RI' ? 'inpatient' : 'outpatient';
        $categoryDisplay = $categoryCode === 'inpatient' ? 'Inpatient' : 'Outpatient';

        $fhirStatus = $this->mapFhirStatus($request->status, $item->isStopped());

        $payload = [
            'resourceType' => 'MedicationRequest',
            'id' => $item->id,
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription/{$orgId}",
                    'use' => 'official',
                    'value' => sprintf('%s-%02d', $request->prescription_number, $sequence),
                ],
            ],
            'groupIdentifier' => [
                'system' => "http://sys-ids.kemkes.go.id/prescription-group/{$orgId}",
                'use' => 'official',
                'value' => $request->prescription_number,
            ],
            'status' => $fhirStatus,
            'intent' => 'order',
            'category' => [
                [
                    'coding' => [
                        [
                            'system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category',
                            'code' => $categoryCode,
                            'display' => $categoryDisplay,
                        ],
                    ],
                ],
            ],
            'priority' => $request->priority ?: 'routine',
            'medicationCodeableConcept' => $this->buildMedicationConcept($item),
            'subject' => [
                'reference' => 'Patient/'.($patient?->id ?? 'unknown'),
                'display' => $patient?->full_name ?? 'Pasien',
            ],
            'encounter' => [
                'reference' => 'Encounter/'.$request->encounter_id,
                'display' => $encounter?->encounter_number ?? $request->encounter_id,
            ],
            'authoredOn' => $request->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'requester' => [
                'reference' => 'Practitioner/'.$request->prescriber_id,
                'display' => $prescriber?->name ?? 'Dokter Penulis Resep',
            ],
            'dosageInstruction' => [
                $this->buildDosageInstruction($item),
            ],
            'dispenseRequest' => $this->buildDispenseRequest($item, $orgId),
        ];

        return $payload;
    }

    /**
     * Map internal HIS prescription workflow status (`send`, `dispensed`, etc.)
     * to strict HL7 FHIR R4 `medicationrequest-status` ValueSet.
     */
    private function mapFhirStatus(string $internalStatus, bool $itemStopped): string
    {
        if ($itemStopped) {
            return 'stopped';
        }

        return match (strtolower($internalStatus)) {
            'send', 'active', 'reviewed' => 'active',
            'dispensed', 'completed' => 'completed',
            'stopped' => 'stopped',
            'cancelled' => 'cancelled',
            'on-hold' => 'on-hold',
            'draft' => 'draft',
            default => 'active',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildMedicationConcept(MedicationRequestItem $item): array
    {
        if ($item->is_compound) {
            $ingredientNames = $item->ingredients
                ->map(static fn ($ing): string => trim(($ing->medication?->name ?? 'Bahan').' '.$ing->qty.' '.$ing->uom))
                ->implode(' + ');

            return [
                'coding' => [
                    [
                        'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                        'code' => 'SD',
                        'display' => 'Gives of such doses (Compound / Racikan)',
                    ],
                ],
                'text' => trim(($item->compound_name ?: 'Obat Racikan').($ingredientNames !== '' ? " ({$ingredientNames})" : '')),
            ];
        }

        $med = $item->medication;
        $codings = [];

        if (! empty($med?->kfa_code)) {
            $codings[] = [
                'system' => 'http://sys-ids.kemkes.go.id/kfa',
                'code' => $med->kfa_code,
                'display' => $med->name,
            ];
        }

        if (! empty($med?->snomed_code)) {
            $codings[] = [
                'system' => 'http://snomed.info/sct',
                'code' => $med->snomed_code,
                'display' => $med->name,
            ];
        }

        if (! empty($med?->atc_code)) {
            $codings[] = [
                'system' => 'http://www.whocc.no/atc',
                'code' => $med->atc_code,
                'display' => $med->name,
            ];
        }

        if ($codings === []) {
            $codings[] = [
                'system' => 'http://sys-ids.kemkes.go.id/kfa',
                'code' => $med?->substance_code ?: ($med?->id ?? 'UNKNOWN'),
                'display' => $med?->name ?? 'Obat',
            ];
        }

        return [
            'coding' => $codings,
            'text' => $med?->name ?? 'Obat',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDosageInstruction(MedicationRequestItem $item): array
    {
        $routeEnum = $item->route !== null ? FhirMedicationRoute::tryFrom(strtoupper($item->route)) : null;

        $sigParts = array_filter([
            $item->dose,
            $item->frequency,
            $routeEnum?->labelId() ?? $item->route,
            $item->instructions,
        ]);

        $instruction = [
            'sequence' => 1,
            'text' => implode(' — ', $sigParts) ?: 'Sesuai petunjuk dokter',
        ];

        if (! empty($item->instructions)) {
            $instruction['patientInstruction'] = $item->instructions;
        }

        // Parse structured frequency (e.g. "3x1", "2x sehari") into FHIR timing.repeat
        if (! empty($item->frequency) && preg_match('/(\d+)\s*[xX×]/', $item->frequency, $matches) === 1) {
            $instruction['timing'] = [
                'repeat' => [
                    'frequency' => (int) $matches[1],
                    'period' => 1,
                    'periodUnit' => 'd',
                ],
            ];
        }

        if ($routeEnum !== null) {
            $instruction['route'] = [
                'coding' => [
                    [
                        'system' => 'http://snomed.info/sct',
                        'code' => $routeEnum->snomedCode(),
                        'display' => $routeEnum->display(),
                    ],
                ],
            ];
        }

        // Parse structured doseQuantity (e.g. "500 mg", "10 IU", "1 tablet")
        if (! empty($item->dose) && preg_match('/^(\d+(?:[.,]\d+)?)\s*(.*)$/', trim($item->dose), $doseMatch) === 1) {
            $doseValue = (float) str_replace(',', '.', $doseMatch[1]);
            $doseUnit = trim($doseMatch[2]) !== '' ? trim($doseMatch[2]) : 'unit';

            $instruction['doseAndRate'] = [
                [
                    'type' => [
                        'coding' => [
                            [
                                'system' => 'http://terminology.hl7.org/CodeSystem/dose-rate-type',
                                'code' => 'ordered',
                                'display' => 'Ordered',
                            ],
                        ],
                    ],
                    'doseQuantity' => [
                        'value' => $doseValue,
                        'unit' => $doseUnit,
                        'system' => 'http://unitsofmeasure.org',
                        'code' => $doseUnit,
                    ],
                ],
            ];
        }

        return $instruction;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDispenseRequest(MedicationRequestItem $item, string $orgId): array
    {
        $drugForm = FhirOrderableDrugForm::resolve(
            $item->dosage_form ?? $item->medication?->dosage_form,
            $item->is_compound ? $item->compound_name : $item->medication?->name,
        );

        $dispense = [
            'quantity' => [
                'value' => (float) $item->qty,
                'unit' => $drugForm->labelId(),
                'system' => FhirOrderableDrugForm::SYSTEM,
                'code' => $drugForm->value,
            ],
            'performer' => [
                'reference' => "Organization/{$orgId}",
                'display' => TenantContext::tenant()?->name ?? 'Instalasi Farmasi',
            ],
        ];

        if (! empty($item->duration) && preg_match('/(\d+)/', $item->duration, $durMatch) === 1) {
            $dispense['expectedSupplyDuration'] = [
                'value' => (int) $durMatch[1],
                'unit' => 'days',
                'system' => 'http://unitsofmeasure.org',
                'code' => 'd',
            ];
        }

        return $dispense;
    }
}
