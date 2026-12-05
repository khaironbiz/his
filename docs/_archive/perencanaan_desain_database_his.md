# Perencanaan Desain Database HIS + RME + ERP (Multi-Tenant Terpusat)

**Versi Dokumen:** 2.0  
**Target Engine:** PostgreSQL 16 (Self-Hosted / Managed PostgreSQL Standar)  
**Model Multi-Tenancy:** Shared Database, Shared Schema dengan Isolasi **PostgreSQL Row-Level Security (RLS)**  
**Total Tabel:** 103 Tabel (4 Tabel Global + 99 Tabel *Tenant-Scoped*) dalam **7 PostgreSQL Schemas**  
**Standar & Kepatuhan:** HL7 FHIR R4, SNOMED CT, LOINC, ICD-10/11, DICOM, UU PDP (Indonesia), & Regulasi RME Kemenkes RI  

---

## 1. Ringkasan Eksekutif & Prinsip Arsitektur

Sistem Informasi Manajemen Rumah Sakit (HIS), Rekam Medis Elektronik (RME), dan Enterprise Resource Planning (ERP) ini dirancang sebagai platform **Multi-Tenant Terpusat** yang mampu melayani banyak rumah sakit dalam satu klaster PostgreSQL 16 tanpa mengorbankan isolasi data, integritas klinis, maupun akurasi akuntansi.

### Prinsip Desain Utama
1. **7 Explicit PostgreSQL Schemas:** Memisahkan domain bisnis secara tegas (`master`, `clinical`, `pharmacy`, `billing`, `accounting`, `procurement`, `audit`). Schema `public` hanya digunakan untuk tabel internal framework Laravel (`migrations`, `jobs`, `cache`, `sessions`).
2. **Primary Key UUID (`gen_random_uuid()`):** Mencegah enumerasi ID lintas tenant, mendukung sinkronisasi terdistribusi (SATUSEHAT/BPJS), dan optimal untuk *audit trail*.
3. **Pertahanan Berlapis Multi-Tenant (*Defense in Depth*):**
   - **Lapisan Aplikasi:** Laravel Global Scope (`BelongsToTenant`) + Middleware `SetTenantContext`.
   - **Lapisan Database:** `ENABLE ROW LEVEL SECURITY` + `FORCE ROW LEVEL SECURITY` pada seluruh 99 tabel *tenant-scoped* dengan user database non-superuser (`his_app_user`).
4. **Composite Unique Constraints & Indexes:** Seluruh nomor dokumen operasional unik per tenant (misal `UNIQUE (tenant_id, mrn)`, `UNIQUE (tenant_id, invoice_number)`, `UNIQUE (tenant_id, account_code)`), dengan `tenant_id` sebagai kolom terdepan pada indeks operasional.
5. **Integritas Transaksi di Level Database:**
   - Pemotongan stok obat menggunakan fungsi PL/pgSQL berbasis **FEFO** (*First Expired, First Out*) dengan *row locking* (`FOR UPDATE`).
   - Keseimbangan jurnal akuntansi (`SUM(debit) = SUM(credit)`) dijaga oleh **Deferred Constraint Trigger** di PostgreSQL.
   - Schema `audit` bersifat **append-only** (role aplikasi hanya mendapat hak `SELECT` dan `INSERT`).

---

## 2. Arsitektur 7 PostgreSQL Schemas & Pemetaan 103 Tabel

### Ringkasan Distribusi Tabel

| No | Schema | Jumlah Tabel | Tabel Global | Tabel Tenant-Scoped | Fokus Domain |
| :---: | :--- | :---: | :---: | :---: | :--- |
| 1 | `master` | 21 | 4 | 17 | Tenant, Terminologi Medis, IAM/RBAC, Organisasi, Lokasi, Layanan, SDM |
| 2 | `clinical` | 26 | 0 | 26 | Pasien, Kunjungan, SOAP, Asuhan Multidisiplin, Alergi, Penunjang (Lab/Rad), Operasi |
| 3 | `pharmacy` | 14 | 0 | 14 | Resep, Telaah, Klarifikasi Substitusi, Racikan, Dispensing, Double Check, Stop Obat |
| 4 | `billing` | 12 | 0 | 12 | Tarif, Penjamin/BPJS, Charge Items, Invoice, Pembayaran, Klaim, Deposit |
| 5 | `accounting` | 11 | 0 | 11 | COA, Cost Center, Periode Fiskal, Jurnal Umum, AR/AP, Kas/Bank, Aset Tetap |
| 6 | `procurement` | 13 | 0 | 13 | Vendor, Katalog Item, Gudang, Batch/Lot, Stok, PR/PO, Penerimaan, Mutasi, Opname |
| 7 | `audit` | 6 | 0 | 6 | FHIR Provenance, Audit Event, Access Log, Consent, Bridging Log (SATUSEHAT/BPJS) |
| **Total** | **7 Schemas** | **103** | **4** | **99** | **End-to-End HIS + RME + ERP** |

