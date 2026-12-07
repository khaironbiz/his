<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Services;

use App\Modules\Procurement\Domain\Enums\BarcodeType;
use App\Modules\Procurement\Domain\Enums\PharmacySupplyType;
use App\Modules\Procurement\Domain\Enums\PurchaseOrderStatus;
use App\Modules\Procurement\Domain\Events\GoodsReceiptPosted;
use App\Modules\Procurement\Domain\Events\PharmacySupplyItemCreated;
use App\Modules\Procurement\Models\GoodsReceipt;
use App\Modules\Procurement\Models\GoodsReceiptItem;
use App\Modules\Procurement\Models\InventoryItem;
use App\Modules\Procurement\Models\InventoryItemBarcode;
use App\Modules\Procurement\Models\Manufacturer;
use App\Modules\Procurement\Models\PurchaseOrder;
use App\Modules\Procurement\Models\PurchaseOrderItem;
use App\Modules\Procurement\Models\StockBatch;
use App\Modules\Procurement\Models\StockMovement;
use App\Modules\Procurement\Models\StockOpname;
use App\Modules\Procurement\Models\StockOpnameItem;
use App\Modules\Procurement\Models\Vendor;
use App\Modules\Procurement\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PharmacyWarehouseService
{
    public function ensureDefaultPharmacyWarehouse(): Warehouse
    {
        /** @var Warehouse|null $warehouse */
        $warehouse = Warehouse::query()
            ->whereIn('type', ['pharmacy_warehouse', 'pharmacy_depot'])
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN type = 'pharmacy_warehouse' THEN 0 ELSE 1 END")
            ->first();

        if ($warehouse !== null) {
            return $warehouse;
        }

        return Warehouse::query()->create([
            'code' => 'GD-FARMASI',
            'name' => 'Gudang Farmasi Pusat',
            'type' => 'pharmacy_warehouse',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array{
     *     sku: string,
     *     name: string,
     *     supply_type: string,
     *     kfa_code?: ?string,
     *     kfa_type?: ?string,
     *     kfa_pov_code?: ?string,
     *     kfa_display?: ?string,
     *     dosage_form?: ?string,
     *     kfa_dosage_form_code?: ?string,
     *     kfa_dosage_form_name?: ?string,
     *     nie_bpom?: ?string,
     *     manufacturer_name?: ?string,
     *     is_generic?: bool,
     *     is_high_alert?: bool,
     *     is_lasa?: bool,
     *     is_narcotic?: bool,
     *     is_psychotropic?: bool,
     *     base_uom: string,
     *     min_stock?: float|int,
     *     reorder_point?: float|int,
     *     avg_cost?: float|int,
     *     ingredients?: array<int, array{
     *         kfa_substance_code?: ?string,
     *         substance_code?: ?string,
     *         substance_name: string,
     *         is_active?: bool,
     *         strength_numerator_value?: float|int|null,
     *         strength_numerator_uom?: ?string,
     *         strength_denominator_value?: float|int|null,
     *         strength_denominator_uom?: ?string
     *     }>
     * }  $data
     */
    public function createSupplyItem(array $data): InventoryItem
    {
        if (! in_array($data['supply_type'], PharmacySupplyType::values(), true)) {
            throw ValidationException::withMessages([
                'supply_type' => 'Jenis perbekalan farmasi harus Obat, Alkes Habis Pakai, atau BMHP.',
            ]);
        }

        $ingredients = array_values(array_filter(
            $data['ingredients'] ?? [],
            static fn (array $ing): bool => ! empty(trim((string) ($ing['substance_name'] ?? ''))),
        ));

        if ($data['supply_type'] === PharmacySupplyType::OBAT->value && $ingredients === []) {
            throw ValidationException::withMessages([
                'ingredients' => 'Setiap item Obat wajib memiliki minimal 1 komposisi zat aktif sesuai standar KFA.',
            ]);
        }

        $barcodes = array_values(array_filter(
            $data['barcodes'] ?? [],
            static fn (array $bc): bool => ! empty(trim((string) ($bc['barcode_value'] ?? ''))),
        ));

        return DB::transaction(function () use ($data, $ingredients, $barcodes): InventoryItem {
            $manufacturerId = ! empty($data['manufacturer_id']) ? (string) $data['manufacturer_id'] : null;
            $manufacturerName = ! empty($data['manufacturer_name']) ? trim((string) $data['manufacturer_name']) : null;

            if ($manufacturerId !== null) {
                $manufacturer = Manufacturer::query()->find($manufacturerId);
                if ($manufacturer !== null) {
                    $manufacturerName = $manufacturer->name;
                }
            }

            /** @var InventoryItem $item */
            $item = InventoryItem::query()->create([
                'sku' => strtoupper(trim($data['sku'])),
                'name' => trim($data['name']),
                'manufacturer_id' => $manufacturerId,
                'supply_type' => $data['supply_type'],
                'warehouse_scope' => 'pharmacy',
                'kfa_code' => ! empty($data['kfa_code']) ? trim((string) $data['kfa_code']) : null,
                'base_uom' => trim($data['base_uom']),
                'min_stock' => (float) ($data['min_stock'] ?? 0),
                'reorder_point' => (float) ($data['reorder_point'] ?? 0),
                'avg_cost' => (float) ($data['avg_cost'] ?? 0),
                'is_active' => true,
            ]);

            foreach ($barcodes as $bc) {
                $conversionFactor = (float) ($bc['conversion_factor'] ?? 1);
                if ($conversionFactor <= 0) {
                    throw ValidationException::withMessages([
                        'barcodes' => 'Faktor konversi kemasan barcode harus lebih besar dari 0.',
                    ]);
                }

                $barcodeType = BarcodeType::tryFrom(strtoupper(trim((string) ($bc['barcode_type'] ?? 'EAN13'))))
                    ?? BarcodeType::EAN13;

                InventoryItemBarcode::query()->create([
                    'inventory_item_id' => $item->id,
                    'barcode_value' => trim((string) $bc['barcode_value']),
                    'barcode_type' => $barcodeType,
                    'pack_uom' => trim((string) ($bc['pack_uom'] ?? $item->base_uom)),
                    'conversion_factor' => $conversionFactor,
                    'is_active' => array_key_exists('is_active', $bc) ? (bool) $bc['is_active'] : true,
                ]);
            }

            event(new PharmacySupplyItemCreated(
                inventoryItemId: (string) $item->id,
                name: $item->name,
                supplyType: $item->supply_type,
                kfaMetadata: [
                    'kfa_code' => $data['kfa_code'] ?? null,
                    'kfa_type' => $data['kfa_type'] ?? 'pov',
                    'kfa_pov_code' => $data['kfa_pov_code'] ?? null,
                    'kfa_display' => $data['kfa_display'] ?? $item->name,
                    'dosage_form' => $data['dosage_form'] ?? null,
                    'kfa_dosage_form_code' => $data['kfa_dosage_form_code'] ?? null,
                    'kfa_dosage_form_name' => $data['kfa_dosage_form_name'] ?? null,
                    'nie_bpom' => $data['nie_bpom'] ?? null,
                    'manufacturer_id' => $manufacturerId,
                    'manufacturer_name' => $manufacturerName,
                    'is_generic' => (bool) ($data['is_generic'] ?? true),
                    'is_high_alert' => (bool) ($data['is_high_alert'] ?? false),
                    'is_lasa' => (bool) ($data['is_lasa'] ?? false),
                    'is_narcotic' => (bool) ($data['is_narcotic'] ?? false),
                    'is_psychotropic' => (bool) ($data['is_psychotropic'] ?? false),
                    'drug_class' => $data['drug_class'] ?? null,
                    'is_fornas' => (bool) ($data['is_fornas'] ?? false),
                    'is_formularium_rs' => array_key_exists('is_formularium_rs', $data) ? (bool) $data['is_formularium_rs'] : true,
                    'default_route_snomed' => $data['default_route_snomed'] ?? null,
                ],
                ingredients: $ingredients,
            ));

            return $item->load('barcodes');
        });
    }

    /**
     * @param  array{code: string, name: string, type: string, npwp?: ?string}  $data
     */
    public function createVendor(array $data): Vendor
    {
        return Vendor::query()->create([
            'code' => strtoupper(trim($data['code'])),
            'name' => trim($data['name']),
            'type' => $data['type'],
            'npwp' => ! empty($data['npwp']) ? trim((string) $data['npwp']) : null,
            'is_active' => true,
        ]);
    }

    /**
     * Buat Order Pembelian (PO) untuk perbekalan farmasi.
     *
     * @param  array<int, array{
     *     inventory_item_id: string,
     *     qty: float|int,
     *     unit_price: float|int,
     *     discount?: float|int,
     *     tax_ppn?: float|int
     * }>  $items
     */
    public function createPurchaseOrder(string $vendorId, array $items, ?string $poNumber = null): PurchaseOrder
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Order pembelian minimal harus memiliki 1 item perbekalan farmasi.',
            ]);
        }

        return DB::transaction(function () use ($vendorId, $items, $poNumber): PurchaseOrder {
            $totalAmount = 0.0;
            foreach ($items as $line) {
                $subtotal = ((float) $line['qty'] * (float) $line['unit_price'])
                    - (float) ($line['discount'] ?? 0)
                    + (float) ($line['tax_ppn'] ?? 0);
                $totalAmount += max(0.0, $subtotal);
            }

            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::query()->create([
                'vendor_id' => $vendorId,
                'po_number' => $poNumber ?: 'PO-GF-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'status' => 'ordered',
                'total_amount' => round($totalAmount, 2),
            ]);

            foreach ($items as $line) {
                PurchaseOrderItem::query()->create([
                    'purchase_order_id' => $po->id,
                    'inventory_item_id' => $line['inventory_item_id'],
                    'qty' => (float) $line['qty'],
                    'unit_price' => (float) $line['unit_price'],
                    'discount' => (float) ($line['discount'] ?? 0),
                    'tax_ppn' => (float) ($line['tax_ppn'] ?? 0),
                ]);
            }

            return $po->load('vendor', 'items.item');
        });
    }

    /**
     * Penerimaan barang masuk (GRN) ke Gudang Farmasi secara ACID:
     * mencatat GRN + item, menambah/membuat StockBatch (FEFO), memperbarui avg_cost, dan menulis StockMovement.
     *
     * @param  array<int, array{
     *     inventory_item_id: string,
     *     batch_number: string,
     *     expired_date?: ?string,
     *     qty_received: float|int,
     *     unit_cost: float|int
     * }>  $items
     */
    public function receiveGoods(
        string $warehouseId,
        string $vendorId,
        array $items,
        string $actorId,
        ?string $purchaseOrderId = null,
        ?string $vendorInvoiceNumber = null,
    ): GoodsReceipt {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Penerimaan barang minimal harus memiliki 1 item.',
            ]);
        }

        return DB::transaction(function () use (
            $warehouseId,
            $vendorId,
            $items,
            $actorId,
            $purchaseOrderId,
            $vendorInvoiceNumber
        ): GoodsReceipt {
            /** @var GoodsReceipt $grn */
            $grn = GoodsReceipt::query()->create([
                'purchase_order_id' => $purchaseOrderId,
                'vendor_id' => $vendorId,
                'warehouse_id' => $warehouseId,
                'grn_number' => 'GRN-GF-'.now()->format('Ymd').'-'.Str::upper(Str::random(5)),
                'vendor_invoice_number' => $vendorInvoiceNumber ? trim($vendorInvoiceNumber) : null,
            ]);

            $totalGrnCost = 0.0;
            $receivedByItem = [];

            foreach ($items as $line) {
                $qty = (float) $line['qty_received'];
                $unitCost = (float) $line['unit_cost'];
                $batchNumber = strtoupper(trim($line['batch_number']));
                $expiredDate = ! empty($line['expired_date']) ? $line['expired_date'] : null;

                $totalGrnCost += $qty * $unitCost;
                $itemKey = (string) $line['inventory_item_id'];
                $receivedByItem[$itemKey] = ($receivedByItem[$itemKey] ?? 0.0) + $qty;

                GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $grn->id,
                    'inventory_item_id' => $line['inventory_item_id'],
                    'batch_number' => $batchNumber,
                    'expired_date' => $expiredDate,
                    'qty_received' => $qty,
                    'unit_cost' => $unitCost,
                ]);

                /** @var InventoryItem $invItem */
                $invItem = InventoryItem::query()->lockForUpdate()->findOrFail($line['inventory_item_id']);
                $currentTotalQty = (float) StockBatch::query()
                    ->where('inventory_item_id', $invItem->id)
                    ->sum('qty_on_hand');

                /** @var StockBatch|null $batch */
                $batch = StockBatch::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('inventory_item_id', $invItem->id)
                    ->where('batch_number', $batchNumber)
                    ->lockForUpdate()
                    ->first();

                if ($batch === null) {
                    $batch = StockBatch::query()->create([
                        'warehouse_id' => $warehouseId,
                        'inventory_item_id' => $invItem->id,
                        'batch_number' => $batchNumber,
                        'expired_date' => $expiredDate,
                        'qty_on_hand' => $qty,
                        'unit_cost' => $unitCost,
                    ]);
                } else {
                    $batch->update([
                        'qty_on_hand' => (float) $batch->qty_on_hand + $qty,
                        'unit_cost' => $unitCost,
                        'expired_date' => $expiredDate ?? $batch->expired_date,
                    ]);
                }

                // Weighted moving average cost
                $newTotalQty = $currentTotalQty + $qty;
                if ($newTotalQty > 0) {
                    $weightedAvg = (($currentTotalQty * (float) $invItem->avg_cost) + ($qty * $unitCost)) / $newTotalQty;
                    $invItem->update(['avg_cost' => round($weightedAvg, 4)]);
                }

                StockMovement::query()->create([
                    'warehouse_id' => $warehouseId,
                    'inventory_item_id' => $invItem->id,
                    'stock_batch_id' => $batch->id,
                    'movement_type' => 'IN_GRN',
                    'qty_change' => $qty,
                    'unit_cost' => $unitCost,
                    'reference_type' => 'goods_receipt',
                    'reference_id' => $grn->id,
                    'created_by' => $actorId,
                    'created_at' => now(),
                ]);
            }

            if ($purchaseOrderId !== null) {
                /** @var PurchaseOrder|null $po */
                $po = PurchaseOrder::query()->with('items')->lockForUpdate()->find($purchaseOrderId);
                if ($po !== null) {
                    foreach ($po->items as $poItem) {
                        $addQty = $receivedByItem[(string) $poItem->inventory_item_id] ?? 0.0;
                        if ($addQty > 0) {
                            $poItem->update([
                                'qty_received' => (float) $poItem->qty_received + $addQty,
                            ]);
                        }
                    }

                    $po->load('items');
                    $allReceived = $po->items->every(
                        static fn (PurchaseOrderItem $poItem): bool => (float) $poItem->qty_received >= (float) $poItem->qty,
                    );

                    $po->update([
                        'status' => $allReceived
                            ? PurchaseOrderStatus::RECEIVED->value
                            : PurchaseOrderStatus::PARTIALLY_RECEIVED->value,
                    ]);
                }
            }

            /** @var Vendor|null $vendor */
            $vendor = Vendor::query()->find($vendorId);

            event(new GoodsReceiptPosted(
                goodsReceiptId: (string) $grn->id,
                grnNumber: (string) $grn->grn_number,
                vendorId: $vendorId,
                warehouseId: $warehouseId,
                purchaseOrderId: $purchaseOrderId,
                vendorInvoiceNumber: $grn->vendor_invoice_number,
                totalCost: round($totalGrnCost, 2),
                paymentTermDays: (int) ($vendor?->payment_term_days ?? 30),
                actorId: $actorId,
            ));

            return $grn->load('vendor', 'warehouse', 'purchaseOrder', 'items.item');
        });
    }

    /**
     * Buat Stock Opname beserta Berita Acara Stock Opname (wajib untuk setiap stock opname).
     *
     * @param  array<int, array{
     *     stock_batch_id: string,
     *     physical_qty: float|int,
     *     notes?: ?string
     * }>  $entries
     */
    public function createStockOpname(
        string $warehouseId,
        string $opnameDate,
        string $conductedBy,
        string $witness1Name,
        string $supervisorName,
        array $entries,
        ?string $witness2Name = null,
        ?string $baTitle = null,
        ?string $adjustmentNotes = null,
        bool $finalizeImmediately = false,
    ): StockOpname {
        if ($entries === []) {
            throw ValidationException::withMessages([
                'entries' => 'Stock opname minimal harus mencatat 1 batch perbekalan farmasi.',
            ]);
        }

        return DB::transaction(function () use (
            $warehouseId,
            $opnameDate,
            $conductedBy,
            $witness1Name,
            $supervisorName,
            $entries,
            $witness2Name,
            $baTitle,
            $adjustmentNotes,
            $finalizeImmediately
        ): StockOpname {
            $suffix = Str::upper(Str::random(5));
            $opnameNumber = 'SO-GF-'.now()->format('Ymd').'-'.$suffix;
            $baNumber = 'BA-SO/GF/'.now()->format('Y/m').'/'.$suffix;

            /** @var StockOpname $opname */
            $opname = StockOpname::query()->create([
                'warehouse_id' => $warehouseId,
                'opname_number' => $opnameNumber,
                'ba_number' => $baNumber,
                'ba_title' => $baTitle ? trim($baTitle) : 'Berita Acara Stock Opname Perbekalan Farmasi',
                'opname_date' => $opnameDate,
                'status' => 'draft',
                'conducted_by' => $conductedBy,
                'witness_1_name' => trim($witness1Name),
                'witness_2_name' => $witness2Name ? trim($witness2Name) : null,
                'supervisor_name' => trim($supervisorName),
                'adjustment_notes' => $adjustmentNotes ? trim($adjustmentNotes) : null,
            ]);

            foreach ($entries as $entry) {
                /** @var StockBatch $batch */
                $batch = StockBatch::query()
                    ->where('warehouse_id', $warehouseId)
                    ->lockForUpdate()
                    ->findOrFail($entry['stock_batch_id']);

                $systemQty = (float) $batch->qty_on_hand;
                $physicalQty = (float) $entry['physical_qty'];
                $varianceQty = round($physicalQty - $systemQty, 4);
                $unitCost = (float) $batch->unit_cost;
                $varianceValue = round($varianceQty * $unitCost, 2);

                StockOpnameItem::query()->create([
                    'stock_opname_id' => $opname->id,
                    'inventory_item_id' => $batch->inventory_item_id,
                    'stock_batch_id' => $batch->id,
                    'batch_number' => $batch->batch_number,
                    'expired_date' => $batch->expired_date,
                    'system_qty' => $systemQty,
                    'physical_qty' => $physicalQty,
                    'variance_qty' => $varianceQty,
                    'unit_cost' => $unitCost,
                    'variance_value' => $varianceValue,
                    'notes' => ! empty($entry['notes']) ? trim((string) $entry['notes']) : null,
                ]);
            }

            if ($finalizeImmediately) {
                return $this->finalizeStockOpname($opname, $conductedBy);
            }

            return $opname->load('warehouse', 'items.item', 'conductor');
        });
    }

    /**
     * Finalisasi Stock Opname: sesuaikan stok sistem ke stok fisik secara ACID
     * dan tulis kartu stok (`OPNAME`) untuk setiap selisih.
     */
    public function finalizeStockOpname(StockOpname $opname, string $actorId): StockOpname
    {
        if ($opname->isFinalized()) {
            throw ValidationException::withMessages([
                'opname' => 'Berita Acara Stock Opname ini sudah difinalisasi.',
            ]);
        }

        return DB::transaction(function () use ($opname, $actorId): StockOpname {
            $opname->load('items');

            foreach ($opname->items as $item) {
                if ($item->stock_batch_id === null) {
                    continue;
                }

                /** @var StockBatch $batch */
                $batch = StockBatch::query()->lockForUpdate()->findOrFail($item->stock_batch_id);
                $currentQty = (float) $batch->qty_on_hand;
                $physicalQty = (float) $item->physical_qty;
                $delta = round($physicalQty - $currentQty, 4);

                if ($delta !== 0.0) {
                    $batch->update(['qty_on_hand' => $physicalQty]);

                    StockMovement::query()->create([
                        'warehouse_id' => $opname->warehouse_id,
                        'inventory_item_id' => $item->inventory_item_id,
                        'stock_batch_id' => $batch->id,
                        'movement_type' => 'OPNAME',
                        'qty_change' => $delta,
                        'unit_cost' => (float) $item->unit_cost,
                        'reference_type' => 'stock_opname',
                        'reference_id' => $opname->id,
                        'created_by' => $actorId,
                        'created_at' => now(),
                    ]);
                }

                $item->update([
                    'system_qty' => $currentQty,
                    'variance_qty' => $delta,
                    'variance_value' => round($delta * (float) $item->unit_cost, 2),
                ]);
            }

            $opname->update([
                'status' => 'finalized',
                'finalized_by' => $actorId,
                'finalized_at' => now(),
            ]);

            return $opname->fresh(['warehouse', 'items.item', 'conductor', 'finalizer']);
        });
    }
}
