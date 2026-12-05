# 00 — Index Perencanaan & Status Fitur HIS + RME + ERP

> **Aturan:** Setiap penambahan fitur baru wajib memperbarui indeks ini serta dokumen terkait di `docs/architecture/`, `docs/database/`, atau membuat file perencanaan fitur baru di `docs/features/<nn>_<nama_fitur>.md` (maksimal ~3–5 KB).

## Daftar Fitur Terimplementasi

| No | Modul | Fitur & Ringkasan Teknis | Role Eksklusif / Akses | Referensi Skema |
| :---: | :--- | :--- | :--- | :--- |
| 1 | `Shared` | Multi-Tenant RLS (PostgreSQL 16 Session Mode), `SetTenantContext` (sebelum `StartSession`), `BelongsToTenant`, `RecordProvenance`, `RoleNavigationBuilder`, Dual-Theme Neo-Medical Full-Width | Semua | `00_index_dan_konvensi.md` |
| 2 | `IAM` | Login 3-Faktor (`username` + PIN Argon2id/Bcrypt + Google Authenticator TOTP RFC 6238), anti-replay Redis 60s, lockout 5× gagal, idle timeout, Manajemen Staf & Role, Dev Quick Login (`APP_ENV=local`) | `admin` (manajemen), Semua (auth) | `01_master.md` |
| 3 | `Master` | Manajemen Organisasi (`Organization`: CRUD + Detail & hirarki *organization child* multi-level) & Lokasi/Bed (`Location`: Gedung→Lantai→Ward→Kamar→Bed) standar **HL7 FHIR R4 / SATUSEHAT** + endpoint `application/fhir+json` | `admin` | `01_master.md`, `02_master_lokasi_dan_bed.md` |
| 4 | `Patient` | Pendaftaran Pasien **Kamus Data RME Kemenkes (KMK 1423/2022)** + FHIR Patient SATUSEHAT, auto-MRN sekuensial per tenant, enkripsi NIK & `nik-ibu` (bayi baru lahir), Mr./Mrs. X IGD, relasi opsional `user_id` | **`admission` ONLY** | `02_clinical.md` |
| 5 | `Clinical` | Catatan Observasi Tanda Vital (LOINC + auto-flag kritis + deduplikasi tanda vital terbaru), CPPT SOAP Terintegrasi standar **HL7 FHIR R4 `Composition` (LOINC `11506-3` + 4 section SOAP + `attester` + endpoint `application/fhir+json`)**, akses Dokter & Perawat + **Verifikasi DPJP** (`preliminary` → `final`), Alergi CDS Contract | `perawat`, `dokter` | `02_clinical.md` |
| 6 | `Pharmacy` | E-Prescribing Dokter standar **HL7 FHIR R4 `MedicationRequest` / SATUSEHAT KFA** (status internal `send` → FHIR `active`, `intent: order`, `groupIdentifier`, pencarian obat kata kunci + Enter, dosis/rute SNOMED/frekuensi/durasi/aturan pakai/jumlah, endpoint `application/fhir+json`), Resep racikan, Alergi CDS, Telaah, Klarifikasi, Dispensing FEFO + **Double-Check High-Alert**, Stop Obat + PIN | `dokter` (resep/stop), `apoteker` (dispense) | `03_pharmacy.md` |
| 7 | `Procurement` | Pemotongan stok **FEFO** (`procurement.fn_deduct_stock_fefo` / `lockForUpdate`), kartu stok `stock_movements` | via `StockDeductionInterface` | `06_procurement.md` |
| 8 | `Billing` | Auto-billing dari event `MedicationDispensed`, Faktur tagihan, & Split Payment kasir | `kasir`, `admin` | `04_billing.md` |
| 9 | `Accounting` | Auto-COGS Journal (`Dr 5101 / Cr 1301`), Double-Entry + Deferred Balance Trigger, Neraca Saldo & Laba-Rugi per Cost Center | `akuntansi`, `admin` | `05_accounting.md`, `08_rls_dan_query_laporan.md` |
| 10 | `License` | Sistem Lisensi resmi **yankep.or.id** (Ed25519 signed key `YNKP-...`, terikat `tenant_code`, halaman aktivasi `/license/activate`) | `admin` (aktivasi), Semua (status) | `03_sistem_lisensi_yankep.md` |

## Backlog Fitur Berikutnya (Kandidat Perencanaan)
- `01_antrean_dan_kunjungan.md` — Pendaftaran kunjungan (IGD/RJ/RI) & antrean poliklinik oleh `admission` (terhubung ke `clinical.encounters` & `appointments`).
- `03_bridging_satusehat_dan_bpjs.md` — Async `TenantAwareJob` untuk sinkronisasi Patient/Organization/Location/Encounter ke SATUSEHAT & VClaim/Antrol BPJS.
