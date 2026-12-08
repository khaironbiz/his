# 01 — Schema `master` (24 Tabel: 6 Global + 18 Tenant-Scoped)

**External FKs:** None (schema fondasi yang direferensikan oleh seluruh schema lain).

## 1. Tabel Global (6 Tabel — Tanpa `tenant_id`, Extend `BaseGlobalModel`, Excluded from RLS)

| Tabel | Kolom Kunci, Constraint & Indeks | Fungsi |
| :--- | :--- | :--- |
| `master.tenants` | `id UUID PK`, `code`, `name`, `subdomain`, `db_status`, `timezone`, `satusehat_org_id`, `bpjs_ppk_code`, `settings JSONB`, `is_active` | Registrasi RS (tenant) |
| `master.code_systems` | `id UUID PK`, `code`, `uri`, `name` | Katalog standar global (ICD-10, ICD-11, ICD-9-CM, SNOMED CT, LOINC, KFA/ATC, UCUM) |
| `master.terminology_concepts` | `id UUID PK`, `code_system_id FK -> master.code_systems`, `code`, `display`, `definition`, `parent_code`, `attributes JSONB`; **Index:** `pg_trgm` GIN pada `display` | Kamus konsep terminologi global (*autocomplete*) |
| `master.permissions` | `id UUID PK`, `name` (`module.resource.action`) | Daftar hak akses granular sistem |
| `master.global_identities` | `id UUID PK`, `email` (`UNIQUE`), `full_name`, `ihs_practitioner_id` (`UNIQUE` nullable), `pin_hash`, `totp_secret_encrypted`, `totp_confirmed_at`, `recovery_codes_encrypted`, `failed_login_attempts`, `locked_until`, `last_login_at`, `is_active` | Identitas login tunggal lintas-RS (1 PIN + 1 Google Authenticator TOTP untuk dokter/staf yang berpraktik di beberapa RS) |
| `master.global_identity_tenants` | `id UUID PK`, `global_identity_id FK`, `tenant_id FK`, `user_id FK`, `is_active`; `UNIQUE (global_identity_id, tenant_id)`, `UNIQUE (user_id)` | Indeks keanggotaan Zero-PII (O(1)) untuk **Tenant Switcher** tanpa melemahkan RLS pada `master.users` |

## 2. Tabel Tenant-Scoped (18 Tabel — Wajib `tenant_id FK -> master.tenants`, Extend `BaseTenantModel`, RLS Active)

