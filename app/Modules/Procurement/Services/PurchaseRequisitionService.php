<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Domain\Enums\PurchaseRequisitionStatus;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\PurchaseRequisitionItem;
use App\Modules\Procurement\Models\StockBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PurchaseRequisitionService
{
    public function __construct(
        private readonly VendorService $vendorService,
    ) {}

    /**
     * @param  array<int, array{
     *     inventory_item_id: string,
     *     qty_requested: float|int,
     *     preferred_vendor_id?: ?string,
     *     notes?: ?string
     * }>  $items
     * @param  array{
     *     priority?: string,
     *     needed_by_date?: ?string,
     *     notes?: ?string,
     *     supply_scope?: string
     * }  $meta
     */
    public function create(
        string $warehouseId,
        string $requestedBy,
        array $items,
        array $meta = [],
    ): PurchaseRequisition {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Usulan pembelian (PR) minimal harus memiliki 1 item.',
            ]);
        }

        return DB::transaction(function () use ($warehouseId, $requestedBy, $items, $meta): PurchaseRequisition {
            /** @var PurchaseRequisition $pr */
            $pr = PurchaseRequisition::query()->create([
                'warehouse_id' => $warehouseId,
                'pr_number' => 'PR-GF-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'supply_scope' => (string) ($meta['supply_scope'] ?? 'pharmacy'),
                'status' => PurchaseRequisitionStatus::SUBMITTED->value,
                'priority' => (string) ($meta['priority'] ?? 'normal'),
                'needed_by_date' => ! empty($meta['needed_by_date']) ? $meta['needed_by_date'] : null,
                'requested_by' => $requestedBy,
                'notes' => ! empty($meta['notes']) ? trim((string) $meta['notes']) : null,
            ]);

            foreach ($items as $line) {
                /** @var InventoryItem $invItem */
                $invItem = InventoryItem::query()->findOrFail($line['inventory_item_id']);

                $preferredVendorId = ! empty($line['preferred_vendor_id'])
                    ? (string) $line['preferred_vendor_id']
                    : null;

                if ($preferredVendorId === null && $invItem->manufacturer_id !== null) {
                    $primaryDist = $this->vendorService
                        ->activeDistributorsForManufacturer((string) $invItem->manufacturer_id)
                        ->first();
                    $preferredVendorId = $primaryDist?->vendor_id ? (string) $primaryDist->vendor_id : null;
                }

                PurchaseRequisitionItem::query()->create([
                    'purchase_requisition_id' => $pr->id,
                    'inventory_item_id' => $invItem->id,
                    'preferred_vendor_id' => $preferredVendorId,
                    'qty_requested' => (float) $line['qty_requested'],
                    'uom' => (string) $invItem->base_uom,
                    'notes' => ! empty($line['notes']) ? trim((string) $line['notes']) : null,
                ]);
            }

            return $pr->load(['warehouse', 'items.item.manufacturer', 'items.preferredVendor']);
        });
    }

    /**
     * Menyetujui PR oleh Unit Pengadaan sehingga siap dikonversi menjadi PO/SP.
     */
    public function approve(PurchaseRequisition $pr, string $actorId): PurchaseRequisition
    {
        if (! in_array($pr->status, [PurchaseRequisitionStatus::DRAFT->value, PurchaseRequisitionStatus::SUBMITTED->value], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hanya PR berstatus Draft atau Menunggu Review yang dapat disetujui.',
            ]);
        }

        return DB::transaction(function () use ($pr, $actorId): PurchaseRequisition {
            $pr->load('items');
            foreach ($pr->items as $item) {
                if ($item->qty_approved === null) {
                    $item->update(['qty_approved' => $item->qty_requested]);
                }
            }

            $pr->update([
                'status' => PurchaseRequisitionStatus::APPROVED->value,
                'approved_by' => $actorId,
                'approved_at' => now(),
                'rejected_reason' => null,
            ]);

            return $pr->fresh(['warehouse', 'items.item.manufacturer', 'items.preferredVendor']);
        });
    }

    /**
     * Menolak PR oleh Unit Pengadaan dengan alasan wajib.
     */
    public function reject(PurchaseRequisition $pr, string $actorId, string $reason): PurchaseRequisition
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'rejected_reason' => 'Alasan penolakan PR wajib diisi.',
            ]);
        }

        if (! in_array($pr->status, [PurchaseRequisitionStatus::DRAFT->value, PurchaseRequisitionStatus::SUBMITTED->value], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hanya PR berstatus Draft atau Menunggu Review yang dapat ditolak.',
            ]);
        }

        $pr->update([
            'status' => PurchaseRequisitionStatus::REJECTED->value,
            'approved_by' => $actorId,
            'approved_at' => now(),
            'rejected_reason' => $trimmedReason,
        ]);

        return $pr->fresh();
    }

    /**
     * Daftar item farmasi dengan stok <= reorder_point atau <= min_stock untuk saran PR otomatis.
     *
     * @return list<array{
     *     item: InventoryItem,
     *     current_stock: float,
     *     suggested_qty: float,
     *     recommended_vendor_id: ?string,
     *     recommended_vendor_name: ?string
     * }>
     */
    public function lowStockSuggestions(string $warehouseId): array
    {
        $items = InventoryItem::query()
            ->where('warehouse_scope', 'pharmacy')
            ->where('is_active', true)
            ->where(static function ($q): void {
                $q->where('reorder_point', '>', 0)->orWhere('min_stock', '>', 0);
            })
            ->with('manufacturer')
            ->orderBy('name')
            ->get();

        $stockByItem = StockBatch::query()
            ->where('warehouse_id', $warehouseId)
            ->selectRaw('inventory_item_id, SUM(qty_on_hand) as total_qty')
            ->groupBy('inventory_item_id')
            ->pluck('total_qty', 'inventory_item_id');

        $suggestions = [];
        foreach ($items as $item) {
            $current = (float) ($stockByItem[(string) $item->id] ?? 0);
            $threshold = max((float) $item->reorder_point, (float) $item->min_stock);

            if ($threshold > 0 && $current <= $threshold) {
                $suggestedQty = max(1.0, ($threshold * 2) - $current);
                $recommendedVendor = null;
                if ($item->manufacturer_id !== null) {
                    $recommendedVendor = $this->vendorService
                        ->activeDistributorsForManufacturer((string) $item->manufacturer_id)
                        ->first()?->vendor;
                }

                $suggestions[] = [
                    'item' => $item,
                    'current_stock' => $current,
                    'suggested_qty' => round($suggestedQty, 2),
                    'recommended_vendor_id' => $recommendedVendor ? (string) $recommendedVendor->id : null,
                    'recommended_vendor_name' => $recommendedVendor?->name,
                ];
            }
        }

        return $suggestions;
    }
}
