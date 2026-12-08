# 07 — Manajemen Manager Organisasi & Delegasi Hak Kelola (Scoped Access)

Dokumen ini menjelaskan implementasi fitur **Manajemen Manager / Penanggung Jawab Organisasi** yang menggabungkan pencatatan struktural (HL7 FHIR R4 `Organization.contact[]`) serta delegasi hak kelola berbasis hierarki subtree organisasi (`role:org_manager`).

---

## 1. Skema Database (`master.organization_managers`)

- **Model:** `App\Modules\Master\Models\OrganizationManager` (`BaseTenantModel`, UUID PK, Multi-Tenant PostgreSQL RLS `ENABLE`/`FORCE ROW LEVEL SECURITY`).
- **Kolom Utama:**
  - `organization_id` (`UUID FK -> master.organizations`, `cascadeOnDelete`)
  - `user_id` (`UUID FK -> master.users`, `cascadeOnDelete`)
  - `role_title` (`head_of_installation|head_of_unit|head_of_room|deputy_manager|unit_admin|pic`) — enum `OrganizationManagerRole`
  - `custom_title` (`VARCHAR(120) NULL`) — label jabatan kustom (mis. *Kepala Instalasi Rawat Jalan*)
  - `is_primary` (`BOOLEAN`) — hanya 1 penanggung jawab utama aktif per organisasi (dijaga atomik di `OrganizationManagerService`)
  - Flag delegasi (`BOOLEAN`): `can_manage_sub_orgs`, `can_manage_locations`, `can_manage_schedules`, `can_manage_staff`, `can_approve_pr`
  - Periode berlaku: `effective_from` (`DATE NULL`), `effective_to` (`DATE NULL`), `is_active` (`BOOLEAN`), `notes`, `assigned_by`
- **Constraint & Indeks:**
  - `UNIQUE (tenant_id, organization_id, user_id, role_title)`
  - `INDEX (tenant_id, organization_id, is_active)` dan `INDEX (tenant_id, user_id, is_active)`

---

## 2. Integrasi HL7 FHIR R4 (`Organization.contact[]`)

- `FhirOrganizationPayloadBuilder::build()` memetakan seluruh `OrganizationManager` yang sedang aktif & dalam periode berlaku (`currentlyEffective()`) ke properti `contact[]` pada `Organization.fhir_payload`:
  - `purpose.coding` (`http://terminology.hl7.org/CodeSystem/contactentity-type`: `ADMIN` / `PATINF`) + `purpose.text` (jabatan struktural)
  - `name.text` (nama user)
  - `telecom[]` (`email` kerja user)
- Setiap kali penugasan manager ditambah, diubah, di-toggle, atau dicabut melalui `OrganizationManagerService`, `OrganizationService::syncFhirPayload()` otomatis memperbarui `fhir_payload` organisasi.

---

## 3. Arsitektur Lintas Modul & Sinkronisasi Peran IAM

- **Kontrak Lintas Modul:** `App\Modules\Master\Contracts\OrganizationScopeInterface` (diimplementasikan oleh `OrganizationScopeService`):
  - `managedOrganizationIds(string $userId, ?string $capability = null): array` — melakukan ekspansi BFS dari organisasi yang ditunjuk langsung ke seluruh sub-organisasi turunannya (`parent_id`), dengan filter `is_active = true`, periode `effective_from <= today <= effective_to`, serta flag kapabilitas opsional.
  - `canManageOrganization(string $userId, string $organizationId, ?string $capability = null): bool`
- **Event-Driven Role Sync (No Cross-Module Eloquent Mutation):**
  - `OrganizationManagerService` memancarkan `OrganizationManagerAssigned` / `OrganizationManagerRevoked`.
  - Listener IAM `SyncOrgManagerRoleOnOrganizationManagerChanged` otomatis memberikan role `org_manager` (`Manager Organisasi`) ketika user memiliki minimal 1 penugasan aktif efektif, dan mencabutnya saat tidak ada lagi penugasan aktif.

---

## 4. Antarmuka & Route

### A. Admin RS (`role:admin`)
- Detail Organisasi (`GET /admin/master/organizations/{organization}`): tabel Manager & Penanggung Jawab Organisasi + drawer Tunjuk/Edit Manager (dengan pencarian async staf/user minimal 3 karakter melalui `GET /admin/master/organizations/{organization}/managers/search-users`), toggle aktif, dan cabut penugasan (`POST/PUT/PATCH/DELETE /admin/master/organizations/{organization}/managers`).
- Daftar Organisasi (`GET /admin/master/organizations`): kolom ringkasan Manager / PIC utama + jumlah manager aktif.

### B. Workspace Manager Organisasi (`role:org_manager`, grup *Unit & Operasional* dan *SDM & Pengadaan* di `RoleNavigationBuilder`)
Seluruh aksi divalidasi ketat dengan `OrganizationScopeInterface` (mengembalikan `403 Forbidden` jika target di luar subtree organisasi kelolaan atau flag delegasi tidak aktif):
- **Organisasi & Sub-Unit:** `/org-manager/organizations` (`can_manage_sub_orgs`)
- **Lokasi & Bed Unit:** `/org-manager/locations` (`can_manage_locations`)
- **Jadwal & Slot Unit:** `/org-manager/schedules` & `/org-manager/slots` (`can_manage_schedules`)
- **Staf & Praktisi Unit (`PractitionerRole`):** `/org-manager/staff` (`can_manage_staff`)
- **Approval PR Pengadaan Unit:** `/org-manager/procurement/requisitions` (`can_approve_pr`, di modul `Procurement` via `OrganizationScopeInterface`)
