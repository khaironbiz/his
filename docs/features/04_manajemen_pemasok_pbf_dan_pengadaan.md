# 04 — Manajemen Pemasok (PBF) Multi-Manufacturer & Pengadaan Farmasi

> **Modul:** `app/Modules/Procurement/` | **Role:** `gudang_farmasi`, `pengadaan` (eksklusif PO/SP), `admin` | **Schema:** `procurement.*` (Tenant-Scoped + RLS)

---

## 1. Ringkasan & Pemisahan Wewenang (Segregation of Duties)

Fitur ini memisahkan fungsi perencanaan/penerimaan barang di **Gudang Farmasi** dengan fungsi pembelian resmi di **Unit Pengadaan**, sekaligus menegakkan kepatuhan CDOB BPOM dan relasi **Many-to-Many Pemasok (PBF) ↔ Manufacturer**:

| Role | Prefix Route | Wewenang Utama |
| :--- | :--- | :--- |
| **`gudang_farmasi`** | `/gudang-farmasi/procurement/*` | Master Pemasok (PBF) & pemetaan Manufacturer, Master Manufacturer, Usulan Pembelian (**PR**) manual & auto-reorder stok kritis (`<= reorder_point`), Penerimaan Barang (**GRN**) parsial/penuh, & Stock Opname |
| **`pengadaan`** | `/pengadaan/procurement/*` | Master Pemasok (PBF) & pemetaan Manufacturer, Review/Approval/Penolakan **PR**, serta **EKSKLUSIF** menerbitkan, mencetak (**Surat Pesanan / SP**), dan membatalkan **PO/SP** (`middleware('role:pengadaan')`) |

## 2. Relasi PBF ↔ Manufacturer (Many-to-Many)

Setiap Pemasok (`procurement.vendors`) dapat menjadi distributor dari **beberapa** Manufacturer (`procurement.manufacturers`) melalui tabel pivot `procurement.vendor_manufacturers` (`UNIQUE (tenant_id, vendor_id, manufacturer_id)` + PostgreSQL RLS):
- Menyimpan jenis distribusi (`principal`, `authorized`, `sub_distributor`), nomor Surat Penunjukan (`appointment_letter_number`), masa berlaku (`valid_from`–`valid_until`), diskon kontrak (`default_discount_pct`), `lead_time_days`, dan penanda distributor utama (`is_primary`).
- Legalitas PBF/IPAK & Sertifikat CDOB pada `procurement.vendors` dipantau otomatis (`valid` / `expiring` ≤ 60 hari / `expired` / `inactive`).
- Reverse lookup: halaman Master Manufacturer menampilkan badge PBF yang mendistribusikan masing-masing produsen.

## 3. Aturan Validasi Keras (Hard Block) pada PO/SP

Pada `PurchaseOrderService::create()` (eksklusif role `pengadaan`):
1. **Legalitas PBF:** Pemasok non-aktif atau yang izin PBF / sertifikat CDOB-nya sudah kedaluwarsa (`expired_at < today`) **diblokir keras**.
2. **Distributor–Manufacturer Guard (Hard Block):** Setiap item PO yang memiliki `manufacturer_id` wajib dipesan ke PBF yang terdaftar sebagai distributor **aktif & berlaku** untuk manufacturer tersebut di `procurement.vendor_manufacturers`. Jika belum terdaftar, sistem memblokir pembuatan PO dengan pesan validasi eksplisit.
3. **Jenis Surat Pesanan (SP) BPOM:** Mendukung `regular` (`PO-PGD`), `oot` (`SP-OOT`), `precursor` (`SP-PREK`), `psychotropic` (`SP-PSIK`), dan `narcotic` (`SP-NARK`) beserta halaman cetak SP (`/pengadaan/procurement/orders/{po}/print`).

## 4. Alur PR → PO/SP → GRN Parsial → Event Accounting

1. **Gudang Farmasi** mengajukan PR (`PurchaseRequisitionService`), opsional dari saran otomatis item di bawah `reorder_point`.
2. **Unit Pengadaan** menyetujui/menolak PR (`approved` / `rejected`), lalu mengonversi PR menjadi PO/SP (`pr.status` → `partially_ordered` / `ordered`).
3. **Gudang Farmasi** melakukan penerimaan barang (**GRN** via `PharmacyWarehouseService::receiveGoods()`):
   - Menambah `stock_batches` (FEFO), `stock_movements` (`IN_GRN`), dan memperbarui weighted `avg_cost` dalam `DB::transaction()`.
   - Memperbarui `purchase_order_items.qty_received` dan status PO (`partially_received` → `received`).
   - Men-dispatch domain event `GoodsReceiptPosted` (membawa `totalCost` & `paymentTermDays` vendor) untuk integrasi AP & Jurnal Persediaan di modul `Accounting`.

## 5. Verifikasi Otomatis

- `tests/Feature/VendorAndProcurementWorkflowTest.php` — Verifikasi CRUD PBF multi-manufacturer, RBAC eksklusif `pengadaan` untuk PO/SP, hard block distributor-manufacturer & izin expired, alur PR → Approval → PO/SP → Partial/Full GRN + event `GoodsReceiptPosted`, dan isolasi Multi-Tenant.
- `tests/Feature/PharmacyWarehouseWorkflowTest.php` — Verifikasi integrasi lengkap Gudang Farmasi & Pengadaan.
