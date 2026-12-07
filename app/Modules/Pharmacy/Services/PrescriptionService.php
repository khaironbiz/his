<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Services;

use App\Modules\Clinical\Contracts\PatientAllergyCheckerInterface;
use App\Modules\IAM\Models\User;
use App\Modules\Pharmacy\Models\Medication;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\MedicationRequestIngredient;
use App\Modules\Pharmacy\Models\MedicationRequestItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Handles e-prescribing (single & compound/racikan), Allergy CDS verification,
 * and permanent Stop-Medication with PIN re-verification.
 */
final class PrescriptionService
{
    public function __construct(
        private readonly PatientAllergyCheckerInterface $allergyChecker,
    ) {}

    /**
     * List all prescriptions for a given encounter (newest first).
     *
     * @return Collection<int, MedicationRequest>
     */
    public function listForEncounter(string $encounterId): Collection
    {
        return MedicationRequest::query()
            ->with(['prescriber', 'items.medication', 'items.ingredients.medication'])
            ->where('encounter_id', $encounterId)
            ->latest()
            ->get();
    }

    /**
     * Search tenant medications by keyword (name, substance_code, or kfa_code).
     *
     * @return Collection<int, Medication>
     */
    public function searchMedications(string $keyword, int $limit = 15): Collection
    {
        $trimmed = trim($keyword);
        if ($trimmed === '') {
            return new Collection;
        }

        $pattern = '%'.mb_strtolower($trimmed).'%';

        return Medication::query()
            ->where('is_active', true)
            ->where(static function ($query) use ($pattern): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(substance_code, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(kfa_code, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(kfa_pov_code, \'\')) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(kfa_display, \'\')) LIKE ?', [$pattern])
                    ->orWhereHas('activeIngredients', static function ($sub) use ($pattern): void {
                        $sub->whereRaw('LOWER(substance_name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(kfa_substance_code, \'\')) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(substance_code, \'\')) LIKE ?', [$pattern]);
                    });
            })
            ->orderBy('name')
            ->limit($limit)
            ->get([
                'id', 'name', 'substance_code', 'kfa_code', 'kfa_type', 'kfa_pov_code',
                'dosage_form', 'kfa_dosage_form_code',
                'is_high_alert', 'is_lasa', 'is_narcotic', 'is_psychotropic',
            ]);
    }

    /**
     * Create a new prescription with Allergy CDS check across single items & compound ingredients.
     *
     * @param  array<int, array{
     *     medication_id?: ?string,
     *     is_compound?: bool,
     *     compound_name?: ?string,
     *     compound_code?: ?string,
     *     medication_type?: ?string,
     *     qty: float|int,
     *     dosage_form?: ?string,
     *     dose?: ?string,
     *     route?: ?string,
     *     frequency?: ?string,
     *     timing_when?: ?string,
     *     until_finished?: bool,
     *     duration?: ?string,
     *     instructions?: ?string,
     *     dispense_interval_days?: ?int,
     *     repeats_allowed?: ?int,
     *     validity_start?: ?string,
     *     validity_end?: ?string,
     *     ingredients?: array<int, array{medication_id: string, qty: float|int, uom?: ?string}>
     * }>  $items
     *
     * @throws ValidationException
     */
    public function createPrescription(
        string $encounterId,
        string $patientId,
        string $prescriberId,
        array $items,
        string $priority = 'routine',
        bool $overrideAllergy = false,
        ?string $category = null,
    ): MedicationRequest {
        $medIds = [];
        foreach ($items as $item) {
            if (! empty($item['medication_id'])) {
                $medIds[] = $item['medication_id'];
            }
            foreach ($item['ingredients'] ?? [] as $ing) {
                $medIds[] = $ing['medication_id'];
            }
        }

        $medications = Medication::query()
            ->with('activeIngredients')
            ->whereIn('id', array_unique($medIds))
            ->get()
            ->keyBy('id');

        // Clinical Decision Support (CDS): check patient active allergies via cross-module Contract
        if (! $overrideAllergy) {
            $substanceCodes = $medications
                ->flatMap(static fn (Medication $med): array => $med->allSubstanceCodes())
                ->unique()
                ->values()
                ->all();
            $conflicts = $this->allergyChecker->findMatchingActiveAllergies($patientId, $substanceCodes);

            if ($conflicts !== []) {
                $summary = collect($conflicts)
                    ->map(static fn (array $c): string => sprintf('%s (%s)', $c['substance_name'], $c['criticality']))
                    ->implode(', ');

                throw ValidationException::withMessages([
                    'items' => "PERINGATAN ALERGI CDS: Pasien memiliki alergi aktif terhadap {$summary}.",
                ]);
            }
        }

        return DB::transaction(function () use ($encounterId, $prescriberId, $items, $priority, $category, $medications): MedicationRequest {
            /** @var MedicationRequest $request */
            $request = MedicationRequest::query()->create([
                'encounter_id' => $encounterId,
                'prescriber_id' => $prescriberId,
                'prescription_number' => 'RX-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
                'status' => 'send',
                'priority' => $priority,
                'category' => $category,
            ]);

            foreach ($items as $itemData) {
                $isCompound = (bool) ($itemData['is_compound'] ?? false);
                $primaryMed = ! empty($itemData['medication_id']) ? $medications->get($itemData['medication_id']) : null;

                $isHighAlert = (bool) ($primaryMed?->is_high_alert ?? false);
                foreach ($itemData['ingredients'] ?? [] as $ing) {
                    if ($medications->get($ing['medication_id'])?->is_high_alert) {
                        $isHighAlert = true;
                    }
                }

                $medicationType = ! empty($itemData['medication_type'])
                    ? strtoupper((string) $itemData['medication_type'])
                    : ($isCompound ? 'SD' : 'NC');

                /** @var MedicationRequestItem $reqItem */
                $reqItem = MedicationRequestItem::query()->create([
                    'medication_request_id' => $request->id,
                    'medication_id' => $primaryMed?->id,
                    'compound_name' => $itemData['compound_name'] ?? null,
                    'compound_code' => ! empty($itemData['compound_code']) ? trim((string) $itemData['compound_code']) : null,
                    'is_compound' => $isCompound,
                    'medication_type' => $medicationType,
                    'qty' => (float) $itemData['qty'],
                    'dosage_form' => $itemData['dosage_form'] ?? $primaryMed?->dosage_form,
                    'dose' => $itemData['dose'] ?? null,
                    'route' => $itemData['route'] ?? null,
                    'frequency' => $itemData['frequency'] ?? null,
                    'timing_when' => ! empty($itemData['timing_when']) ? strtoupper((string) $itemData['timing_when']) : null,
                    'until_finished' => (bool) ($itemData['until_finished'] ?? false),
                    'duration' => $itemData['duration'] ?? null,
                    'instructions' => $itemData['instructions'] ?? null,
                    'dispense_interval_days' => max(1, (int) ($itemData['dispense_interval_days'] ?? 1)),
                    'repeats_allowed' => max(0, (int) ($itemData['repeats_allowed'] ?? 0)),
                    'validity_start' => ! empty($itemData['validity_start']) ? $itemData['validity_start'] : null,
                    'validity_end' => ! empty($itemData['validity_end']) ? $itemData['validity_end'] : null,
                    'is_high_alert' => $isHighAlert,
                ]);

                if ($isCompound) {
                    foreach ($itemData['ingredients'] ?? [] as $ing) {
                        MedicationRequestIngredient::query()->create([
                            'medication_request_item_id' => $reqItem->id,
                            'medication_id' => $ing['medication_id'],
                            'qty' => (float) $ing['qty'],
                            'uom' => ! empty($ing['uom']) ? trim((string) $ing['uom']) : 'mg',
                        ]);
                    }
                }
            }

            $request->recordProvenance(
                activityCode: 'CREATE_PRESCRIPTION',
                reason: $request->prescription_number,
                agentId: $prescriberId,
            );

            return $request->load('items.medication', 'items.ingredients.medication');
        });
    }

    /**
     * Permanently stop a prescribed medication item (requires PIN re-verification).
     *
     * @throws ValidationException
     */
    public function stopItem(MedicationRequestItem $item, User $actor, string $pin, string $reason): MedicationRequestItem
    {
        if (! Hash::check($pin, $actor->pin_hash)) {
            throw ValidationException::withMessages([
                'pin' => 'Re-verifikasi PIN gagal. Penghentian obat dibatalkan.',
            ]);
        }

        return DB::transaction(function () use ($item, $actor, $reason): MedicationRequestItem {
            $item->forceFill([
                'stopped_by' => $actor->id,
                'stopped_at' => now(),
                'stop_reason' => $reason,
            ])->save();

            $item->recordProvenance(
                activityCode: 'STOP_MEDICATION',
                reason: $reason,
                agentId: $actor->id,
            );

            return $item->refresh();
        });
    }
}