---

### 2.1. Schema `master` (21 Tabel: 4 Global + 17 Tenant-Scoped)

**Tabel Global (Tanpa `tenant_id` — Extend `BaseGlobalModel`):**
1. `master.tenants` — Registrasi rumah sakit (*id, code, name, subdomain, db_status, timezone, satusehat_org_id, bpjs_ppk_code, settings JSONB, is_active*).
2. `master.code_systems` — Katalog sistem kode standar global (ICD-10, ICD-11, ICD-9-CM, SNOMED CT, LOINC, KFA/ATC, UCUM).
3. `master.terminology_concepts` — Kamus konsep terminologi global (*code_system_id, code, display, definition, parent_code, attributes JSONB*) dengan indeks `pg_trgm` untuk *autocomplete*.
4. `master.permissions` — Daftar hak akses granular sistem berbasis *module.resource.action*.

**Tabel Tenant-Scoped (Wajib `tenant_id` — Extend `BaseTenantModel`):**
5. `master.roles` — Peran pengguna per RS (mendukung 30–50+ role akses: Dokter, Perawat, Apoteker, Kasir, Akuntansi, Admin, dll.).
6. `master.role_permissions` — Pemetaan peran ke *permissions* global.
7. `master.users` — Akun pengguna RS (*UNIQUE (tenant_id, email)*, *UNIQUE (tenant_id, username)*).
8. `master.user_roles` — Penugasan multi-peran ke pengguna.
9. `master.professions` — Master profesi klinis (Dokter Umum, Dokter Spesialis, Perawat, Bidan, Apoteker, Nutrisionis, Fisioterapis) untuk mendukung asuhan multidisiplin.
10. `master.organizations` — Struktur organisasi / instalasi / unit kerja RS (mendukung hierarki `parent_id` & `fhir_id`).
11. `master.locations` — Hirarki fisik gedung, lantai, ruangan, kamar, hingga tempat tidur (*bed management*, status: *available, occupied, cleaning, maintenance*).
12. `master.healthcare_services` — Poliklinik & layanan medis (IGD, Rawat Jalan, Rawat Inap, ICU, IBS, Hemodialisa).
13. `master.healthcare_service_locations` — Relasi layanan medis terhadap lokasi fisik.
14. `master.practitioners` — Data tenaga kesehatan (STR, SIP, IHS Practitioner ID, spesialisasi).
15. `master.practitioner_roles` — Peran praktisi di unit/poliklinik tertentu beserta jadwal praktik dasar.
16. `master.schedules` — Jadwal praktik dokter & ketersediaan sumber daya.
17. `master.schedule_slots` — Slot waktu janji temu (*appointment slots*).
18. `master.payers` — Master penjamin (Umum/Pribadi, BPJS Kesehatan, Asuransi Swasta, Perusahaan).
19. `master.payer_plans` — Kelas manfaat / skema pertanggungan penjamin.
20. `master.document_sequences` — Generator nomor dokumen per tenant & per tahun/bulan (RM, SEP, Resep, Invoice, Jurnal, PO).
21. `master.tenant_settings` — Konfigurasi operasional spesifik RS (kop surat, kebijakan farmasi, parameter akuntansi default).

---

### 2.2. Schema `clinical` (26 Tabel — Seluruhnya Tenant-Scoped)

