# 02 — Fitur Manajemen Lokasi & Bed (HL7 FHIR R4 Location)

**Modul:** `Master` | **Role Eksklusif:** `admin` | **Standar:** HL7 FHIR R4 `Location` & SATUSEHAT Location Profile

## 1. Tujuan & Cakupan
Memungkinkan Admin RS mengelola seluruh hierarki fisik lokasi rumah sakit di dalam sebuah organisasi (`managingOrganization`) secara terstruktur:
`Site (si)` → `Gedung (bu)` → `Lantai (lvl)` → `Ward / Bangsal (wa)` → `Kamar / Poli (ro)` → `Bed / Tempat Tidur (bd)`.

## 2. Pemetaan Skema `master.locations` (HL7 FHIR R4)
**External FKs:** `tenant_id -> master.tenants(id)`, `organization_id -> master.organizations(id)` (`managingOrganization`), `parent_id -> master.locations(id)` (`partOf`).

| Kolom | Tipe | Pemetaan HL7 FHIR R4 / SATUSEHAT |
| :--- | :--- | :--- |
| `code` | `VARCHAR(48)` | `identifier[].value` (`UNIQUE (tenant_id, code)`) |
| `name` | `VARCHAR(180)` | `Location.name` |
| `description` | `TEXT NULL` | `Location.description` |
| `fhir_status` | `VARCHAR(24)` | `Location.status` (`active\|suspended\|inactive`) |
| `operational_status` | `VARCHAR(16) NULL` | `Location.operationalStatus` (HL7 v2-0116: `U` Unoccupied, `O` Occupied, `H` Housekeeping, `C` Closed, `K` Contaminated, `I` Isolated) |
| `status` | `VARCHAR(24)` | Status cepat RS (`available\|occupied\|cleaning\|maintenance`) — sinkron otomatis dengan `operational_status` |
| `mode` | `VARCHAR(24)` | `Location.mode` (`instance\|kind`) |
| `physical_type` | `VARCHAR(32)` | `Location.physicalType` (`si\|bu\|lvl\|wa\|ro\|bd\|area`) |
| `encounter_class` | `VARCHAR(24) NULL` | Klasifikasi tunggal jenis encounter khusus `physical_type = 'wa'` (`RJ` Rawat Jalan, `RI` Rawat Inap, `IGD` Emergency); ruangan (`ro`) & bed (`bd`) mewarisi otomatis dari Ward induknya (`effectiveEncounterClass()`) |
| `longitude`, `latitude`, `altitude` | `NUMERIC NULL` | `Location.position` |
| `phone`, `email` | `VARCHAR NULL` | `Location.telecom` |
| `organization_id` | `UUID NULL FK` | `Location.managingOrganization` (`Organization/{fhir_id\|id}`) |
| `parent_id` | `UUID NULL FK` | `Location.partOf` (`Location/{fhir_id\|id}`) |
| `room_tariff_id` | `UUID NULL FK` | Tautan 1 tarif kamar rawat inap (`billing.tariffs`) khusus untuk `physical_type = 'ro'`; lokasi `bd` mewarisi otomatis dari ruangan induk (`docs/features/11_tarif_kamar_dan_bed_rawat_inap.md`) |
| `fhir_id` | `VARCHAR(64) NULL` | `Location.id` (SATUSEHAT Location ID) |
| `fhir_payload` | `JSONB NULL` | Resource JSON HL7 FHIR R4 `Location` lengkap |

## 3. Routes & Otorisasi (`middleware(['auth', 'role:admin'])`)
- `GET /admin/master/locations` (`admin.master.locations.index`) — Daftar hierarki lokasi dengan filter tipe (`bu`, `lvl`, `wa`, `ro`, `bd`), organisasi, jumlah child, serta tombol **Detail** dan **Edit**.
- `GET /admin/master/locations/{location}` (`admin.master.locations.show`) — Halaman detail lokasi lengkap dengan breadcrumb hierarki (`partOf`), daftar child location (termasuk nested child), ubah status operasional langsung, tambah sub-lokasi, dan edit lokasi maupun child location.
- `POST /admin/master/locations` (`admin.master.locations.store`) — Tambah lokasi baru + generate `fhir_payload` + audit `master.location.created`. Mendukung `return_to` kembali ke halaman detail.
- `PUT /admin/master/locations/{location}` (`admin.master.locations.update`) — Edit lokasi + proteksi anti-siklus `parent_id` + regenerasi `fhir_payload` + audit `master.location.updated`. Mendukung `return_to` kembali ke halaman detail.
- `PATCH /admin/master/locations/{location}/status` (`admin.master.locations.update-status`) — Ubah status operasional bed/kamar (`U/O/H/C/K/I`) + update `fhir_payload` + audit `master.location.status_updated`. Mendukung `return_to` kembali ke halaman detail.
- `GET /admin/master/locations/{location}/fhir` (`admin.master.locations.fhir`) — Endpoint JSON `application/fhir+json`.

## 4. Kriteria Verifikasi (Pest)
- Admin dapat membuat rantai lengkap **Gedung → Lantai → Ward → Kamar → Bed** terhubung ke `Organization` dan memverifikasi `partOf`, `managingOrganization`, `physicalType`, serta `position` di `fhir_payload`.
- Admin dapat memperbarui `operational_status` Bed (`U` → `O` → `H`) dan status lokal ikut tersinkronisasi.
- Role non-`admin` (`admission`, `dokter`, `perawat`, `apoteker`, `kasir`) ditolak `403 Forbidden`.
- Isolasi multi-tenant: lokasi Tenant A tidak terlihat dan tidak bisa dijadikan `parent_id` oleh Tenant B.
