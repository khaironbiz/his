<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Services;

use App\Modules\Pharmacy\Domain\Enums\FhirMedicationRoute;
use App\Modules\Pharmacy\Domain\Enums\FhirOrderableDrugForm;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\MedicationRequestItem;
use App\Modules\Procurement\Contracts\ManufacturerReaderInterface;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Builds HL7 FHIR R4 `MedicationRequest` payloads aligned with the official
 * **SATUSEHAT Kemenkes RI** specification (`contained[Medication]` + `medicationReference`,
 * KFA ingredients, `medication-form` `BSxxx`, `MedicationType` extension, WHO ATC `route`,
 * `v3-orderableDrugForm` quantities, and `Condition` `reasonReference`).
 */
final class FhirMedicationRequestPayloadBuilder
{
    /**
     * Build a FHIR R4 `Bundle` (`type: collection`, compliant with invariant `bdl-1`)
     * containing one SATUSEHAT-compliant `MedicationRequest` per prescribed item.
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

        $reasonReferences = $this->resolveReasonReferences($request->encounter_id);

        $entries = [];
        foreach ($request->items->values() as $index => $item) {
            $resource = $this->buildForItem($request, $item, $index + 1, $reasonReferences);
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
     * Build a single SATUSEHAT Kemenkes HL7 FHIR R4 `MedicationRequest` resource.
     *
     * @param  array<int, array{reference: string, display: string}>|null  $reasonReferences
     * @return array<string, mixed>
     */
    public function buildForItem(
        MedicationRequest $request,
        MedicationRequestItem $item,
        int $sequence = 1,
        ?array $reasonReferences = null,
    ): array {
        $orgId = TenantContext::tenant()?->satusehat_org_id ?: TenantContext::tenant()?->code ?: 'RS';
        $encounter = $request->encounter;
        $patient = $encounter?->patient;
        $prescriber = $request->prescriber;

        $encounterClass = $encounter?->class instanceof \BackedEnum
            ? (string) $encounter->class->value
            : (string) $encounter?->class;

        $categoryCode = ! empty($request->category)
            ? strtolower((string) $request->category)
            : (strtoupper($encounterClass) === 'RI' ? 'inpatient' : 'outpatient');
        $categoryDisplay = match ($categoryCode) {
            'inpatient' => 'Inpatient',
            'community' => 'Community',
            'discharge' => 'Discharge',
            default => 'Outpatient',
        };
        $fhirStatus = $this->mapFhirStatus($request->status, $item->isStopped());

        $drugForm = FhirOrderableDrugForm::resolve(
            $item->dosage_form ?? $item->medication?->dosage_form,
            $item->is_compound ? $item->compound_name : $item->medication?->name,
        );

        $registrationCode = $encounter?->encounter_number ?: $request->encounter_id;
        $containedMedId = sprintf('%s-med%03d', preg_replace('/[^A-Za-z0-9\-]/', '', $registrationCode), $sequence);
        $authoredAt = $request->created_at ?? now();

        $payload = [
            'resourceType' => 'MedicationRequest',
            'id' => $item->id,
            'contained' => [
                $this->buildContainedMedication($item, $containedMedId, $orgId, $drugForm),
            ],
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription/{$orgId}",
                    'use' => 'official',
                    'value' => $request->prescription_number,
                ],
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription-item/{$orgId}",
                    'use' => 'official',
                    'value' => sprintf('%s-%d', $request->prescription_number, $sequence),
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
            'medicationReference' => [
                'reference' => '#'.$containedMedId,
            ],
            'subject' => [
                'reference' => 'Patient/'.($patient?->ihs_patient_id ?: ($patient?->id ?? 'unknown')),
                'display' => $patient?->full_name ?? 'Pasien',
            ],
            'encounter' => [
                'reference' => 'Encounter/'.$request->encounter_id,
                'display' => $encounter?->encounter_number ?? $request->encounter_id,
            ],
            'authoredOn' => $authoredAt->toIso8601String(),
            'requester' => [
                'reference' => 'Practitioner/'.$request->prescriber_id,
                'display' => $prescriber?->name ?? 'Dokter Penulis Resep',
            ],
        ];

        $reasons = $reasonReferences ?? $this->resolveReasonReferences($request->encounter_id);
        if ($reasons !== []) {
            $payload['reasonReference'] = $reasons;
        }

        $payload['dosageInstruction'] = [
            $this->buildDosageInstruction($item, $drugForm),
        ];

        $payload['dispenseRequest'] = $this->buildDispenseRequest($item, $orgId, $drugForm, $authoredAt);