1. `clinical.patients` — Identitas pasien (*UNIQUE (tenant_id, mrn)*, NIK terenkripsi/hash pencarian, IHS Patient ID, `fhir_payload`).
2. `clinical.patient_identifiers` — Multi-identifier (NIK, No. Kartu BPJS, Paspor, No. RM lama).
3. `clinical.patient_contacts` — Kontak darurat & penanggung jawab pasien.
4. `clinical.appointments` — Pendaftaran / reservasi antrean (integrasi Antrol BPJS).
5. `clinical.encounters` — Kunjungan klinis (IGD, RJ, RI, Penunjang; status FHIR, *class*, dokter DPJP, ruang rawat).
6. `clinical.encounter_participants` — Tim klinis yang terlibat pada kunjungan (DPJP utama, konsulen, perawat penanggung jawab).
7. `clinical.encounter_locations` — Riwayat perpindahan kamar/bed (*bed transfer history*) untuk perhitungan tarif rawat inap otomatis.
8. `clinical.triage_assessments` — Asesmen triase IGD (ESI / ATS, keluhan utama, GCS, skor nyeri).
9. `clinical.observations` — Tanda vital, antropometri, & hasil observasi klinis (**Partitioned by RANGE `effective_at`** per tahun/bulan, kode LOINC).
10. `clinical.allergy_intolerances` — Catatan alergi obat, makanan, & lingkungan (*substance_code, criticality, reaction, clinical_status*) sebagai sumber **Clinical Decision Support (CDS)** saat peresepan.
11. `clinical.conditions` — Diagnosis medis (ICD-10/11, SNOMED CT; tipe: *admission, working, primary, secondary, discharge*).
12. `clinical.clinical_notes` — CPPT / Catatan Perkembangan Pasien Terintegrasi berformat **SOAP** (*Subjective, Objective, Assessment, Plan*) lintas profesi dengan tanda tangan elektronik & verifikasi DPJP.
13. `clinical.care_plans` — Rencana asuhan **multidisiplin** (*profession_id*, SDKI/SLKI/SIKI untuk keperawatan, ADIME untuk gizi, rencana fisioterapi).
14. `clinical.care_plan_activities` — Intervensi & implementasi harian dari `care_plans`.
15. `clinical.procedures` — Tindakan medis & keperawatan (ICD-9-CM / SNOMED CT, pelaksana, asisten, waktu mulai/selesai).
16. `clinical.service_requests` — Order penunjang (Laboratorium, Radiologi, Konsultasi, Rehabilitasi).
17. `clinical.specimens` — Manajemen spesimen laboratorium (barcode, jenis sampel, waktu pengambilan & penerimaan).
18. `clinical.diagnostic_reports` — Laporan hasil akhir laboratorium & radiologi (termasuk `dicom_study_uid` untuk integrasi PACS).
19. `clinical.diagnostic_report_observations` — Relasi laporan diagnostik ke detail nilai parameter di `observations`.
20. `clinical.imaging_studies` — Metadata studi radiologi/DICOM (modality, series count, URL viewer PACS).
21. `clinical.surgical_schedules` — Penjadwalan kamar operasi (IBS), tim bedah, & anestesi.
22. `clinical.surgical_records` — Laporan operasi, *WHO Surgical Safety Checklist*, & catatan anestesi.
23. `clinical.nursing_assessments` — Pengkajian awal keperawatan (risiko jatuh Morse/Humpty Dumpty, dekubitus Braden, nutrisi).
24. `clinical.fluid_balances` — Pemantauan keseimbangan cairan (intake/output) untuk pasien Rawat Inap & ICU.
25. `clinical.discharge_summaries` — Resume medis pulang, kondisi pulang, instruksi kontrol, & obat pulang.
26. `clinical.referrals` — Surat rujukan internal maupun eksternal (SISRUTE / P-Care / VClaim).

---

### 2.3. Schema `pharmacy` (14 Tabel — Seluruhnya Tenant-Scoped)

