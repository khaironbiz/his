# 08 — Manajemen Layanan Kesehatan (`healthcare_services`) & Pemetaan Lokasi (`healthcare_service_locations`)

Dokumen ini menjelaskan implementasi Fase 1 & 2 manajemen **`master.healthcare_services`** dan **`master.healthcare_service_locations`** yang patuh standar **HL7 FHIR R4 / SATUSEHAT**, siap bridging BPJS/Antrean, dan menjaga integritas operasional secara ACID.

---

## 1. Skema Database & Invarian

- **Migrasi:** `2026_01_01_003000_enrich_healthcare_services_and_locations_tables.php` (aditif di atas migrasi Phase 2 & FHIR).
- **`master.healthcare_services`** (Model `HealthcareService`, `BaseTenantModel`, PostgreSQL RLS):
  - Kolom tambahan: `queue_prefix` (`VARCHAR(12)`), `bpjs_poli_code` (`VARCHAR(16)`), `bpjs_subspesialis_code` (`VARCHAR(16)`), `not_available` (`JSONB`), `availability_exceptions` (`TEXT`).
  - Indeks: `(tenant_id, organization_id, is_active)`, `(tenant_id, category, is_active)`, `(tenant_id, bpjs_poli_code)`.
- **`master.healthcare_service_locations`** (Model `HealthcareServiceLocation`, `BaseTenantModel`, PostgreSQL RLS):
  - Kolom tambahan: `location_role` (Enum `HealthcareServiceLocationRole`: `primary_service|consultation|triage|ward|procedure|waiting|support`), `is_primary`, `is_active`, `sort_order`, `effective_from`, `effective_to`, `notes`.
  - **Partial Unique Index PostgreSQL:** `uq_hsl_single_primary_per_service` pada `(tenant_id, healthcare_service_id) WHERE is_primary = true AND is_active = true` — menjamin secara atomik maksimal 1 lokasi utama aktif per layanan.

---

## 2. Aturan Bisnis & Guard Operasional

1. **Blokir Lokasi `Bed (bd)` & Nonaktif:** Baik `HealthcareServiceService` maupun `HealthcareServiceLocationService` menolak pemetaan lokasi bertipe `FhirLocationPhysicalType::BD` atau `fhir_status !== 'active'`. Layanan dipetakan ke `Ward (wa)` / `Room (ro)` / `Area` / `Level` / `Building`.
2. **Diff-Based Sync & Atomic Primary Switch:**
   - Pengelolaan granular melalui `HealthcareServiceLocationService` (`attach`, `update`, `setPrimary`, `toggleActive`, `detach`) mengunci baris `HealthcareService` (`lockForUpdate()`) dalam `DB::transaction()`.
   - Lokasi aktif pertama otomatis menjadi `is_primary = true`; saat lokasi utama dilepas/dinonaktifkan, lokasi aktif berikutnya otomatis dipromosikan.
3. **Hard-Guard Jadwal Aktif:**
   - Menolak `detach` atau menonaktifkan `HealthcareServiceLocation` apabila masih ada `master.schedules` aktif milik `PractitionerRole` layanan tersebut yang menggunakan `location_id` terkait.
   - Menolak menonaktifkan `HealthcareService` selama masih ada `master.schedules` aktif terkait.
4. **Anti-Stale FHIR Payload Sync:**
   - `FhirHealthcareServicePayloadBuilder` memetakan `identifier[]` (SATUSEHAT + opsional `urn:oid:bpjs:poli`), `location[]` (hanya lokasi aktif efektif terurut `is_primary DESC, sort_order ASC`), multi-shift `availableTime[]`, `notAvailable[]`, dan `availabilityExceptions`.
   - Listener `SyncHealthcareServiceFhirOnMasterChanged` mendengarkan `LocationUpdated` dan `OrganizationUpdated` untuk memperbarui `fhir_payload` seluruh layanan terdampak secara otomatis.

---

## 3. Antarmuka & Route (`role:admin`)

- **Indeks (`/admin/master/healthcare-services`):** 4 KPI cards (termasuk *Belum Punya Lokasi Aktif*), filter kategori/organisasi/status/search (termasuk kode BPJS), badge lokasi utama + `+N lokasi`, dan drawer tambah/edit dengan picker lokasi non-bed searchable.
- **Detail Layanan 4-Tab (`/admin/master/healthcare-services/{healthcareService}`):**
  1. **Pemetaan Lokasi:** Tabel granular + aksi *Jadikan Utama*, *Edit*, *Toggle*, *Lepas* + drawer *Petakan Lokasi Baru* dengan filter Organisasi & Tipe Fisik (non-Bed).
  2. **Jam Operasional & Pengecualian:** Editor multi-shift `availableTime[]` + preset cepat (*Sen–Jum Pagi*, *2 Shift + Sabtu*, *24/7*), editor `notAvailable[]`, dan `availabilityExceptions` (`PUT /hours`).
  3. **Praktisi & Jadwal Terkait:** Daftar read-only `PractitionerRole` & `Schedule` terkait.
  4. **Integrasi & FHIR R4 JSON:** Preview payload + tautan endpoint `application/fhir+json`.
- **Reverse Lookup di Detail Lokasi (`/admin/master/locations/{location}`):** Menampilkan kartu *Layanan Kesehatan di Lokasi Ini* yang menaut balik ke tab lokasi masing-masing layanan.

---

## 4. Roadmap Fase 3 (Berikutnya)
- Menambahkan flag delegasi `can_manage_services` pada `master.organization_managers` untuk workspace `role:org_manager` dan memperluas `EncounterMasterLookupInterface` agar pendaftaran kunjungan (`Clinical`/`Admission`) terhubung langsung ke katalog layanan & lokasi utamanya.
