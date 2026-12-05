<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Services;

use App\Modules\Pharmacy\Domain\Events\MedicationDispensed;
use App\Modules\Pharmacy\Models\MedicationDispense;
use App\Modules\Pharmacy\Models\MedicationDispenseItem;
use App\Modules\Pharmacy\Models\MedicationRequest;
use App\Modules\Pharmacy\Models\MedicationRequestItem;
use App\Modules\Pharmacy\Models\PrescriptionClarification;
use App\Modules\Pharmacy\Models\PrescriptionReview;
use App\Modules\Procurement\Contracts\StockDeductionInterface;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pharmacist medication safety workflows:
 * - Per-item prescription review (admin, pharmaceutical, clinical)
 * - Pharmacist <-> Doctor clarification & substitution
 * - Transactional dispensing with FEFO stock deduction & mandatory Double-Check for High-Alert drugs
 */
final class PharmacyWorkflowService
{
    public function __construct(
        private readonly StockDeductionInterface $stockDeduction,
    ) {}

    public function reviewItem(
        MedicationRequestItem $item,
        string $reviewerId,
        bool $adminOk,
        bool $pharmaceuticalOk,
        bool $clinicalOk,
        ?string $notes = null,
    ): PrescriptionReview {
        /** @var PrescriptionReview $review */
        $review = PrescriptionReview::query()->create([
            'medication_request_item_id' => $item->id,
            'reviewer_id' => $reviewerId,
            'admin_ok' => $adminOk,
            'pharmaceutical_ok' => $pharmaceuticalOk,
            'clinical_ok' => $clinicalOk,
            'notes' => $notes,
        ]);

        return $review;
    }

    public function requestClarification(
        MedicationRequestItem $item,
        string $pharmacistId,
        string $proposedChange,
    ): PrescriptionClarification {
        /** @var PrescriptionClarification $clarification */
        $clarification = PrescriptionClarification::query()->create([
            'medication_request_item_id' => $item->id,
            'pharmacist_id' => $pharmacistId,
            'proposed_change' => $proposedChange,
            'status' => 'pending',
        ]);

        return $clarification;
    }

    public function respondClarification(
        PrescriptionClarification $clarification,
        string $doctorId,
        string $status,
        ?string $response = null,
    ): PrescriptionClarification {
        $clarification->forceFill([
            'doctor_id' => $doctorId,
            'status' => $status,
            'doctor_response' => $response,
            'responded_at' => now(),
        ])->save();

        return $clarification->refresh();
    }

    /**
     * Dispense active prescription items atomically inside DB::transaction().
     *
     * @throws ValidationException
     */
    public function dispense(
        MedicationRequest $request,
        string $dispensedById,
        ?string $doubleCheckById = null,
        ?string $warehouseId = null,
    ): MedicationDispense {
        $request->loadMissing('items');

        $activeItems = $request->items->reject(static fn (MedicationRequestItem $i): bool => $i->isStopped());
        if ($activeItems->isEmpty()) {
            throw ValidationException::withMessages([
                'medication_request_id' => 'Tidak ada item resep aktif yang dapat diserahkan.',
            ]);
        }

        $hasHighAlert = $activeItems->contains(static fn (MedicationRequestItem $i): bool => $i->is_high_alert);
        if ($hasHighAlert) {
            if (empty($doubleCheckById) || $doubleCheckById === $dispensedById) {
                throw ValidationException::withMessages([
                    'double_check_by' => 'Obat High-Alert wajib verifikasi Double-Check oleh petugas kedua yang berbeda.',
                ]);
            }
        }

        return DB::transaction(function () use ($request, $activeItems, $dispensedById, $doubleCheckById, $warehouseId, $hasHighAlert): MedicationDispense {
            /** @var MedicationDispense $dispense */
            $dispense = MedicationDispense::query()->create([
                'medication_request_id' => $request->id,
                'warehouse_id' => $warehouseId,
                'dispensed_by' => $dispensedById,
                'double_check_by' => $hasHighAlert ? $doubleCheckById : null,
                'double_check_at' => $hasHighAlert ? now() : null,
                'dispensed_at' => now(),
            ]);

            $request->loadMissing('items.medication');
            $eventItems = [];
            $totalCogs = 0.0;

            foreach ($activeItems as $item) {
                $inventoryItemId = $item->medication?->inventory_item_id;

                if ($warehouseId !== null && $inventoryItemId !== null) {
                    $allocations = $this->stockDeduction->deductFefo(
                        warehouseId: $warehouseId,
                        inventoryItemId: $inventoryItemId,
                        qtyNeeded: $item->qty,
                        referenceType: 'pharmacy.medication_dispenses',
                        referenceId: $dispense->id,
                        actorId: $dispensedById,
                    );

                    foreach ($allocations as $alloc) {
                        MedicationDispenseItem::query()->create([
                            'medication_dispense_id' => $dispense->id,
                            'medication_request_item_id' => $item->id,
                            'stock_batch_id' => $alloc['batch_id'],
                            'qty' => $alloc['qty_deducted'],
                            'unit_cost' => $alloc['unit_cost'],
                        ]);

                        $totalCogs += ($alloc['qty_deducted'] * $alloc['unit_cost']);
                        $eventItems[] = [
                            'medication_request_item_id' => $item->id,
                            'qty' => $alloc['qty_deducted'],
                            'unit_cost' => $alloc['unit_cost'],
                        ];
                    }
                } else {
                    MedicationDispenseItem::query()->create([
                        'medication_dispense_id' => $dispense->id,
                        'medication_request_item_id' => $item->id,
                        'qty' => $item->qty,
                        'unit_cost' => 0,
                    ]);

                    $eventItems[] = [
                        'medication_request_item_id' => $item->id,
                        'qty' => $item->qty,
                        'unit_cost' => 0.0,
                    ];
                }
            }

            $request->forceFill(['status' => 'dispensed'])->save();

            $dispense->recordProvenance(
                activityCode: 'DISPENSE_MEDICATION',
                reason: $request->prescription_number,
                agentId: $dispensedById,
            );

            MedicationDispensed::dispatch(
                (string) TenantContext::id(),
                $request->encounter_id,
                $dispense->id,
                $eventItems,
                round($totalCogs, 2),
            );

            return $dispense->load('items');
        });
    }
}