Dirancang untuk keamanan obat tingkat rumah sakit (*medication safety*):
1. `pharmacy.medications` — Master obat RS terhubung ke KFA/SNOMED/ATC, *high-alert flag*, LASA flag, narkotika/psikotropika, & link ke `procurement.inventory_items`.
2. `pharmacy.medication_requests` — Header resep elektronik dari dokter (*prescription_number*, status, prioritas, encounter).
3. `pharmacy.medication_request_items` — Detail item resep (obat tunggal maupun racikan *compound*, dosis, rute, frekuensi, durasi, instruksi, `is_high_alert`, `stopped_by`, `stopped_at`, `stop_reason` untuk penghentian obat permanen).
4. `pharmacy.medication_request_ingredients` — Komposisi bahan penyusun untuk item resep **racikan** (*compounding ingredients*).
5. `pharmacy.prescription_reviews` — **Telaah resep per-item** oleh apoteker (administratif, farmasetis, klinis termasuk cek interaksi & alergi).
6. `pharmacy.prescription_clarifications` — Alur **klarifikasi & substitusi obat** antara Apoteker dan Dokter (permintaan penggantian merk/generik/dosis, respons persetujuan/penolakan dokter, *timestamp* audit).
7. `pharmacy.medication_dispenses` — Penyerahan obat kepada pasien/perawat (termasuk `double_check_by` & `double_check_at` wajib untuk obat *high-alert*).
8. `pharmacy.medication_dispense_items` — Detail item & *batch* yang diserahkan (terhubung ke pemotongan stok FEFO).
9. `pharmacy.medication_administrations` — Catatan pemberian obat (e-MAR / *Electronic Medication Administration Record*) oleh perawat di ruang rawat (6 Benar, *double check* untuk *high-alert*).
10. `pharmacy.medication_returns` — Retur obat dari ruang rawat inap / pasien ke instalasi farmasi (memicu kredit *billing* & pengembalian stok).
11. `pharmacy.medication_return_items` — Detail batch & jumlah obat yang diretur.
12. `pharmacy.drug_interactions` — Basis data aturan interaksi obat-obat & obat-alergi lokal/RS.
13. `pharmacy.formulary_items` — Formularium RS & Formularium Nasional (Fornas) untuk validasi klaim BPJS.
14. `pharmacy.counseling_records` — Catatan PIO (Pelayanan Informasi Obat) & konseling apoteker kepada pasien.

---

### 2.4. Schema `billing` (12 Tabel — Seluruhnya Tenant-Scoped)

1. `billing.tariff_categories` — Kelompok tarif (Akomodasi, Visite, Tindakan Medis, Penunjang, Farmasi, BHP).
2. `billing.tariffs` — Master tarif layanan berdasarkan kelas perawatan & penjamin (*effective_from, effective_to*).
3. `billing.tariff_components` — Pecahan komponen tarif (Jasa Sarana, Jasa Pelayanan/Dokter, BHP) untuk distribusi jasa medis & akuntansi.
4. `billing.charge_items` — Transaksi tagihan granular yang tercipta otomatis dari *domain event* (tindakan, farmasi dispense, kamar, lab/rad).
5. `billing.invoices` — Faktur tagihan pasien / penjamin (*UNIQUE (tenant_id, invoice_number)*, subtotal, diskon, pajak, total, status).
6. `billing.invoice_items` — Rincian baris faktur terhubung ke `charge_items`.
7. `billing.payments` — Pembayaran kasir (tunai, QRIS, EDC/kartu, transfer, pemotongan deposit).
8. `billing.payment_allocations` — Alokasi pembayaran ke satu atau beberapa faktur (mendukung *split billing* pasien + asuransi).
9. `billing.patient_deposits` — Uang muka rawat inap & riwayat penggunaannya.
10. `billing.insurance_claims` — Pengajuan klaim BPJS (INA-CBG / SEP) & asuransi swasta (*claim_number*, status verifikasi, nilai diajukan vs disetujui).
11. `billing.insurance_claim_items` — Detail berkas & item tagihan yang diklaimkan.
12. `billing.cashier_shifts` — Manajemen shift kasir (saldo awal, total penerimaan per metode bayar, serah terima/closing).

---

### 2.5. Schema `accounting` (11 Tabel — Seluruhnya Tenant-Scoped)

