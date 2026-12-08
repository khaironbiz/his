# 10 — Manajemen Pengaturan RS (`master.tenant_settings`)

Dokumen ini menjelaskan implementasi manajemen konfigurasi operasional, keamanan, klinis, farmasi, billing/ERP, dan integrasi eksternal per tenant RS (**`master.tenant_settings`**) secara *schema-driven*, terenkripsi untuk kredensial rahasia, di-cache di Redis per tenant, dan terisolasi penuh oleh **PostgreSQL 16 Multi-Tenant RLS**.

---

## 1. Skema Database & Invarian

- **Migrasi:** `2026_01_01_003200_enrich_master_tenant_settings_table.php` (aditif di atas migrasi Phase 2).
- **`master.tenant_settings`** (Model `TenantSetting`, `BaseTenantModel`, `RecordProvenance`, PostgreSQL RLS):
  - Kolom: `id UUID PK`, `tenant_id FK -> master.tenants`, `key VARCHAR(120)`, `group VARCHAR(48)` (`hospital|ui|security|clinical|pharmacy|finance|integration|system`), `value JSONB`, `is_encrypted BOOLEAN`, `updated_by UUID FK -> master.users (nullable)`, `created_at`, `updated_at`.
  - **Constraints & Indeks:** `UNIQUE (tenant_id, key)` (`uq_tenant_settings_key`) dan `idx_tenant_settings_tenant_group` pada `(tenant_id, group)`.
  - **Envelope JSONB:** Parameter standar disimpan sebagai `{"v": <typed_value>}` dan parameter rahasia (`is_encrypted = true`) sebagai `{"ciphertext": "<Crypt::encryptString>"}`. Baris sistem `license.active` (dikelola `LicenseService`) ditandai `group = 'system'` tanpa mengubah format eksistingnya.

---

## 2. Arsitektur, Guard Keamanan & Konsumen Lintas-Modul

1. **Schema-Driven Registry (`TenantSettingRegistry`):**
   - Seluruh key yang dapat dikelola terdaftar eksplisit dengan tipe (`TenantSettingValueType`), grup (`TenantSettingGroup`), default, dan aturan validasi min/max (mis. `security.idle_timeout_minutes` `5..120`, `security.max_failed_attempts` `3..10`, `security.pin_min_length` `6..12`).
2. **Proteksi Key Sistem (`System-Locked Guard`):**
   - Prefix `license.*` dan `system.*` (termasuk `license.active`) diblokir mutlak dari mutasi atau reset baik di `UpdateTenantSettingGroupRequest` maupun di `TenantSettingService`.
3. **Enkripsi & Redaksi Secret:**
   - Key `is_secret` (SATUSEHAT `client_secret`, BPJS `secret_key`, `user_key_vclaim`, `user_key_antrol`) dienkripsi *at rest* dengan `Crypt::encryptString()`, tidak pernah dikirim dalam plaintext ke HTML/JSON response, dipertahankan utuh saat form disubmit kosong, hanya dihapus via flag eksplisit `clear_secrets[]`, serta disensor (`[REDACTED]`) pada `audit.audit_events`.
4. **Cross-Module Contract & Redis Caching:**
   - Modul lain membaca konfigurasi hanya melalui `App\Modules\Master\Contracts\TenantSettingsInterface` (singleton `TenantSettingService`) tanpa query Eloquent lintas-modul.
   - Cache Redis `his:tenant_settings:{tenant_id}` (TTL 1 jam) di-invalidate atomik pada `DB::afterCommit()`, disertai dispatch event `TenantSettingsUpdated`.
   - **Urutan Precedence:** `master.tenant_settings` → fallback legacy `master.tenants.settings` / atribut `master.tenants` → `config('his.*')` → default registry.
5. **Audit Trail & FHIR Provenance:**
   - Setiap update/reset dicatat di `audit.audit_events` (`master.tenant_settings.updated` / `master.tenant_settings.reset`) dengan diff ter-redaksi. Grup kritis (`security`, `integration`, `finance`, `pharmacy`) juga mencatat `RecordProvenance`.
6. **Konsumen Aktif:**
   - **UI Theme:** `Tenant::defaultTheme()` & `Tenant::allowsUserThemeToggle()` (`layouts/app.blade.php` & `auth/login.blade.php`).
   - **Keamanan 3FA IAM:** `EnforceIdleTimeout`, `AuthService` (lockout), dan `PinPolicyService` (`minLength`).

---

## 3. Antarmuka & Route (`role:admin`)

- **Routes (`/admin/master/settings`):**
  - `GET /admin/master/settings?group=<group>` (`admin.master.settings.index`)
  - `PUT /admin/master/settings/{group}` (`admin.master.settings.update-group`)
  - `POST /admin/master/settings/{group}/reset` (`admin.master.settings.reset-group`)
- **Navigasi:** Sidebar `admin` → *Terminologi & Sistem* → **Pengaturan RS** (`CFG`).
- **UI:** 4 KPI cards, navigasi vertikal 7 grup editable + 1 grup `Info Sistem & Lisensi` (read-only dengan tautan ke `/license/activate`), indikator *Kustom RS* vs *Default*, modal konfirmasi reset grup, dan panel riwayat audit terbaru.

---

## 4. Verifikasi Otomatis

Teruji di `tests/Feature/TenantSettingManagementTest.php`:
- View, update, reset grup, typed contract reads, integrasi `PinPolicyService`, audit trail, dan FHIR provenance.
- Enkripsi secret di DB, dekripsi on-demand via contract, redaksi di HTML & `audit.audit_events`, preserve saat input kosong, dan hapus via `clear_secrets[]`.
- Penolakan mutasi/reset grup `system` dan injeksi key `license.active`.
- Otorisasi non-admin (`403`), guardrail validasi keamanan, serta isolasi Multi-Tenant RLS dan Redis cache antara Tenant A dan Tenant B.
