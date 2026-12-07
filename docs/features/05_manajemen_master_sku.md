# 05 — Manajemen Master SKU Lintas Gudang (Farmasi / Umum / Gizi)

> **Modul:** `app/Modules/Procurement/` | **Role:** `gudang_farmasi`, `gudang_umum`, `gudang_gizi`, `admin` | **Schema:** `procurement.*` (Tenant-Scoped + RLS)

---

## 1. Isolasi Ruang Lingkup Gudang (`warehouse_scope`)

Setiap gudang mengelola katalog SKU & kategori barangnya secara terisolasi melalui `warehouse_scope` (`WarehouseScope` enum) yang dikunci oleh controller per role:

| Role | `warehouse_scope` | Prefix Route | Jenis Barang |
| :--- | :--- | :--- | :--- |
| **`gudang_farmasi`** | `pharmacy` | `/gudang-farmasi/procurement/{skus,categories}` | `obat` (wajib BZA/KFA + event sync `pharmacy.medications`), `alkes_habis_pakai`, `bmhp` |
| **`gudang_umum`** | `general` | `/gudang-umum/procurement/{skus,categories}` | `umum` (ATK, linen, kebersihan, teknik, rumah tangga) |
| **`gudang_gizi`** | `nutrition` | `/gudang-gizi/procurement/{skus,categories}` | `gizi` (bahan basah/kering, susu enteral, kemasan makanan) |

## 2. Fitur Utama

1. **Auto-Generate SKU (`<PREFIX>-00001`) & Manual SKU:**
   - `SkuCatalogService::generateNextSku()` otomatis menghasilkan kode 5-digit sekuensial per tenant berdasarkan `item_categories.sku_prefix` (mis. `ATK-00001`, `GZB-00001`) atau jenis barang (`OBT`, `ALK`, `BMHP`, `UMM`, `GIZ`), dengan opsi input manual.
2. **Edit SKU, Lock Riwayat Transaksi, & Toggle Aktif/Non-Aktif:**
   - Kode `sku` dan `base_uom` **otomatis dikunci (read-only)** bila SKU sudah memiliki riwayat transaksi (`stock_batches`, `stock_movements`, `purchase_order_items`, atau `goods_receipt_items`).
   - Pembaruan SKU `obat` di Gudang Farmasi memancarkan event `PharmacySupplyItemUpdated` → Listener `SyncMedicationCatalogOnSupplyItemUpdated` menyinkronkan `pharmacy.medications` secara terisolasi (tanpa cross-module Eloquent mutation).
3. **Manajemen Kategori Barang (`procurement.item_categories`):**
   - CRUD + Toggle aktif/non-aktif per `warehouse_scope` lengkap dengan `sku_prefix`.
4. **Manajemen Multi-UOM (`procurement.item_uoms`):**
   - Konversi satuan per SKU (`UNIQUE (tenant_id, inventory_item_id, uom_name)`, `conversion_factor > 0`), dengan penanda `is_purchase_uom` & `is_dispense_uom`.
5. **Manajemen Multi-Barcode (`procurement.inventory_item_barcodes`) & Lookup Scan:**
   - CRUD + Toggle barcode kemasan (`EAN13`, `GS1_GTIN`, `CODE128`, `INTERNAL`) dengan `pack_uom` & `conversion_factor`, serta endpoint JSON `GET .../skus/lookup-barcode?code=...`.

## 3. Verifikasi Otomatis

- `tests/Feature/SkuMasterManagementTest.php` — Memverifikasi CRUD kategori & auto-generate `<PREFIX>-00001` lintas 3 gudang, lock `sku`/`base_uom` pasca transaksi, sync event `PharmacySupplyItemUpdated`, Multi-UOM, Multi-Barcode + lookup, isolasi `warehouse_scope`, dan isolasi Multi-Tenant.