1. `accounting.chart_of_accounts` — Bagan Akun Standar RS (*UNIQUE (tenant_id, account_code)*, tipe: Asset, Liability, Equity, Revenue, Expense, COGS; saldo normal Debit/Kredit).
2. `accounting.cost_centers` — Pusat biaya & pendapatan per instalasi/unit (IGD, Poli, Rawat Inap, Farmasi, Lab, Radiologi, Manajemen) untuk laporan Laba-Rugi per unit.
3. `accounting.fiscal_periods` — Periode akuntansi bulanan/tahunan (*open, soft_closed, hard_closed* untuk mengunci mutasi periode lalu).
4. `accounting.journal_entries` — Header jurnal umum/otomatis (*UNIQUE (tenant_id, journal_number)*, `source_module`, `source_id`, status: *draft, posted, reversed*).
5. `accounting.journal_lines` — Baris jurnal (*account_id, cost_center_id, debit, credit, description*) — dijaga oleh **Deferred Constraint Trigger**.
6. `accounting.accounts_receivable` — Buku pembantu Piutang (Piutang BPJS, Asuransi, Perusahaan, Pasien) dengan `due_date` untuk *AR Aging*.
7. `accounting.accounts_payable` — Buku pembantu Utang Usaha ke vendor/PBF dengan `due_date` untuk *AP Aging*.
8. `accounting.bank_accounts` — Master rekening bank & kas kecil RS terhubung ke akun COA.
9. `accounting.bank_transactions` — Mutasi kas/bank & rekonsiliasi bank.
10. `accounting.fixed_assets` — Daftar aset tetap RS (Alat Kesehatan, Gedung, IT) beserta metode penyusutan.
11. `accounting.asset_depreciations` — Jadwal & realisasi penyusutan bulanan aset tetap.

---

### 2.6. Schema `procurement` (13 Tabel — Seluruhnya Tenant-Scoped)

1. `procurement.vendors` — Master PBF (Pedagang Besar Farmasi) & pemasok umum/alkes.
2. `procurement.item_categories` — Kategori barang (Obat Generik, Obat Paten, BHP Medis, Reagen Lab, ATK).
3. `procurement.inventory_items` — Katalog barang & satuan terkecil (*UNIQUE (tenant_id, sku)*, *min_stock*, *reorder_point*, `avg_cost`).
4. `procurement.item_uoms` — Konversi satuan barang (Box -> Strip -> Tablet).
5. `procurement.warehouses` — Gudang pusat farmasi, depo IGD, depo RJ, depo RI, gudang umum.
6. `procurement.stock_batches` — Stok per batch/lot & tanggal kedaluwarsa (*batch_number, expired_date, qty_on_hand, unit_cost*) — basis **FEFO**.
7. `procurement.stock_movements` — Kartu stok (*immutable ledger* keluar/masuk/mutasi/opname) untuk audit persediaan & perhitungan HPP (COGS).
8. `procurement.purchase_requisitions` — Permintaan pembelian (PR) dari unit kerja.
9. `procurement.purchase_orders` — Pesanan pembelian (PO) ke vendor (*UNIQUE (tenant_id, po_number)*).
10. `procurement.purchase_order_items` — Detail barang, harga negosiasi, diskon, & PPN pada PO.
11. `procurement.goods_receipts` — Penerimaan barang (GRN) di gudang beserta faktur vendor (memicu pembuatan `accounts_payable` & jurnal persediaan).
12. `procurement.goods_receipt_items` — Detail penerimaan per nomor batch & tanggal kedaluwarsa.
13. `procurement.stock_opnames` — Pencatatan stok opname berkala & penyesuaian selisih stok.

---

### 2.7. Schema `audit` (6 Tabel — Append-Only & Tenant-Scoped)

1. `audit.provenances` — Rekam jejak perubahan data klinis sesuai standar **FHIR Provenance** (**Partitioned by RANGE `recorded_at`**).
2. `audit.provenance_targets` — Referensi entitas target yang diubah (*target_schema, target_table, target_id*).
3. `audit.provenance_agents` — Aktor (user/praktisi/sistem) yang melakukan aktivitas beserta tanda tangan digital.
4. `audit.audit_events` — Log keamanan, login, akses data sensitif pasien (*read/export audit* sesuai UU PDP).
5. `audit.patient_consents` — Persetujuan tindakan medis, general consent, & persetujuan pertukaran data SATUSEHAT.
6. `audit.integration_logs` — Log *request/response* bridging eksternal (SATUSEHAT FHIR API, BPJS VClaim, Antrol, LIS, PACS).

---

## 3. Diagram Arsitektur & Alur Sistem (Mermaid)

### 3.1. Arsitektur Multi-Tenant & 7 Schemas

