<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Domain\Enums\PharmacyOrderType;
use App\Modules\Procurement\Domain\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Domain\Enums\PurchaseRequisitionStatus;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\Vendor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Service eksklusif Unit Pengadaan untuk menerbitkan & mengelola Purchase Order (PO / Surat Pesanan).
 *
 * Menerapkan HARD BLOCK validasi legalitas PBF/CDOB serta validasi relasi Distributor <-> Manufacturer:
 * item yang memiliki `manufacturer_id` WAJIB dipesan ke PBF yang terdaftar sebagai distributor aktif
 * dari manufacturer tersebut pada tabel `procurement.vendor_manufacturers`.
 */
final class PurchaseOrderService
{
    public function __construct(
        private readonly VendorService $vendorService,
    ) {}

    /**
     * @param  array<int, array{
     *     inventory_item_id: string,
     *     qty: float|int,
     *     unit_price: float|int,
     *     discount?: float|int,
     *     tax_ppn?: float|int
     * }>  $items
     * @param  array{
     *     purchase_requisition_id?: ?string,
     *     warehouse_id?: ?string,
     *     order_type?: string,
     *     order_date?: ?string,
     *     expected_delivery_date?: ?string,
     *     payment_term_days?: ?int,
     *     notes?: ?string,
     *     po_number?: ?string
     * }  $meta
     */
    public function create(
        string $vendorId,
        array $items,
        string $actorId,
        array $meta = [],
    ): PurchaseOrder {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Order pembelian (PO/SP) minimal harus memiliki 1 item.',
            ]);
        }

        /** @var Vendor|null $vendor */
        $vendor = Vendor::query()->find($vendorId);
        if ($vendor === null) {
            throw ValidationException::withMessages([
                'vendor_id' => 'Pemasok (PBF) tidak ditemukan pada tenant aktif.',
            ]);
        }

        if (! $vendor->isEligibleForOrder()) {
            $reason = $vendor->licenseStatus() === 'expired'
                ? "Izin PBF atau Sertifikat CDOB milik {$vendor->name} sudah kedaluwarsa. Perbarui legalitas pemasok sebelum membuat PO/SP."
                : "Pemasok {$vendor->name} berstatus non-aktif dan tidak dapat digunakan untuk pembuatan PO/SP.";

            throw ValidationException::withMessages([
                'vendor_id' => $reason,
            ]);
        }

        // Validasi HARD BLOCK: setiap item yang memiliki manufacturer_id wajib didistribusikan oleh vendor terpilih
        $itemIds = array_values(array_unique(array_map(
            static fn (array $line): string => (string) $line['inventory_item_id'],
            $items,
        )));

        $inventoryItems = InventoryItem::query()
            ->with('manufacturer')
            ->whereIn('id', $itemIds)
            ->get()
            ->keyBy(static fn (InventoryItem $item): string => (string) $item->id);

        foreach ($items as $index => $line) {
            /** @var InventoryItem|null $invItem */
            $invItem = $inventoryItems->get((string) $line['inventory_item_id']);
            if ($invItem === null) {
                throw ValidationException::withMessages([
                    "items.{$index}.inventory_item_id" => 'Item barang tidak ditemukan pada tenant aktif.',
                ]);
            }

            if ($invItem->manufacturer_id !== null) {
                $isDistributor = $this->vendorService->isActiveDistributorFor(
                    (string) $vendor->id,
                    (string) $invItem->manufacturer_id,
                );

                if (! $isDistributor) {
                    $mfrName = $invItem->manufacturer?->name ?? 'Manufacturer terkait';

                    throw ValidationException::withMessages([
                        "items.{$index}.inventory_item_id" => "DIBLOKIR: Pemasok {$vendor->name} bukan distributor aktif/resmi untuk manufacturer {$mfrName} (item: {$invItem->name}). Daftarkan pemetaan distributor terlebih dahulu di Master Pemasok.",
                    ]);
                }
            }
        }

        $orderType = (string) ($meta['order_type'] ?? PharmacyOrderType::REGULAR->value);
        if (! in_array($orderType, PharmacyOrderType::values(), true)) {
            $orderType = PharmacyOrderType::REGULAR->value;
        }

        return DB::transaction(function () use ($vendor, $items, $actorId, $meta, $orderType): PurchaseOrder {
            $totalAmount = 0.0;
            foreach ($items as $line) {
                $subtotal = ((float) $line['qty'] * (float) $line['unit_price'])
                    - (float) ($line['discount'] ?? 0)
                    + (float) ($line['tax_ppn'] ?? 0);
                $totalAmount += max(0.0, $subtotal);
            }

            $prId = ! empty($meta['purchase_requisition_id']) ? (string) $meta['purchase_requisition_id'] : null;
            $warehouseId = ! empty($meta['warehouse_id']) ? (string) $meta['warehouse_id'] : null;

            if ($prId !== null && $warehouseId === null) {
                $pr = PurchaseRequisition::query()->find($prId);
                $warehouseId = $pr?->warehouse_id ? (string) $pr->warehouse_id : null;
            }

            $prefix = match ($orderType) {
                PharmacyOrderType::NARCOTIC->value => 'SP-NARK',
                PharmacyOrderType::PSYCHOTROPIC->value => 'SP-PSIK',
                PharmacyOrderType::PRECURSOR->value => 'SP-PREK',
                PharmacyOrderType::OOT->value => 'SP-OOT',
                default => 'PO-PGD',
            };

            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::query()->create([
                'vendor_id' => $vendor->id,
                'purchase_requisition_id' => $prId,
                'warehouse_id' => $warehouseId,
                'po_number' => ! empty($meta['po_number'])
                    ? (string) $meta['po_number']
                    : $prefix.'-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'order_type' => $orderType,
                'order_date' => ! empty($meta['order_date']) ? $meta['order_date'] : now()->toDateString(),
                'expected_delivery_date' => ! empty($meta['expected_delivery_date']) ? $meta['expected_delivery_date'] : null,
                'status' => PurchaseOrderStatus::ORDERED->value,
                'total_amount' => round($totalAmount, 2),
                'payment_term_days' => isset($meta['payment_term_days']) && $meta['payment_term_days'] !== ''
                    ? (int) $meta['payment_term_days']
                    : (int) ($vendor->payment_term_days ?? 30),
                'created_by' => $actorId,
                'approved_by' => $actorId,
                'approved_at' => now(),
                'notes' => ! empty($meta['notes']) ? trim((string) $meta['notes']) : null,
            ]);

            foreach ($items as $line) {
                PurchaseOrderItem::query()->create([
                    'purchase_order_id' => $po->id,
                    'inventory_item_id' => $line['inventory_item_id'],
                    'qty' => (float) $line['qty'],
                    'qty_received' => 0,
                    'unit_price' => (float) $line['unit_price'],
                    'discount' => (float) ($line['discount'] ?? 0),
                    'tax_ppn' => (float) ($line['tax_ppn'] ?? 0),
                ]);
            }

            if ($prId !== null) {
                $this->syncPurchaseRequisitionStatus($prId);
            }

            return $po->load(['vendor', 'warehouse', 'purchaseRequisition', 'items.item.manufacturer']);
        });
    }

    /**
     * Pencarian item perbekalan farmasi aktif untuk form PO/SP (minimal 3 karakter).
     *
     * @return list<array{
     *     id: string,
     *     sku: string,
     *     name: string,
     *     base_uom: string,
     *     supply_type_label: string,
     *     avg_cost: float,
     *     manufacturer_id: ?string,
     *     manufacturer_name: ?string,
     *     is_distributor_valid: bool
     * }>
     */
    public function searchOrderableItems(string $keyword, ?string $vendorId = null, int $limit = 20): array
    {
        $trimmed = trim($keyword);
        if (mb_strlen($trimmed) < 3) {
            return [];
        }

        $allowedManufacturerIds = null;
        if ($vendorId !== null && $vendorId !== '') {
            $allowedManufacturerIds = $this->vendorService->activeManufacturerIdsForVendor($vendorId);
        }

        $pattern = '%'.mb_strtolower($trimmed).'%';

        return InventoryItem::query()
            ->with('manufacturer')
            ->where('warehouse_scope', 'pharmacy')
            ->where('is_active', true)
            ->where(static function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(sku) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(COALESCE(kfa_code, \'\')) LIKE ?', [$pattern]);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(static function (InventoryItem $item) use ($allowedManufacturerIds): array {
                $mfrId = $item->manufacturer_id ? (string) $item->manufacturer_id : null;
                $isDistributorValid = true;
                if ($allowedManufacturerIds !== null && $mfrId !== null) {
                    $isDistributorValid = in_array($mfrId, $allowedManufacturerIds, true);
                }

                return [
                    'id' => (string) $item->id,
                    'sku' => (string) $item->sku,
                    'name' => (string) $item->name,
                    'base_uom' => (string) $item->base_uom,
                    'supply_type_label' => $item->supplyTypeLabel(),
                    'avg_cost' => (float) $item->avg_cost,
                    'manufacturer_id' => $mfrId,
                    'manufacturer_name' => $item->manufacturer?->name,
                    'is_distributor_valid' => $isDistributorValid,
                ];
            })
            ->values()
            ->all();
    }

    public function cancel(PurchaseOrder $po): PurchaseOrder
    {
        if (in_array($po->status, [PurchaseOrderStatus::PARTIALLY_RECEIVED->value, PurchaseOrderStatus::RECEIVED->value], true)) {
            throw ValidationException::withMessages([
                'status' => 'PO/SP yang sudah diterima sebagian atau seluruhnya tidak dapat dibatalkan.',
            ]);
        }

        $po->update(['status' => PurchaseOrderStatus::CANCELLED->value]);

        return $po->fresh();
    }

    private function syncPurchaseRequisitionStatus(string $prId): void
    {
        /** @var PurchaseRequisition|null $pr */
        $pr = PurchaseRequisition::query()->with('items')->find($prId);
        if ($pr === null) {
            return;
        }

        $orderedItemIds = PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', static function ($q) use ($prId): void {
                $q->where('purchase_requisition_id', $prId)
                    ->where('status', '!=', PurchaseOrderStatus::CANCELLED->value);
            })
            ->pluck('inventory_item_id')
            ->map(static fn ($id): string => (string) $id)
            ->unique()
            ->all();

        $allCovered = $pr->items->every(
            static fn ($item): bool => in_array((string) $item->inventory_item_id, $orderedItemIds, true),
        );

        $pr->update([
            'status' => $allCovered
                ? PurchaseRequisitionStatus::ORDERED->value
                : PurchaseRequisitionStatus::PARTIALLY_ORDERED->value,
        ]);
    }
}