        return $payload;
    }

    /**
     * Build the contained Kemenkes `Medication` resource (profile, form `BSxxx`, KFA ingredients, `MedicationType`).
     *
     * @return array<string, mixed>
     */
    private function buildContainedMedication(
        MedicationRequestItem $item,
        string $containedId,
        string $orgId,
        FhirOrderableDrugForm $drugForm,
    ): array {
        $med = $item->medication;
        $identifierValue = $item->is_compound
            ? ($item->compound_code ?: ($med?->kfa_code ?: ($med?->substance_code ?: $item->id)))
            : ($med?->kfa_code ?: ($med?->substance_code ?: $item->id));
        $medTypeCode = strtoupper((string) ($item->medication_type ?: ($item->is_compound ? 'SD' : 'NC')));
        $medTypeDisplay = match ($medTypeCode) {
            'SD' => 'Gives of such doses',
            'EP' => 'Divided into equal parts',
            default => 'Non-compound',
        };

        $ingredients = [];
        if ($item->is_compound && $item->ingredients->isNotEmpty()) {
            foreach ($item->ingredients as $ing) {
                $ingMed = $ing->medication;
                $ingredients[] = [
                    'itemCodeableConcept' => [
                        'coding' => [
                            [
                                'system' => 'http://sys-ids.kemkes.go.id/kfa',
                                'code' => $ingMed?->kfa_code ?: ($ingMed?->substance_code ?: $ing->medication_id),
                                'display' => $ingMed?->name ?? 'Bahan Racikan',
                            ],
                        ],
                    ],
                    'isActive' => true,
                    'strength' => [
                        'numerator' => [
                            'value' => (float) $ing->qty,
                            'system' => 'http://unitsofmeasure.org',
                            'code' => $ing->uom ?: 'mg',
                        ],
                        'denominator' => [
                            'value' => 1,
                            'system' => FhirOrderableDrugForm::SYSTEM,
                            'code' => $drugForm->value,
                        ],
                    ],
                ];
            }
        } elseif ($med !== null && $med->activeIngredients->isNotEmpty()) {
            foreach ($med->activeIngredients as $medIng) {
                $ingredients[] = [
                    'itemCodeableConcept' => [
                        'coding' => [
                            [
                                'system' => 'http://sys-ids.kemkes.go.id/kfa',
                                'code' => $medIng->kfa_substance_code ?: ($medIng->substance_code ?: ($med->kfa_code ?: $med->id)),
                                'display' => $medIng->substance_name,
                            ],
                        ],
                    ],
                    'isActive' => (bool) $medIng->is_active,
                    'strength' => [
                        'numerator' => [
                            'value' => (float) ($medIng->strength_numerator_value ?? 1.0),
                            'system' => 'http://unitsofmeasure.org',
                            'code' => $medIng->strength_numerator_uom ?: 'mg',
                        ],
                        'denominator' => [
                            'value' => (float) ($medIng->strength_denominator_value ?? 1.0),
                            'system' => FhirOrderableDrugForm::SYSTEM,
                            'code' => $medIng->strength_denominator_uom ?: $drugForm->value,
                        ],
                    ],
                ];
            }
        } else {
            [$strengthVal, $strengthUnit] = $this->parseNumericAndUnit($item->dose, 1.0, 'mg');
            $ingredients[] = [
                'itemCodeableConcept' => [
                    'coding' => [
                        [
                            'system' => 'http://sys-ids.kemkes.go.id/kfa',
                            'code' => $med?->kfa_code ?: ($med?->substance_code ?: ($med?->id ?? 'UNKNOWN')),
                            'display' => $med?->name ?? ($item->compound_name ?: 'Obat'),
                        ],
                    ],
                ],
                'isActive' => true,
                'strength' => [
                    'numerator' => [
                        'value' => $strengthVal,
                        'system' => 'http://unitsofmeasure.org',
                        'code' => $strengthUnit,
                    ],
                    'denominator' => [
                        'value' => 1,
                        'system' => FhirOrderableDrugForm::SYSTEM,
                        'code' => $drugForm->value,
                    ],
                ],
            ];
        }

        $contained = [
            'resourceType' => 'Medication',
            'meta' => [
                'profile' => [
                    'https://fhir.kemkes.go.id/r4/StructureDefinition/Medication',
                ],
            ],
            'id' => $containedId,
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/medication/{$orgId}",
                    'use' => 'official',
                    'value' => (string) $identifierValue,
                ],
            ],
            'status' => 'active',
            'form' => [
                'coding' => [
                    [
                        'system' => FhirOrderableDrugForm::KEMKES_FORM_SYSTEM,
                        'code' => $med?->kfa_dosage_form_code ?: $drugForm->kemkesFormCode(),
                        'display' => $med?->kfa_dosage_form_name ?: $drugForm->labelId(),
                    ],
                ],
            ],
            'ingredient' => $ingredients,
            'extension' => [
                [
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                    'valueCodeableConcept' => [
                        'coding' => [
                            [
                                'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                                'code' => $medTypeCode,
                                'display' => $medTypeDisplay,
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $manufacturerRef = $this->resolveManufacturerReference($med);
        if ($manufacturerRef !== null) {
            $contained['manufacturer'] = $manufacturerRef;
        }

        return $contained;
    }

    /**
     * Build HL7 FHIR R4 `Medication.manufacturer` (`Reference(Organization)`) per SATUSEHAT Kemenkes.
     *
     * @return array{reference?: string, display: string}|null
     */
    private function resolveManufacturerReference(?Medication $med): ?array
    {
        if ($med === null) {
            return null;
        }

        $display = $med->manufacturer_name;
        $satusehatOrgId = null;

        if (! empty($med->manufacturer_id)) {
            $mfr = app(ManufacturerReaderInterface::class)->findById((string) $med->manufacturer_id);
            if ($mfr !== null) {
                $display = $mfr['name'];
                $satusehatOrgId = $mfr['satusehat_org_id'];
            }
        }

        if (empty($display) && empty($satusehatOrgId)) {
            return null;
        }

        $ref = [];
        if (! empty($satusehatOrgId)) {
            $ref['reference'] = "Organization/{$satusehatOrgId}";
        }
        $ref['display'] = (string) ($display ?: $satusehatOrgId);

        return $ref;
    }

    /**
     * @return array<int, array{reference: string, display: string}>
     */
    private function resolveReasonReferences(string $encounterId): array
    {
        $tenantId = TenantContext::id();
        $query = DB::table(SchemaTable::name('clinical.conditions'))
            ->where('encounter_id', $encounterId);

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        return $query
            ->orderBy('created_at')
            ->get(['id', 'code', 'display'])
            ->map(static fn (object $row): array => [
                'reference' => 'Condition/'.$row->id,
                'display' => trim((string) $row->display) !== '' ? (string) $row->display : (string) $row->code,
            ])
            ->values()
            ->all();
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
    private function buildDosageInstruction(MedicationRequestItem $item, FhirOrderableDrugForm $drugForm): array
    {
        $routeEnum = $item->route !== null ? FhirMedicationRoute::tryFrom(strtoupper($item->route)) : null;

        $sigParts = array_filter([
            $item->dose,
            $item->frequency,
            $routeEnum?->labelId() ?? $item->route,
            $item->duration ? "selama {$item->duration}" : null,
            $item->instructions,
        ]);

        $instruction = [
            'sequence' => 1,
            'text' => implode(' — ', $sigParts) ?: 'Sesuai petunjuk dokter',
        ];

        $lowerText = mb_strtolower(trim(($item->frequency ?? '').' '.($item->instructions ?? '')));

        if ((bool) $item->until_finished || str_contains($lowerText, 'sampai habis') || str_contains($lowerText, 'habiskan')) {
            $instruction['additionalInstruction'] = [
                [
                    'coding' => [
                        [
                            'system' => 'http://snomed.info/sct',
                            'code' => '421984009',
                            'display' => 'Until finished',
                        ],
                    ],
                ],
            ];
        }

        if (! empty($item->instructions)) {
            $instruction['patientInstruction'] = $item->instructions;
        }

        // Parse structured frequency (hourly e.g. "tiap 8 jam" / "q8h", or daily e.g. "3x1", "2x sehari")
        $repeat = null;
        if (! empty($item->frequency)) {
            if (preg_match('/(?:tiap|per|setiap)\s*(\d+)\s*jam|\bq(\d+)h\b/i', $item->frequency, $hourMatch) === 1) {
                $hours = (int) (! empty($hourMatch[1]) ? $hourMatch[1] : $hourMatch[2]);
                if ($hours > 0) {
                    $repeat = [
                        'frequency' => 1,
                        'period' => $hours,
                        'periodUnit' => 'h',
                    ];
                }
            } elseif (preg_match('/(\d+)\s*[xX×]/', $item->frequency, $matches) === 1) {
                $repeat = [
                    'frequency' => (int) $matches[1],
                    'period' => 1,
                    'periodUnit' => 'd',
                ];
            }
        }

        if ($repeat !== null) {
            $when = ! empty($item->timing_when)
                ? [strtoupper((string) $item->timing_when)]
                : $this->inferTimingWhen($lowerText);

            if ($when !== []) {
                $repeat['when'] = $when;
            }

            $instruction['timing'] = ['repeat' => $repeat];
        }

        if ($routeEnum !== null) {
            $instruction['route'] = [
                'coding' => [
                    [
                        'system' => FhirMedicationRoute::ATC_SYSTEM,
                        'code' => $routeEnum->value,
                        'display' => $routeEnum->atcDisplay(),
                    ],
                ],
            ];
        }

        // Parse structured doseQuantity (e.g. "500 mg", "1 CAP", "1 tablet")
        if (! empty($item->dose) && preg_match('/^(\d+(?:[.,]\d+)?)\s*(.*)$/', trim($item->dose), $doseMatch) === 1) {
            $doseValue = (float) str_replace(',', '.', $doseMatch[1]);
            $rawUnit = trim($doseMatch[2]);
            $matchedForm = $rawUnit !== '' ? FhirOrderableDrugForm::tryFrom(strtoupper($rawUnit)) : null;

            if ($matchedForm !== null) {
                $doseQuantity = [
                    'value' => $doseValue,
                    'unit' => $matchedForm->value,
                    'system' => FhirOrderableDrugForm::SYSTEM,
                    'code' => $matchedForm->value,
                ];
            } elseif ($rawUnit !== '') {
                $doseQuantity = [
                    'value' => $doseValue,
                    'unit' => $rawUnit,
                    'system' => 'http://unitsofmeasure.org',
                    'code' => $rawUnit,
                ];
            } else {
                $doseQuantity = [
                    'value' => $doseValue,
                    'unit' => $drugForm->value,
                    'system' => FhirOrderableDrugForm::SYSTEM,
                    'code' => $drugForm->value,
                ];
            }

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
                    'doseQuantity' => $doseQuantity,
                ],
            ];
        }

        return $instruction;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDispenseRequest(
        MedicationRequestItem $item,
        string $orgId,
        FhirOrderableDrugForm $drugForm,
        CarbonInterface $authoredAt,
    ): array {
        $supplyDays = (! empty($item->duration) && preg_match('/(\d+)/', $item->duration, $durMatch) === 1)
            ? (int) $durMatch[1]
            : null;

        $dispenseIntervalDays = max(1, (int) ($item->dispense_interval_days ?? 1));
        $repeatsAllowed = max(0, (int) ($item->repeats_allowed ?? 0));
        $validityStart = $item->validity_start ?? $authoredAt;
        $validityEnd = $item->validity_end
            ?? ($supplyDays !== null ? $validityStart->copy()->addDays($supplyDays) : $validityStart);

        $dispense = [
            'dispenseInterval' => [
                'value' => $dispenseIntervalDays,
                'unit' => 'days',
                'system' => 'http://unitsofmeasure.org',
                'code' => 'd',
            ],
            'validityPeriod' => [
                'start' => $validityStart->toIso8601String(),
                'end' => $validityEnd->toIso8601String(),
            ],
            'numberOfRepeatsAllowed' => $repeatsAllowed,
            'quantity' => [
                'value' => (float) $item->qty,
                'unit' => $drugForm->value,
                'system' => FhirOrderableDrugForm::SYSTEM,
                'code' => $drugForm->value,
            ],
        ];

        if ($supplyDays !== null) {
            $dispense['expectedSupplyDuration'] = [
                'value' => $supplyDays,
                'unit' => 'days',
                'system' => 'http://unitsofmeasure.org',
                'code' => 'd',
            ];
        }

        $dispense['performer'] = [
            'reference' => "Organization/{$orgId}",
            'display' => TenantContext::tenant()?->name ?? 'Instalasi Farmasi',
        ];

        return $dispense;
    }

    /**
     * @return array<int, string>
     */
    private function inferTimingWhen(string $lowerText): array
    {
        $when = [];
        if (str_contains($lowerText, 'sesudah makan') || str_contains($lowerText, 'setelah makan')) {
            $when[] = 'PC';
        } elseif (str_contains($lowerText, 'sebelum makan')) {
            $when[] = 'AC';
        }
        if (str_contains($lowerText, 'sebelum tidur') || str_contains($lowerText, 'malam')) {
            $when[] = 'HS';
        }

        return $when;
    }

    /**
     * @return array{0: float, 1: string}
     */
    private function parseNumericAndUnit(?string $raw, float $defaultVal, string $defaultUnit): array
    {
        if ($raw !== null && preg_match('/^(\d+(?:[.,]\d+)?)\s*([A-Za-z%\/]+)?/', trim($raw), $m) === 1) {
            return [
                (float) str_replace(',', '.', $m[1]),
                ! empty($m[2]) ? $m[2] : $defaultUnit,
            ];
        }

        return [$defaultVal, $defaultUnit];
    }
}