```mermaid
flowchart TB
    Client[Browser / Mobile / Bridging] --> Edge[FrankenPHP + Caddy Wildcard SSL]
    Edge --> MW[Middleware: SetTenantContext]
    MW -->|set_config app.current_tenant_id| PGB[PgBouncer - Session Mode]
    PGB -->|Role: his_app_user - NOSUPERUSER| PG[(PostgreSQL 16)]

    subgraph PG [PostgreSQL 16 - Single DB, 7 Schemas + RLS]
        direction LR
        S1[master\n4 Global + 17 Tenant]
        S2[clinical\n26 Tenant]
        S3[pharmacy\n14 Tenant]
        S4[billing\n12 Tenant]
        S5[accounting\n11 Tenant]
        S6[procurement\n13 Tenant]
        S7[audit\n6 Tenant Append-Only]
    end
```

### 3.2. Alur Dispensing Farmasi, FEFO, Auto-Billing & COGS (ACID)

```mermaid
sequenceDiagram
    actor Apoteker
    participant PharSvc as PharmacyService
    participant DB as PostgreSQL (TX ACID)
    participant BillEvt as BillingListener
    participant AccEvt as AccountingListener

    Apoteker->>PharSvc: Submit Dispense (incl. Double Check High-Alert)
    PharSvc->>DB: BEGIN TRANSACTION
    PharSvc->>DB: CALL procurement.fn_deduct_stock_fefo(tenant, warehouse, item, qty)
    DB-->>PharSvc: Return batch allocations & total COGS
    PharSvc->>DB: INSERT pharmacy.medication_dispenses & items
    PharSvc->>BillEvt: Dispatch MedicationDispensed Event
    BillEvt->>DB: INSERT billing.charge_items (Harga Jual)
    PharSvc->>AccEvt: Dispatch Journal COGS Event
    AccEvt->>DB: INSERT accounting.journal_entries & lines (Dr HPP / Cr Persediaan)
    DB->>DB: Deferred Trigger Check SUM(debit) = SUM(credit)
    PharSvc->>DB: COMMIT
    PharSvc-->>Apoteker: Dispense Sukses + Provenance Tercatat
```

---

## 4. Logika Database PL/pgSQL Kritis

### 4.1. Fungsi Pemotongan Stok FEFO (`procurement.fn_deduct_stock_fefo`)

Menggunakan `FOR UPDATE` pada baris *batch* yang diurutkan berdasarkan `expired_date ASC` untuk mencegah *race condition* stok negatif.

```sql
CREATE OR REPLACE FUNCTION procurement.fn_deduct_stock_fefo(
    p_tenant_id UUID,
    p_warehouse_id UUID,
    p_item_id UUID,
    p_qty_needed NUMERIC(14,4),
    p_ref_type VARCHAR,
    p_ref_id UUID,
    p_actor_id UUID
)
RETURNS TABLE (
    batch_id UUID,
    qty_deducted NUMERIC(14,4),
    unit_cost NUMERIC(18,4)
)
LANGUAGE plpgsql
AS $$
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
        SET qty_on_hand = qty_on_hand - v_take,
            updated_at = NOW()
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
        batch_id := v_batch.id;
        qty_deducted := v_take;
        unit_cost := v_batch.unit_cost;
        RETURN NEXT;
    END LOOP;

    IF v_remaining > 0 THEN
        RAISE EXCEPTION 'Insufficient non-expired stock for item %, short by %', p_item_id, v_remaining;
    END IF;
END;
$$;
```

### 4.2. Deferred Constraint Trigger Keseimbangan Jurnal Akuntansi

Menjamin tidak ada jurnal tidak seimbang (*unbalanced*) yang pernah berhasil di-*commit* ke database.

```sql
CREATE OR REPLACE FUNCTION accounting.fn_validate_journal_balance()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
DECLARE
    v_journal_id UUID;
    v_total_debit NUMERIC(18,2);
    v_total_credit NUMERIC(18,2);
    v_status VARCHAR;
BEGIN
    v_journal_id := COALESCE(NEW.journal_entry_id, OLD.journal_entry_id);

    SELECT status INTO v_status
    FROM accounting.journal_entries
    WHERE id = v_journal_id;

    -- Hanya validasi ketat saat jurnal berstatus posted
    IF v_status = 'posted' THEN
        SELECT COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0)
        INTO v_total_debit, v_total_credit
        FROM accounting.journal_lines
        WHERE journal_entry_id = v_journal_id;

        IF v_total_debit <> v_total_credit OR v_total_debit <= 0 THEN
            RAISE EXCEPTION 'Journal % is unbalanced: debit=%, credit=%',
                v_journal_id, v_total_debit, v_total_credit;
        END IF;
    END IF;

    RETURN NULL;
END;
$$;

CREATE CONSTRAINT TRIGGER trg_validate_journal_lines_balance
AFTER INSERT OR UPDATE OR DELETE ON accounting.journal_lines
DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW
EXECUTE FUNCTION accounting.fn_validate_journal_balance();
```

