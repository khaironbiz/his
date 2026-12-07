# AGENTS.md — Laravel HIS + RME + ERP Multi-Tenant

Panduan ringkas lintas AI coding agent untuk pengembangan proyek **Hospital Information System (HIS) + Rekam Medis Elektronik (RME) + ERP Akuntansi** ini. Selaras penuh dengan `.antigravityrules` dan dokumentasi modular di `docs/`.

---

## 1. Tech Stack & Struktur Proyek
- **Backend:** PHP 8.3+, Laravel 12, FrankenPHP, PostgreSQL 16 (**7 schema**, **103+ tabel**, Multi-Tenant RLS), Redis 7 (Session, Cache, Queue, Anti-Replay OTP, License State).
- **Frontend:** Blade + Tailwind CSS v4 (`@tailwindcss/vite`) + Alpine.js + inline SVG. Layout bersama di `resources/views/{layouts,components/ui}/`.
- **UI/UX:** *Neo-Medical Minimalism*, full-width responsive (`w-full`), Light/Dark dual-theme (anti-FOUC inline `<head>` script), warna semantik klinis (Rose=High-Alert/Alergi, Amber=Warn/Menunggu Verifikasi, Emerald=Verified, Sky/Cyan=Primary), `tabular-nums` untuk angka medis/uang.
- **Modular Monolith:**
  - `app/Shared/` — Shared Kernel (`BaseTenantModel`, `BaseGlobalModel`, `BelongsToTenant`, `RecordProvenance`, `TenantContext`, `SetTenantContext`, `TenantAwareJob`, `SchemaTable`, `RoleNavigationBuilder`, `LicenseService`, `EnsureValidLicense`).
  - `app/Modules/{Master,IAM,Patient,Clinical,Nursing,Diagnostics,Pharmacy,Billing,Accounting,Procurement,Audit}/` — 11 modul terisolasi.
  - Layout internal tiap modul: `Contracts/`, `Domain/{Enums,Events,DTOs}/`, `Http/{Controllers/<Role>,Requests,Resources}/`, `Listeners/`, `Models/`, `Repositories/`, `Resources/views/<role>/`, `Services/`, `Routes/{web,api}.php`.

---

## 2. Aturan Arsitektur & Batas Modul
- **No Cross-Module Eloquent Mutation:** Modul A **dilarang** melakukan `create`/`update`/`delete` langsung ke Eloquent Model milik Modul B. Gunakan `Contracts/` untuk pembacaan sinkron dan `Domain/Events/` + `Listeners/` untuk efek samping (auto-billing, jurnal COGS, notifikasi, provenance).
- **Thin Controllers, Fat Services:** Controller hanya validasi via `FormRequest`, kirim `readonly DTO` ke `Service`, lalu kembalikan `View`/`RedirectResponse` atau `JsonResponse`.
- **Role-Separated MVC:** Pisahkan Controller, View (`<module>::<role>.<view>`), dan nama route (`<role>.<module>.<action>`) berdasarkan role (`admin`, `admission`, `dokter`, `perawat`, `apoteker`, `kasir`, `akuntansi`).
- **Role Sidebar:** Semua navigasi sidebar dikelola terpusat di `App\Shared\Support\RoleNavigationBuilder`.

---

## 3. Database PostgreSQL 16, Multi-Tenancy & Keamanan
- **Explicit Schema Prefix (Wajib):** `search_path => 'public'` hanya untuk tabel sistem Laravel. Selalu pakai prefix eksplisit `master.`, `clinical.`, `pharmacy.`, `billing.`, `accounting.`, `procurement.`, `audit.` melalui `SchemaTable::name(...)`.
- **Validasi `Rule::unique()` / `Rule::exists()`:** Wajib oper **Model class** (mis. `Rule::unique(Organization::class, 'code')`), **jangan** string `'master.organizations'` (Laravel akan menganggap `master` sebagai nama DB connection).
- **Primary Key:** UUID (`HasUuids`).
- **Global vs Tenant Tables:**
  - 4 tabel global (`BaseGlobalModel`, tanpa RLS): `master.tenants`, `master.code_systems`, `master.terminology_concepts`, `master.permissions`.
  - 99+ tabel tenant (`BaseTenantModel` + `BelongsToTenant` + PostgreSQL `ENABLE`/`FORCE ROW LEVEL SECURITY` dengan `app.current_tenant_id`); wajib memiliki `tenant_id` dengan *composite unique* untuk nomor dokumen lokal dan *leading index* pada `tenant_id`.
