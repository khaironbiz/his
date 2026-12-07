# 06 — Schema `procurement` (18 Tabel — Tenant-Scoped, RLS Active)

**External FKs:**
- `tenant_id -> master.tenants(id)` (semua 18 tabel)
- `master.users`, `master.organizations` (unit pemohon PR)
- Direferensikan oleh: `pharmacy.medications` (`inventory_items`), `pharmacy.medication_dispenses` (`warehouses`), `pharmacy.medication_dispense_items` & `medication_return_items` (`stock_batches`), `accounting.accounts_payable` (`vendors`, `goods_receipts`)

## 1. Skema Ringkas (18 Tabel — semua punya `id UUID PK`, `tenant_id`)

| Tabel | Kolom Kunci & Constraint | Fungsi |
| :--- | :--- | :--- |
| `procurement.vendors` | `code`, `name`, `type` (`pbf`/`alkes`/`general`), `npwp`, `nib`, `pbf_license_number`, `pbf_license_expired_at`, `cdob_certificate_number`, `cdob_expired_at`, `pharmacist_name`, `pharmacist_sipa`, `address`, `city`, `province`, `phone`, `email`, `contact_person_name`, `contact_person_phone`, `payment_term_days`, `bank_*`, `is_active`; **`UNIQUE (tenant_id, code)`** | Master PBF & pemasok beserta legalitas CDOB/BPOM & termin pembayaran (TOP) |
| `procurement.vendor_manufacturers` | `vendor_id FK -> procurement.vendors`, `manufacturer_id FK -> procurement.manufacturers`, `distribution_type` (`principal`/`authorized`/`sub_distributor`), `appointment_letter_number`, `valid_from`, `valid_until`, `default_discount_pct`, `lead_time_days`, `is_primary`, `is_active`; **`UNIQUE (tenant_id, vendor_id, manufacturer_id)`**, RLS Active | Pivot Many-to-Many: setiap Pemasok (PBF) menjadi distributor beberapa Manufacturer (basis validasi Hard Block PO) |
| `procurement.manufacturers` | `code`, `name`, `type` (`pharma`/`alkes`/`both`), `satusehat_org_id`, `country_code` (ISO-2), `country`, `bpom_code`, `address`, `phone`, `email`, `is_active`; **`UNIQUE (tenant_id, code)`** | Master produsen / industri farmasi & prinsipal alkes/BMHP (dikelola Gudang Farmasi, referensi FHIR `Medication.manufacturer`) |
| `procurement.item_categories` | `code`, `name`, `warehouse_scope` (`pharmacy`/`general`/`nutrition`), `sku_prefix`, `description`, `is_active`; **`UNIQUE (tenant_id, code)`** | Kategori barang lintas gudang & prefix Auto-Generate SKU (`<PREFIX>-00001`) |
| `procurement.inventory_items` | `item_category_id FK`, `manufacturer_id FK -> procurement.manufacturers`, `supply_type` (`obat`/`alkes_habis_pakai`/`bmhp`/`umum`/`gizi`), `warehouse_scope` (`pharmacy`/`general`/`nutrition`), `sku`, `kfa_code`, `name`, `base_uom`, `storage_condition`, `description`, `min_stock`, `reorder_point`, `avg_cost`; **`UNIQUE (tenant_id, sku)`**, `idx_inventory_items_tenant_supply_active`, `TIMESTAMPTZ NOT NULL DEFAULT NOW()` + trigger `trg_set_updated_at` | Katalog Master SKU lintas gudang (Farmasi, Umum, Gizi) & satuan terkecil |
| `procurement.inventory_item_barcodes` | `inventory_item_id FK -> procurement.inventory_items ON DELETE CASCADE`, `barcode_value`, `barcode_type` (`EAN13`/`GS1_GTIN`/`CODE128`/`INTERNAL`), `pack_uom`, `conversion_factor NUMERIC(10,2) CHECK (> 0)`, `is_active`; **`UNIQUE (tenant_id, barcode_value)`**, `idx_item_barcodes_tenant_item`, `TIMESTAMPTZ NOT NULL DEFAULT NOW()` + trigger `trg_set_updated_at` | Multi-barcode kemasan (EAN-13, 2D Barcode BPOM GS1 DataMatrix GTIN, Code 128, Internal) & faktor konversi ke `base_uom` |
| `procurement.item_uoms` | `inventory_item_id FK`, `uom_name`, `conversion_factor`, `is_purchase_uom`, `is_dispense_uom`, `is_active`; **`UNIQUE (tenant_id, inventory_item_id, uom_name)`** | Multi-UOM konversi satuan kemasan (Box -> Strip -> Tablet, Karung -> Kg -> Gram) |
| `procurement.warehouses` | `code`, `name`, `type` (Gudang Pusat, Depo IGD/RJ/RI, Umum) | Master gudang & depo |
| `procurement.stock_batches` | `warehouse_id FK`, `inventory_item_id FK`, `batch_number`, `expired_date`, `qty_on_hand NUMERIC(14,4)`, `unit_cost NUMERIC(18,4)` | Stok per batch/lot & ED — basis **FEFO** |
| `procurement.stock_movements` | `warehouse_id FK`, `inventory_item_id FK`, `stock_batch_id FK`, `movement_type` (`OUT_DISPENSE`, dll.), `qty_change`, `unit_cost`, `reference_type`, `reference_id`, `created_by`, `created_at` | Kartu stok (*immutable ledger*) audit & HPP/COGS |
| `procurement.purchase_requisitions` | `organization_id`, `warehouse_id FK`, `pr_number`, `supply_scope`, `status`, `priority` (`normal`/`urgent`/`cito`), `needed_by_date`, `requested_by`, `approved_by`, `approved_at`, `rejected_reason`; **`UNIQUE (tenant_id, pr_number)`** | Header Permintaan Pembelian (PR) dari Gudang Farmasi ke Unit Pengadaan |
| `procurement.purchase_requisition_items` | `purchase_requisition_id FK`, `inventory_item_id FK`, `preferred_vendor_id FK`, `qty_requested`, `qty_approved`, `uom`, `notes`; RLS Active | Detail item usulan pembelian (PR) |
| `procurement.purchase_orders` | `vendor_id FK`, `purchase_requisition_id FK`, `warehouse_id FK`, `po_number`, `order_type` (`regular`/`oot`/`precursor`/`psychotropic`/`narcotic`), `order_date`, `expected_delivery_date`, `status`, `total_amount`, `payment_term_days`, `created_by`, `approved_by`, `approved_at`; **`UNIQUE (tenant_id, po_number)`** | Pesanan Pembelian (PO / Surat Pesanan BPOM) — eksklusif role `pengadaan` |
| `procurement.purchase_order_items` | `purchase_order_id FK`, `inventory_item_id FK`, `qty`, `qty_received`, `unit_price`, `discount`, `tax_ppn` | Detail barang, progres penerimaan parsial (`qty_received`), harga, diskon, & PPN PO |
| `procurement.goods_receipts` | `purchase_order_id FK`, `vendor_id FK`, `warehouse_id FK`, `grn_number`, `vendor_invoice_number` | Penerimaan barang (GRN) — memicu AP & jurnal persediaan |
| `procurement.goods_receipt_items` | `goods_receipt_id FK`, `inventory_item_id FK`, `batch_number`, `expired_date`, `qty_received`, `unit_cost` | Detail penerimaan per batch & ED |
| `procurement.stock_opnames` | `warehouse_id FK`, `opname_number`, `ba_number` (**`UNIQUE (tenant_id, ba_number)`**), `ba_title`, `opname_date`, `status` (`draft`/`finalized`), `conducted_by`, `witness_1_name`, `witness_2_name`, `supervisor_name`, `finalized_by`, `finalized_at`, `adjustment_notes` | Header Stok Opname & **Berita Acara Stock Opname** resmi |
| `procurement.stock_opname_items` | `stock_opname_id FK`, `inventory_item_id FK`, `stock_batch_id FK`, `batch_number`, `expired_date`, `system_qty`, `physical_qty`, `variance_qty`, `unit_cost`, `variance_value`, `notes` | Detail perbandingan stok sistem vs fisik per batch pada Berita Acara Stock Opname |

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