---

## 5. Skrip PL/pgSQL Otomatis Aktivasi PostgreSQL RLS (Fase 10)

Dijalankan setelah seluruh 103 tabel selesai dimigrasi. Skrip ini bersifat idempoten dan melewati 4 tabel global.

```sql
DO $$
DECLARE
    v_rec RECORD;
    v_policy_name CONSTANT TEXT := 'tenant_isolation_policy';
    v_excluded_tables CONSTANT TEXT[] := ARRAY[
        'master.tenants',
        'master.code_systems',
        'master.terminology_concepts',
        'master.permissions'
    ];
BEGIN
    FOR v_rec IN
        SELECT
            n.nspname AS schema_name,
            c.relname AS table_name,
            n.nspname || '.' || c.relname AS full_table_name
        FROM pg_class c
        JOIN pg_namespace n ON n.oid = c.relnamespace
        WHERE n.nspname IN (
            'master', 'clinical', 'pharmacy', 'billing', 'accounting', 'procurement', 'audit'
        )
          AND c.relkind IN ('r', 'p')
          AND NOT c.relispartition
          AND (n.nspname || '.' || c.relname) <> ALL (v_excluded_tables)
        ORDER BY n.nspname, c.relname
    LOOP
        IF EXISTS (
            SELECT 1
            FROM information_schema.columns
            WHERE table_schema = v_rec.schema_name
              AND table_name   = v_rec.table_name
              AND column_name  = 'tenant_id'
        ) THEN
            EXECUTE format('ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY;', v_rec.schema_name, v_rec.table_name);
            EXECUTE format('ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY;', v_rec.schema_name, v_rec.table_name);
            EXECUTE format('DROP POLICY IF EXISTS %I ON %I.%I;', v_policy_name, v_rec.schema_name, v_rec.table_name);
            EXECUTE format(
                'CREATE POLICY %I ON %I.%I
                 USING (tenant_id = NULLIF(current_setting(''app.current_tenant_id'', true), '''')::UUID)
                 WITH CHECK (tenant_id = NULLIF(current_setting(''app.current_tenant_id'', true), '''')::UUID);',
                v_policy_name, v_rec.schema_name, v_rec.table_name
            );
            RAISE NOTICE 'RLS aktif pada: %', v_rec.full_table_name;
        ELSE
            RAISE WARNING 'DILEWATI (kolom tenant_id tidak ditemukan): %', v_rec.full_table_name;
        END IF;
    END LOOP;
END $$;
```

### Query Verifikasi RLS
```sql
SELECT schemaname, tablename, rowsecurity
FROM pg_tables
WHERE schemaname IN ('master', 'clinical', 'pharmacy', 'billing', 'accounting', 'procurement', 'audit')
ORDER BY rowsecurity ASC, schemaname, tablename;
```

---

## 6. Query Laporan Keuangan Lintas Schema

Seluruh *query* di bawah otomatis terisolasi per rumah sakit ketika dijalankan dalam sesi yang telah mengeset `app.current_tenant_id`.

### 6.1. Neraca Saldo (*Trial Balance*)
```sql
SELECT
    coa.account_code,
    coa.account_name,
    coa.account_type,
    COALESCE(SUM(jl.debit), 0) AS total_debit,
    COALESCE(SUM(jl.credit), 0) AS total_credit,
    COALESCE(SUM(jl.debit - jl.credit), 0) AS net_balance
FROM accounting.chart_of_accounts coa
LEFT JOIN accounting.journal_lines jl ON jl.account_id = coa.id
LEFT JOIN accounting.journal_entries je
    ON je.id = jl.journal_entry_id
   AND je.status = 'posted'
   AND je.entry_date BETWEEN :start_date AND :end_date
GROUP BY coa.account_code, coa.account_name, coa.account_type
ORDER BY coa.account_code;
```