- **Session Mode Only:** Koneksi PostgreSQL wajib **Session Mode** (direct endpoint / PgBouncer `pool_mode = session`), jangan Transaction Mode (`-pooler`) agar `set_config` dan PDO prepared statements di `DB::transaction()` tidak gagal.
- **Middleware Priority:** `SetTenantContext` wajib dieksekusi **sebelum** `StartSession`, `Authenticate`, dan `SubstituteBindings` (`bootstrap/app.php`), dan selalu reset konteks tenant di blok `finally` (termasuk di `TenantAwareJob`).
- **Auth 3-Faktor:** Login wajib `username` (per tenant) + hashed `PIN` + 6-digit **Google Authenticator TOTP** (RFC 6238, Redis anti-replay 60 detik, lockout setelah 5x gagal, idle timeout 20 menit).
- **Audit & ACID:** Skema `audit.*` bersifat *append-only* (`SELECT, INSERT` saja). Catat mutasi klinis via `RecordProvenance`. Bungkus alur FEFO (`procurement.fn_deduct_stock_fefo`), dispense (termasuk double-check high-alert), auto-billing, dan jurnal COGS dalam `DB::transaction()` (neraca dijaga deferred trigger `trg_validate_journal_lines_balance`).

---

## 4. Standar HL7 FHIR R4 & SATUSEHAT Kemenkes
- **Patient (`Patient`):** Kamus Data RME Kemenkes (KMK 1423/2022) + SATUSEHAT FHIR Patient, pendaftaran **eksklusif `role:admission`**.
- **Organization (`Organization`) & Location (`Location`):** Hierarki organisasi (`partOf`) dan lokasi fisik (`Gedung → Lantai → Ward → Kamar → Bed`, status operasional `U|O|H|C|K|I`), dikelola `role:admin`, disertai endpoint `application/fhir+json`.
- **Observation (`Observation`):** Tanda vital berkode **LOINC**, auto-flag kritis, deduplikasi 1 hasil terbaru per LOINC di workspace klinis.
- **CPPT SOAP (`Composition`):** Kode **LOINC `11506-3`** + 4 section SOAP (`61150-9`, `61149-1`, `51848-0`, `18776-5`), `attester` (`professional` + `legal`), status `preliminary` (Perawat/PPA) → `final` setelah **Verifikasi DPJP** (`role:dokter`), endpoint `application/fhir+json`.
- **Resep (`MedicationRequest`):** Status internal `send` (di-map `active` di FHIR), `intent: order`, `groupIdentifier`, KFA coding, rute SNOMED-CT (`FhirMedicationRoute`), satuan `v3-orderableDrugForm` (`FhirOrderableDrugForm`: `TAB`, `CAP`, `BTL`, dll.), Allergy CDS, endpoint `Bundle(collection)` `application/fhir+json` tanpa `total` (`bdl-1`).

---

## 5. Sistem Lisensi Resmi (`yankep.or.id`)
- Lisensi resmi diperoleh dari `https://yankep.or.id` dan diverifikasi ke `POST https://yankep.or.id/api/licences` (atau offline Ed25519 `YNKP-...`).
- State lisensi + kuota user aktif disimpan di Redis (`his:license:state:{tenant_id}`, **TTL 24 jam**), diperbarui tiap **1 jam** (`php artisan license:sync` → `RefreshTenantLicenseJob`) dan otomatis diperbarui saat pembuatan user baru.
- **Pemisahan Kredensial (`.env`):** `YANKEP_LICENSE_KEY` (lisensi) dan `YANKEP_API_KEY` (server-to-server `GET /api/license/current-users`, Zero-PII) **wajib terpisah**.
- Jika `valid_to` kedaluwarsa, login seluruh user otomatis diblokir; Admin RS tetap dapat memperbarui key via `POST /license/recover` dengan verifikasi 3-faktor Admin tanpa SSH.

---

## 6. Perintah Verifikasi & Aturan Wajib
- Selalu tulis **Pest Feature Tests** untuk setiap fitur baru yang memverifikasi **isolasi Multi-Tenant RLS** (Tenant A vs Tenant B), otorisasi role, dan **ACID rollback**.
- Sebelum menyelesaikan setiap perubahan, jalankan dan pastikan semuanya hijau:
```powershell
php artisan test
php vendor/bin/pint --test
npm.cmd run build
```
Untuk menjalankan migrasi ke database PostgreSQL aktif (Docker `his_dev_app`):
```powershell
docker exec his_dev_app php artisan migrate --force
```

### Documentation Sync (Wajib)
Setiap fitur baru atau perubahan skema/konfigurasi **wajib** memperbarui dokumen terkait di `docs/`:
- Indeks fitur: `docs/features/00_index_fitur.md`
- Arsitektur: `docs/architecture/00_overview_dan_stack.md` .. `05_ui_ux_design_system.md`
- Database: `docs/database/00_index_dan_konvensi.md` .. `08_rls_dan_query_laporan.md`
- Infrastruktur: `docs/infrastructure/00_topologi_dan_spec.md` .. `04_security_dan_monitoring.md`
- Fitur spesifik: `docs/features/02_master_lokasi_dan_bed.md`, `docs/features/03_sistem_lisensi_yankep.md`
- **Keamanan:** Jangan pernah commit kredensial `.env` atau menyertakan rahasia di kode/dokumentasi.
