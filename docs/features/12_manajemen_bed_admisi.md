# 12 — Fitur Manajemen Bed Admisi (Inpatient Bed Board)

**Modul:** `Clinical` (UI & Orkestrasi Penempatan) + `Master` (Kontrak Hierarki Ward→Room→Bed & Transisi Status) + `Billing` (Tarif Kamar Warisan)  
**Role Eksklusif:** `admission`  
**Standar:** HL7 FHIR R4 (`Location`, `Encounter`, `Encounter.location[]`), HL7 v2-0116 (`U|O|H|C|K|I`), & SATUSEHAT Kemenkes

---

## 1. Tujuan & Cakupan
Menyediakan papan okupasi (*Bed Board*) interaktif dan flow transfer berjenjang bagi petugas `admission` untuk:
1. Melihat tata letak **Ward (`wa`) → Ruangan (`ro`) → Bed (`bd`)** beserta jenis encounter Ward (`RJ` | `RI` | `IGD`), kelas perawatan, tarif kamar per malam (warisan `InpatientRoomTariffReaderInterface`), KPI okupasi, **BOR real-time (%)**, dan badge **`FULL`** pada ruangan/ward yang penuh.
2. Memfilter papan bed berdasarkan **Jenis Encounter Ward**, **Ward**, **Status Operasional (`U/O/H/C/K/I`)**, **Kelas Kamar**, dan pencarian cepat.
3. Memasukkan pasien yang **sudah memiliki Encounter aktif** ke bed kosong (`operational_status = 'U'`) secara atomik (**ACID + row-level lock**) dengan **penegakan ketat kesesuaian jenis encounter** (pasien hanya dapat ditempatkan di Ward dengan `encounter_class` yang sama).
4. Memindahkan lokasi/bed di halaman detail kunjungan melalui flow berjenjang **Ward → Ruangan → Bed** yang terfilter sesuai kelas encounter pasien dan menandai **`FULL`** pada ruangan maupun ward yang sudah penuh.
5. Menandai bed berstatus **Pembersihan (`Housekeeping / H`)** menjadi **Tersedia (`Unoccupied / U`)** langsung dari papan bed.

---

## 2. Arsitektur Lintas-Modul (Zero Cross-Module Eloquent Mutation)
- **`Master\Contracts\BedBoardLookupInterface`** (`BedBoardLookupService`): menyediakan daftar Ward aktif dan hierarki `Ward → Room → Bed` (termasuk bed langsung di bawah Ward).
- **`Master\Contracts\BedStatusTransitionInterface`** (`BedStatusTransitionService`): menangani transisi `H → U` secara atomik dengan `lockForUpdate()` melalui `LocationService::updateOperationalStatus()` + audit `master.location.status_updated`.
- **`Billing\Contracts\InpatientRoomTariffReaderInterface`**: menampilkan kelas perawatan & tarif per malam pada setiap kartu ruangan dan modal penempatan bed.
- **`Clinical\Services\BedManagementService`**:
  - Menyusun struktur *Bed Board*, KPI/BOR, dan daftar kandidat encounter aktif.
  - Menangani 3 skenario penempatan pasien ke bed kosong (`U`) di dalam `DB::transaction()` + `lockAndAssertBedAvailable()`:
    1. **Encounter `IGD` / `RJ` / `PENUNJANG` aktif (Eskalasi Rawat Inap):** Menyelesaikan encounter asal (`status = 'finished'`, `discharge_disposition = 'admitted_inpatient'`) dan otomatis membuat **Encounter `RI` baru** (`ENC-RI-YYYYMMDD-xxxx`) pada bed terpilih dengan DPJP/SEP yang dikonfirmasi.
    2. **Encounter `RI` aktif di bed lain (Transfer Bed):** Delegasi ke `EncounterAdmissionService::transferLocation()` sehingga bed lama otomatis menjadi `H` (*Housekeeping*) dan bed baru menjadi `O` (*Occupied*).
    3. **Encounter `RI` berstatus `planned` / belum memiliki bed aktif:** Mengaktifkan encounter RI dan menempatkannya pada bed terpilih (`U → O`).
  - Menyertakan *soft warning* kompatibilitas jenis kelamin apabila kamar multi-bed sedang ditempati pasien dengan gender berbeda.

---

## 3. Routes & Navigasi (`middleware(['auth', 'role:admission'])`)
- `GET /admission/clinical/beds` (`admission.clinical.beds.index`) — Papan Manajemen Bed & filter Ward/Status/Kelas/Pencarian.
- `POST /admission/clinical/beds/{bed}/assign` (`admission.clinical.beds.assign`) — Penempatan / eskalasi / transfer encounter aktif ke bed kosong (`U`).
- `PATCH /admission/clinical/beds/{bed}/mark-ready` (`admission.clinical.beds.mark-ready`) — Menandai bed `Housekeeping (H)` menjadi `Unoccupied (U)`.
- **Sidebar (`RoleNavigationBuilder`):** Menu **Manajemen Bed** (badge `BED`) di grup *Admisi & Pendaftaran* pada role `admission`.

---

## 4. Kriteria Verifikasi (Pest)
Teruji di `tests/Feature/AdmissionBedManagementTest.php`:
- Admisi dapat melihat ruangan beserta bed-nya dan memfilter berdasarkan `ward_id` beserta info tarif kamar warisan.
- Eskalasi encounter `IGD` aktif ke bed kosong (`U`) menutup encounter asal (`finished`, `admitted_inpatient`), membentuk encounter `RI` baru, dan mengubah bed `U → O` secara atomik.
- Transfer encounter `RI` aktif dari Papan Bed mengubah bed lama `O → H` dan bed baru `U → O`.
- Admisi dapat menandai bed `H → U` dan sistem menolak bed non-`H`.
- Penolakan validasi untuk bed tidak tersedia (`O`/`H`/`C`/`K`/`I`), encounter terminal (`finished`/`cancelled`), serta penempatan pasien lintas jenis encounter Ward (`RJ` / `RI` / `IGD`).
- Hierarki transfer berjenjang `Ward → Ruangan → Bed` memfilter Ward sesuai jenis encounter pasien dan menandai `is_full` pada ruangan dan ward yang seluruh bed-nya terisi.
- Otorisasi RBAC (`403` untuk non-`admission`) serta isolasi Multi-Tenant RLS antar tenant RS.
