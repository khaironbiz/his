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
   - **UI Theme & Palet Warna (`UiColorPalette`):** `Tenant::defaultTheme()`, `Tenant::allowsUserThemeToggle()`, `Tenant::uiColorConfig()`, dan `Tenant::uiColorThemeCss()` melalui komponen `<x-ui.theme-palette>` di `layouts/app.blade.php` & `auth/login.blade.php`. Mendukung:
     - 6 preset aksen elegan (`neo_medical`, `royal_sapphire`, `teal_sanctuary`, `velvet_indigo`, `royal_amethyst`, `executive_slate`) + mode `custom` (`ui.custom_primary_color`, `ui.custom_accent_color`).
     - 6 preset latar belakang **Light Mode** (`clinical_slate`, `pure_pearl`, `warm_alabaster`, `ice_mist`, `mint_dew`, `lavender_fog`) + mode `custom` (`ui.light_bg_preset`, `ui.custom_light_bg_color`, variabel `--his-light-bg`).
     - 6 preset **Sidebar Navigasi** (`pure_white`, `soft_slate`, `warm_linen`, `ice_tint`, `deep_navy`, `midnight_teal`) + mode `custom` (`ui.sidebar_bg_preset`, `ui.custom_sidebar_bg_color`, variabel `--his-sidebar-bg` dengan auto-kontras `data-sidebar-tone="dark|light"` berdasarkan luminance WCAG).
     - 6 preset **Permukaan Card** (`pure_white`, `porcelain`, `warm_ivory`, `cool_frost`, `soft_mint`, `soft_pearl`) + mode `custom` (`ui.card_bg_preset`, `ui.custom_card_bg_color`, variabel `--his-card-bg` pada `<x-ui.card>` & kartu modul).
     - Seluruh override permukaan dibatasi khusus `html:not(.dark)` tanpa memengaruhi Dark Mode maupun warna semantik klinis Rose/Amber/Emerald.
   - **Keamanan 3FA IAM:** `EnforceIdleTimeout`, `AuthService` (lockout), dan `PinPolicyService` (`minLength`).

---

## 3. Antarmuka & Route (`role:admin`)

- **Routes (`/admin/master/settings`):**
  - `GET /admin/master/settings?group=<group>` (`admin.master.settings.index`)
  - `POST /admin/master/settings/license/activate` (`admin.master.settings.license.activate`) — Aktivasi/pembaruan License Key resmi `yankep.or.id` dari tab `Info Sistem & Lisensi`.
  - `PUT /admin/master/settings/{group}` (`admin.master.settings.update-group`)
  - `POST /admin/master/settings/{group}/reset` (`admin.master.settings.reset-group`)
- **Navigasi:** Sidebar `admin` → *Terminologi & Sistem* → **Pengaturan RS** (`CFG`, mencakup grup `Info Sistem & Lisensi`).
- **UI:** 4 KPI cards, navigasi vertikal 7 grup editable + 1 grup `Info Sistem & Lisensi` (status verifikasi Ed25519/online, kuota user, peringatan H-14, dan form aktivasi License Key `yankep.or.id` terintegrasi), **Visual Color Studio** pada grup *Tampilan & UI* (kartu preset elegan, color picker HEX kustom, dan pratinjau langsung *live preview* sebelum simpan), indikator *Kustom RS* vs *Default*, modal konfirmasi reset grup, dan panel riwayat audit terbaru.

---

## 4. Verifikasi Otomatis

Teruji di `tests/Feature/TenantSettingManagementTest.php`:
- View, update, reset grup, typed contract reads, integrasi `PinPolicyService`, audit trail, dan FHIR provenance.
- Enkripsi secret di DB, dekripsi on-demand via contract, redaksi di HTML & `audit.audit_events`, preserve saat input kosong, dan hapus via `clear_secrets[]`.
- Penolakan mutasi/reset grup `system` dan injeksi key `license.active`.
- Otorisasi non-admin (`403`), guardrail validasi keamanan, palet warna preset & kustom HEX (termasuk isolasi CSS per tenant dan reset ke `neo_medical`), serta isolasi Multi-Tenant RLS dan Redis cache antara Tenant A dan Tenant B.
