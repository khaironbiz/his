# 09 — Manajemen Praktisi (`practitioners`) & Penugasan Unit (`practitioner_roles`)

Dokumen ini menjelaskan implementasi manajemen tenaga kesehatan / PPA (**`master.practitioners`**) dan penugasan peran praktisi pada unit/layanan (**`master.practitioner_roles`**) yang patuh standar **HL7 FHIR R4 / SATUSEHAT Kemenkes**, siap bridging **BPJS VClaim/Antrol (Kode DPJP)**, mendukung **STR Seumur Hidup (UU Kesehatan No. 17/2023)**, serta menjaga isolasi **PostgreSQL 16 Multi-Tenant RLS**.

---

## 1. Skema Database & Invarian

- **Migrasi:** `2026_01_01_003100_enrich_practitioners_and_practitioner_roles_tables.php` (aditif di atas migrasi Phase 2).
- **`master.practitioners`** (Model `Practitioner`, `BaseTenantModel`, PostgreSQL RLS):
  - Kolom tambahan: `prefix_title`, `suffix_title`, `nik_encrypted` (`encrypted` cast), `nik_hash` (blind index HMAC-SHA256 per tenant), `gender`, `birth_date`, `phone`, `email`, `bpjs_dpjp_code`, `specialty_code`, `str_issued_at`, `str_valid_until`, `str_is_lifetime`, `sip_issued_at`, `sip_valid_until`, `employment_type` (`PractitionerEmploymentType`), `fhir_id`, `fhir_payload JSONB`.
  - **Partial Unique Indexes PostgreSQL (tenant-scoped):** `user_id`, `ihs_practitioner_id`, `bpjs_dpjp_code`, `str_number`, dan `nik_hash` (saat `IS NOT NULL`).
- **`master.practitioner_roles`** (Model `PractitionerRole`, `BaseTenantModel`, PostgreSQL RLS):
  - Kolom tambahan: `role_code` (`FhirPractitionerRoleCode`), `specialty_code`, `specialty_display`, `location_id` (non-Bed), `sip_number`, `sip_valid_until`, `is_primary`, `effective_from`, `effective_to`, `phone`, `email`, `notes`, `fhir_id`, `fhir_payload JSONB`.
  - **Unique Expression Index:** `uq_pr_tenant_assignment` pada `(tenant_id, practitioner_id, COALESCE(organization_id, ...), COALESCE(healthcare_service_id, ...), role_code)` mencegah duplikasi penugasan identik termasuk saat `organization_id`/`healthcare_service_id` bernilai `NULL`.
  - **Partial Unique Index:** `uq_pr_single_primary_per_practitioner` (`WHERE is_primary = true AND is_active = true`) menjamin maksimal 1 penugasan utama aktif per praktisi.

---

## 2. Aturan Bisnis & Guard Operasional

1. **No Hard Delete untuk Praktisi:** Praktisi hanya dapat dinonaktifkan (`is_active = false`), dan ditolak bila masih memiliki `master.schedules` aktif.
2. **Kredensial STR/SIP & Privasi NIK:**
   - Status kredensial dihitung otomatis (`PractitionerCredentialStatus`: `valid`, `expiring_soon` ≤90 hari, `expired`, `incomplete`) sebagai *soft warning* & KPI kritis.
   - `str_is_lifetime = true` otomatis mengosongkan `str_valid_until`.
   - NIK disimpan terenkripsi, di-mask (`3201••••••••0004`) pada UI & preview FHIR internal, dan tidak pernah ditulis dalam plaintext ke `audit.audit_events`.
3. **Tautan Akun IAM (`0..1`) & Batas Modul:** Satu akun `master.users` hanya dapat ditautkan ke maksimal satu `Practitioner` di tenant yang sama. Modul `Master` hanya membaca `User` tanpa memutasi tabel IAM.
4. **Atomic Primary Switch & Guard Jadwal (`PractitionerRoleService`):**
   - Seluruh mutasi penugasan mengunci `Practitioner` (`lockForUpdate()`) dalam `DB::transaction()`.
   - Menolak lokasi bertipe `Bed (bd)` dan lokasi nonaktif; otomatis menyelesaikan `organization_id` dari `HealthcareService` dan memvalidasi konsistensi keduanya.
   - Menolak deaktivasi atau penghapusan penugasan bila masih ada jadwal aktif (`detach` hanya diizinkan bila belum pernah memiliki riwayat jadwal).
   - Otomatis mempromosikan penugasan aktif berikutnya saat penugasan utama dinonaktifkan/dilepas.
5. **Anti-Stale FHIR Sync:** `SyncPractitionerRoleFhirOnMasterChanged` mendengarkan `PractitionerUpdated`, `OrganizationUpdated`, `HealthcareServiceUpdated`, dan `LocationUpdated` untuk menyegarkan `fhir_payload` seluruh `PractitionerRole` terdampak.

---

## 3. Antarmuka, Route & Delegasi

- **Admin RS (`role:admin`, `/admin/master/practitioners`):**
  - Indeks dengan 4 KPI cards (*Praktisi Aktif*, *STR/SIP Kritis*, *Belum Tertaut IAM*, *Belum Ada Unit*), filter multi-dimensi, dan drawer tambah praktisi.
  - Workspace Detail 4-Tab (`/admin/master/practitioners/{practitioner}`): **1. Profil & Kredensial + Tautan IAM**, **2. Penugasan Unit (`PractitionerRole`)**, **3. Jadwal Praktik Terkait**, **4. Integrasi & FHIR R4 JSON** (`application/fhir+json`).
- **Organization Manager (`role:org_manager`, `/org-manager/staff`):** `OrgManager\StaffController` didelegasikan ke `PractitionerRoleService` dengan cakupan subtree `OrganizationScopeInterface::CAPABILITY_STAFF`.

---

## 4. Verifikasi Otomatis

Teruji di `tests/Feature/PractitionerAndRoleManagementTest.php`:
- CRUD `Practitioner`, enkripsi NIK + deteksi duplikat via `nik_hash`, STR Seumur Hidup, status kredensial, dan tautan 0..1 akun IAM.
- CRUD `PractitionerRole`, atomic primary switch, auto-promosi fallback, penolakan lokasi `Bed`, hard-guard jadwal aktif, dan anti-stale FHIR sync.
- Otorisasi non-admin (`403`) dan isolasi Multi-Tenant RLS (Tenant A vs Tenant B).