### 6.2. Laba-Rugi per Unit / *Cost Center* (*Profit & Loss*)
```sql
SELECT
    cc.code AS cost_center_code,
    cc.name AS cost_center_name,
    coa.account_type,
    coa.account_code,
    coa.account_name,
    CASE
        WHEN coa.account_type = 'REVENUE' THEN COALESCE(SUM(jl.credit - jl.debit), 0)
        ELSE COALESCE(SUM(jl.debit - jl.credit), 0)
    END AS amount
FROM accounting.journal_lines jl
JOIN accounting.journal_entries je ON je.id = jl.journal_entry_id
JOIN accounting.chart_of_accounts coa ON coa.id = jl.account_id
LEFT JOIN accounting.cost_centers cc ON cc.id = jl.cost_center_id
WHERE je.status = 'posted'
  AND je.entry_date BETWEEN :start_date AND :end_date
  AND coa.account_type IN ('REVENUE', 'COGS', 'EXPENSE')
GROUP BY cc.code, cc.name, coa.account_type, coa.account_code, coa.account_name
ORDER BY cc.code, coa.account_type, coa.account_code;
```

### 6.3. Analisis Umur Piutang (*AR Aging* — BPJS, Asuransi, Pasien)
```sql
SELECT
    p.name AS payer_name,
    SUM(CASE WHEN CURRENT_DATE - ar.due_date <= 0 THEN ar.outstanding_amount ELSE 0 END) AS current_not_due,
    SUM(CASE WHEN CURRENT_DATE - ar.due_date BETWEEN 1 AND 30 THEN ar.outstanding_amount ELSE 0 END) AS days_1_30,
    SUM(CASE WHEN CURRENT_DATE - ar.due_date BETWEEN 31 AND 60 THEN ar.outstanding_amount ELSE 0 END) AS days_31_60,
    SUM(CASE WHEN CURRENT_DATE - ar.due_date BETWEEN 61 AND 90 THEN ar.outstanding_amount ELSE 0 END) AS days_61_90,
    SUM(CASE WHEN CURRENT_DATE - ar.due_date > 90 THEN ar.outstanding_amount ELSE 0 END) AS days_over_90,
    SUM(ar.outstanding_amount) AS total_ar
FROM accounting.accounts_receivable ar
LEFT JOIN master.payers p ON p.id = ar.payer_id
WHERE ar.outstanding_amount > 0
GROUP BY p.name
ORDER BY total_ar DESC;
```

### 6.4. Analisis Umur Utang Usaha (*AP Aging* — PBF & Vendor)
```sql
SELECT
    v.name AS vendor_name,
    SUM(CASE WHEN CURRENT_DATE - ap.due_date <= 0 THEN ap.outstanding_amount ELSE 0 END) AS current_not_due,
    SUM(CASE WHEN CURRENT_DATE - ap.due_date BETWEEN 1 AND 30 THEN ap.outstanding_amount ELSE 0 END) AS days_1_30,
    SUM(CASE WHEN CURRENT_DATE - ap.due_date BETWEEN 31 AND 60 THEN ap.outstanding_amount ELSE 0 END) AS days_31_60,
    SUM(CASE WHEN CURRENT_DATE - ap.due_date > 60 THEN ap.outstanding_amount ELSE 0 END) AS days_over_60,
    SUM(ap.outstanding_amount) AS total_ap
FROM accounting.accounts_payable ap
JOIN procurement.vendors v ON v.id = ap.vendor_id
WHERE ap.outstanding_amount > 0
GROUP BY v.name
ORDER BY total_ap DESC;
```

### 6.5. Ringkasan Arus Kas (*Cash Flow* Metode Langsung)
```sql
SELECT
    bt.cashflow_category, -- OPERATING, INVESTING, FINANCING
    SUM(CASE WHEN bt.direction = 'IN' THEN bt.amount ELSE 0 END) AS cash_in,
    SUM(CASE WHEN bt.direction = 'OUT' THEN bt.amount ELSE 0 END) AS cash_out,
    SUM(CASE WHEN bt.direction = 'IN' THEN bt.amount ELSE -bt.amount END) AS net_cash_flow
FROM accounting.bank_transactions bt
WHERE bt.transaction_date BETWEEN :start_date AND :end_date
  AND bt.status = 'cleared'
GROUP BY bt.cashflow_category
ORDER BY bt.cashflow_category;
```
