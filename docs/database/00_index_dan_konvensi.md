# 00 — Index Database & Konvensi Global (HIS + RME + ERP)

**Versi:** 2.0 | **Engine:** PostgreSQL 16 | **Multi-Tenancy:** Shared DB, Shared Schema + RLS  
**Total:** 108 Tabel (4 Global + 104 Tenant-Scoped) dalam 7 Schemas | **Standar:** HL7 FHIR R4, SNOMED CT, LOINC, ICD-10/11, DICOM, UU PDP, RME Kemenkes RI

## 1. Distribusi 108 Tabel per Schema
| File | Schema | Total | Global | Tenant | Fokus Domain |
| :--- | :--- | :---: | :---: | :---: | :--- |
| [01_master.md](file:///c:/xampp/htdocs/his/docs/database/01_master.md) | `master` | 21 | 4 | 17 | Tenant, Terminologi Medis, IAM/RBAC, Organisasi, Lokasi, Layanan, SDM |
| [02_clinical.md](file:///c:/xampp/htdocs/his/docs/database/02_clinical.md) | `clinical` | 26 | 0 | 26 | Pasien, Kunjungan, SOAP, Asuhan Multidisiplin, Alergi, Penunjang, Operasi |
| [03_pharmacy.md](file:///c:/xampp/htdocs/his/docs/database/03_pharmacy.md) | `pharmacy` | 15 | 0 | 15 | Master Obat KFA & Kandungan (BZA), Resep, Telaah, Klarifikasi Substitusi, Racikan, Dispensing, Double Check, Stop Obat |
| [04_billing.md](file:///c:/xampp/htdocs/his/docs/database/04_billing.md) | `billing` | 12 | 0 | 12 | Tarif, Penjamin/BPJS, Charge Items, Invoice, Pembayaran, Klaim, Deposit |
| [05_accounting.md](file:///c:/xampp/htdocs/his/docs/database/05_accounting.md) | `accounting` | 11 | 0 | 11 | COA, Cost Center, Periode Fiskal, Jurnal (+ Deferred Trigger), AR/AP, Bank, Aset |
| [06_procurement.md](file:///c:/xampp/htdocs/his/docs/database/06_procurement.md) | `procurement` | 18 | 0 | 18 | Vendor/PBF & Pivot Distributor-Manufacturer, Manufacturer, Katalog Item & Multi-Barcode, Gudang, Batch FEFO (+ PL/pgSQL), Stok, PR & PR Items, PO/SP, GRN, Stock Opname & Berita Acara |
| [07_audit.md](file:///c:/xampp/htdocs/his/docs/database/07_audit.md) | `audit` | 6 | 0 | 6 | FHIR Provenance, Audit Event, Access Log, Consent, Bridging Log (Append-Only) |
| [08_rls_dan_query_laporan.md](file:///c:/xampp/htdocs/his/docs/database/08_rls_dan_query_laporan.md) | *Cross-Schema* | — | — | — | Skrip Aktivasi RLS (Fase 10), Verifikasi RLS, & 5 Query Laporan Keuangan |

## 2. Konvensi & Prinsip Desain Wajib
- **Explicit Schemas:** `master`, `clinical`, `pharmacy`, `billing`, `accounting`, `procurement`, `audit`. Schema `public` khusus tabel internal Laravel (`migrations`, `jobs`, `cache`, `sessions`).
- **Primary Key:** `UUID DEFAULT gen_random_uuid()`.
- **Multi-Tenant Defense in Depth:**
  - App layer: `BelongsToTenant` Global Scope + `SetTenantContext` middleware.
  - DB layer: `ENABLE` + `FORCE ROW LEVEL SECURITY` pada 102 tabel tenant-scoped, dieksekusi oleh `his_app_user` (`NOSUPERUSER`).
- **Tenant Constraints & Indexes:**
  - Kolom wajib pada 102 tabel: `tenant_id UUID NOT NULL REFERENCES master.tenants(id)`.
  - Nomor dokumen lokal wajib composite unique: `UNIQUE (tenant_id, mrn)`, `UNIQUE (tenant_id, invoice_number)`, `UNIQUE (tenant_id, account_code)`, `UNIQUE (tenant_id, sku)`, `UNIQUE (tenant_id, po_number)`, `UNIQUE (tenant_id, journal_number)`.
  - `tenant_id` wajib sebagai *leading column* pada indeks operasional.
- **DB-Level Integrity:** FEFO stock deduction (`FOR UPDATE`), Deferred Constraint Trigger balance jurnal (`SUM(debit) = SUM(credit)`), dan `audit.*` append-only (`SELECT, INSERT` only).

## 3. Diagram Arsitektur & Alur ACID

### Arsitektur Multi-Tenant & 7 Schemas
```mermaid
flowchart TB
    Client[Browser / Mobile / Bridging] --> Edge[FrankenPHP + Caddy Wildcard SSL]
    Edge --> MW[Middleware: SetTenantContext]
    MW -->|set_config app.current_tenant_id| PGB[PgBouncer - Session Mode]
    PGB -->|Role: his_app_user - NOSUPERUSER| PG[(PostgreSQL 16)]
    subgraph PG [PostgreSQL 16 - Single DB, 7 Schemas + RLS]
        direction LR
        S1[master: 4 Global + 17 Tenant]
        S2[clinical: 26 Tenant]
        S3[pharmacy: 15 Tenant]
        S4[billing: 12 Tenant]
        S5[accounting: 11 Tenant]
        S6[procurement: 15 Tenant]
        S7[audit: 6 Tenant Append-Only]
    end
```

### Alur Dispensing Farmasi, FEFO, Auto-Billing & COGS (ACID)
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