| Tabel | Kolom Kunci, Constraint & Indeks | Fungsi |
| :--- | :--- | :--- |
| `master.roles` | `id UUID PK`, `tenant_id`, `name`, `code` | Peran pengguna per RS (30–50+ role: Dokter, Perawat, Apoteker, Kasir, Akuntansi, Admin, dll.) |
| `master.role_permissions` | `id UUID PK`, `tenant_id`, `role_id FK -> master.roles`, `permission_id FK -> master.permissions` | Pemetaan peran ke permissions global |
| `master.users` | `id UUID PK`, `tenant_id`, `global_identity_id FK -> master.global_identities` (nullable), `email`, `username`, `pin_hash` (Argon2id/Bcrypt), `totp_secret_encrypted`, `totp_confirmed_at`, `recovery_codes_encrypted`, `failed_login_attempts`, `locked_until`; **`UNIQUE (tenant_id, email)`**, **`UNIQUE (tenant_id, username)`**, **`UNIQUE (tenant_id, global_identity_id)`** | Akun pengguna RS (Auth: Username + PIN + Google Authenticator TOTP; mendukung penautan ke `GlobalIdentity` lintas-RS) |
| `master.user_roles` | `id UUID PK`, `tenant_id`, `user_id FK -> master.users`, `role_id FK -> master.roles` | Penugasan multi-peran ke pengguna |
| `master.professions` | `id UUID PK`, `tenant_id`, `code` (`UNIQUE (tenant_id, code)`), `name`, `is_clinical`, `is_active`, `fhir_code`, `description`; **Index:** `idx_professions_tenant_active` `(tenant_id, is_active, is_clinical)` | Master profesi klinis (PPA: Dokter Umum/Spesialis, Perawat, Bidan, Apoteker, Nutrisionis, Fisioterapis, ATLM, Radiografer) & non-klinis dengan kode referensi FHIR/SISDMK |
| `master.organizations` | `id UUID PK`, `tenant_id`, `parent_id FK -> master.organizations`, `code`, `type_code` (`prov\|dept\|team\|govt\|ins\|edu\|other`), `name`, `alias`, `fhir_id`, `phone`, `email`, `website`, `address_line`, `province_code`..`postal_code`, `fhir_payload JSONB`, `is_active` | Hierarki organisasi / instalasi RS standar HL7 FHIR R4 Organization |
| `master.organization_managers` | `id UUID PK`, `tenant_id`, `organization_id FK -> master.organizations`, `user_id FK -> master.users`, `role_title` (`head_of_installation\|head_of_unit\|head_of_room\|deputy_manager\|unit_admin\|pic`), `custom_title`, `is_primary`, `can_manage_sub_orgs`, `can_manage_locations`, `can_manage_schedules`, `can_manage_staff`, `can_approve_pr`, `effective_from`, `effective_to`, `is_active`, `notes`, `assigned_by FK -> master.users`; **`UNIQUE (tenant_id, organization_id, user_id, role_title)`** | Penunjukan struktural Manager / PIC Organisasi + delegasi hak kelola scoped per subtree organisasi & sinkronisasi FHIR `Organization.contact[]` |
| `master.locations` | `id UUID PK`, `tenant_id`, `parent_id FK -> master.locations`, `organization_id FK`, `code`, `name`, `description`, `physical_type` (`si\|bu\|lvl\|wa\|ro\|bd\|area`), `mode` (`instance\|kind`), `fhir_status` (`active\|suspended\|inactive`), `operational_status` (`U\|O\|H\|C\|K\|I`), `status` (`available\|occupied\|cleaning\|maintenance`), `longitude`, `latitude`, `altitude`, `phone`, `email`, `fhir_id`, `fhir_payload JSONB` | Hierarki lokasi & bed management standar HL7 FHIR R4 Location |
| `master.healthcare_services` | `id UUID PK`, `tenant_id`, `organization_id FK`, `code`, `name`, `category` (`outpatient\|emergency\|inpatient\|icu\|ibs\|hemodialysis\|diagnostic\|pharmacy\|rehab`), `fhir_id`, `service_type_code`, `service_type_display`, `specialty_code` (SNOMED-CT), `specialty_display`, `comment`, `extra_details`, `phone`, `email`, `appointment_required`, `available_times JSONB`, `fhir_payload JSONB`, `is_active` | Poliklinik & layanan medis standar HL7 FHIR R4 / SATUSEHAT `HealthcareService` |
| `master.healthcare_service_locations` | `id UUID PK`, `tenant_id`, `healthcare_service_id FK`, `location_id FK` | Relasi layanan medis ke lokasi fisik |
| `master.practitioners` | `id UUID PK`, `tenant_id`, `user_id FK`, `profession_id FK`, `str_number`, `sip_number`, `ihs_practitioner_id`, `specialty` | Data tenaga kesehatan |
| `master.practitioner_roles` | `id UUID PK`, `tenant_id`, `practitioner_id FK`, `organization_id FK`, `healthcare_service_id FK` | Peran praktisi di unit/poliklinik + jadwal dasar |
| `master.schedules` | `id UUID PK`, `tenant_id`, `practitioner_role_id FK`, `location_id FK` | Jadwal praktik dokter & ketersediaan resource |
| `master.schedule_slots` | `id UUID PK`, `tenant_id`, `schedule_id FK`, `start_at`, `end_at`, `status` | Slot waktu janji temu (*appointment slots*) |
| `master.payers` | `id UUID PK`, `tenant_id`, `code`, `name`, `type` | Master penjamin (Umum/Pribadi, BPJS Kesehatan, Asuransi Swasta, Perusahaan) |
| `master.payer_plans` | `id UUID PK`, `tenant_id`, `payer_id FK -> master.payers`, `class_name`, `coverage_rules` | Kelas manfaat / skema pertanggungan penjamin |
| `master.document_sequences` | `id UUID PK`, `tenant_id`, `doc_type`, `year`, `month`, `prefix`, `last_number` | Generator nomor dokumen per tenant/tahun/bulan (RM, SEP, Resep, Invoice, Jurnal, PO) |
| `master.tenant_settings` | `id UUID PK`, `tenant_id`, `key`, `value JSONB` | Konfigurasi operasional RS (kop surat, kebijakan farmasi, parameter akuntansi default) |
