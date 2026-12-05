# 06 — Schema `procurement` (13 Tabel — Tenant-Scoped, RLS Active)

**External FKs:**
- `tenant_id -> master.tenants(id)` (semua 13 tabel)
- `master.users`, `master.organizations` (unit pemohon PR)
- Direferensikan oleh: `pharmacy.medications` (`inventory_items`), `pharmacy.medication_dispenses` (`warehouses`), `pharmacy.medication_dispense_items` & `medication_return_items` (`stock_batches`), `accounting.accounts_payable` (`vendors`, `goods_receipts`)

## 1. Skema Ringkas (13 Tabel — semua punya `id UUID PK`, `tenant_id`)

| Tabel | Kolom Kunci & Constraint | Fungsi |
| :--- | :--- | :--- |
| `procurement.vendors` | `code`, `name`, `type` (PBF/Alkes/Umum), `npwp` | Master PBF & pemasok |
| `procurement.item_categories` | `code`, `name` | Kategori barang (Obat Generik/Paten, BHP, Reagen, ATK) |
| `procurement.inventory_items` | `item_category_id FK`, `sku`, `name`, `base_uom`, `min_stock`, `reorder_point`, `avg_cost`; **`UNIQUE (tenant_id, sku)`** | Katalog barang & satuan terkecil |
| `procurement.item_uoms` | `inventory_item_id FK`, `uom_name`, `conversion_factor` | Konversi satuan (Box -> Strip -> Tablet) |
| `procurement.warehouses` | `code`, `name`, `type` (Gudang Pusat, Depo IGD/RJ/RI, Umum) | Master gudang & depo |
| `procurement.stock_batches` | `warehouse_id FK`, `inventory_item_id FK`, `batch_number`, `expired_date`, `qty_on_hand NUMERIC(14,4)`, `unit_cost NUMERIC(18,4)` | Stok per batch/lot & ED — basis **FEFO** |
| `procurement.stock_movements` | `warehouse_id FK`, `inventory_item_id FK`, `stock_batch_id FK`, `movement_type` (`OUT_DISPENSE`, dll.), `qty_change`, `unit_cost`, `reference_type`, `reference_id`, `created_by`, `created_at` | Kartu stok (*immutable ledger*) audit & HPP/COGS |
| `procurement.purchase_requisitions` | `organization_id FK`, `pr_number`, `status`, `requested_by` | Permintaan pembelian (PR) unit kerja |
| `procurement.purchase_orders` | `vendor_id FK`, `po_number`, `status`, `total_amount`; **`UNIQUE (tenant_id, po_number)`** | Pesanan pembelian (PO) ke vendor |
| `procurement.purchase_order_items` | `purchase_order_id FK`, `inventory_item_id FK`, `qty`, `unit_price`, `discount`, `tax_ppn` | Detail barang, harga, diskon, & PPN PO |
| `procurement.goods_receipts` | `purchase_order_id FK`, `vendor_id FK`, `warehouse_id FK`, `grn_number`, `vendor_invoice_number` | Penerimaan barang (GRN) — memicu AP & jurnal persediaan |
| `procurement.goods_receipt_items` | `goods_receipt_id FK`, `inventory_item_id FK`, `batch_number`, `expired_date`, `qty_received`, `unit_cost` | Detail penerimaan per batch & ED |
| `procurement.stock_opnames` | `warehouse_id FK`, `opname_date`, `status`, `adjustment_notes` | Stok opname berkala & penyesuaian selisih |

## 2. PL/pgSQL Pemotongan Stok FEFO (`procurement.fn_deduct_stock_fefo`)
Menggunakan `FOR UPDATE` berurutan `expired_date ASC NULLS LAST, created_at ASC` untuk mencegah *race condition* & stok negatif:

```sql
CREATE OR REPLACE FUNCTION procurement.fn_deduct_stock_fefo(
    p_tenant_id UUID, p_warehouse_id UUID, p_item_id UUID,
    p_qty_needed NUMERIC(14,4), p_ref_type VARCHAR, p_ref_id UUID, p_actor_id UUID
)
RETURNS TABLE (batch_id UUID, qty_deducted NUMERIC(14,4), unit_cost NUMERIC(18,4))
LANGUAGE plpgsql AS $$
DECLARE
    v_remaining NUMERIC(14,4) := p_qty_needed;
    v_take NUMERIC(14,4);
    v_batch RECORD;
BEGIN
    IF p_qty_needed <= 0 THEN
        RAISE EXCEPTION 'Quantity needed must be greater than zero';
    END IF;

    FOR v_batch IN
        SELECT id, qty_on_hand, sb.unit_cost
        FROM procurement.stock_batches sb
        WHERE sb.tenant_id = p_tenant_id
          AND sb.warehouse_id = p_warehouse_id
          AND sb.inventory_item_id = p_item_id
          AND sb.qty_on_hand > 0
          AND (sb.expired_date IS NULL OR sb.expired_date >= CURRENT_DATE)
        ORDER BY sb.expired_date ASC NULLS LAST, sb.created_at ASC
        FOR UPDATE
    LOOP
        EXIT WHEN v_remaining <= 0;
        v_take := LEAST(v_batch.qty_on_hand, v_remaining);

        UPDATE procurement.stock_batches
        SET qty_on_hand = qty_on_hand - v_take, updated_at = NOW()
        WHERE id = v_batch.id;

        INSERT INTO procurement.stock_movements (
            id, tenant_id, warehouse_id, inventory_item_id, stock_batch_id,
            movement_type, qty_change, unit_cost, reference_type, reference_id,
            created_by, created_at
        ) VALUES (
            gen_random_uuid(), p_tenant_id, p_warehouse_id, p_item_id, v_batch.id,
            'OUT_DISPENSE', -v_take, v_batch.unit_cost, p_ref_type, p_ref_id,
            p_actor_id, NOW()
        );

        v_remaining := v_remaining - v_take;
        batch_id := v_batch.id; qty_deducted := v_take; unit_cost := v_batch.unit_cost;
        RETURN NEXT;
    END LOOP;

    IF v_remaining > 0 THEN
        RAISE EXCEPTION 'Insufficient non-expired stock for item %, short by %', p_item_id, v_remaining;
    END IF;
END;
$$;
```
