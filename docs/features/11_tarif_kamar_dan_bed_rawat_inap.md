# 11 — Perencanaan & Implementasi Tarif Kamar & Bed Rawat Inap

**Modul:** `Billing` (Master Tarif) + `Master` (Lokasi & Bed) + `Clinical` (Admisi RI)
**Role:** `admin` (CRUD Master Tarif & Penetapan Tarif Ruangan), `org_manager` (Ruangan & Bed Unit), `admission` (Pemilihan Bed RI dengan info tarif warisan)

---

## 1. Aturan Bisnis & Invarian Domain

1. **7 Kelas Rawat Inap Standar (`InpatientCareClass`):**
   - `kelas_3` — **Kelas 3**
   - `kelas_2` — **Kelas 2**
   - `kelas_1` — **Kelas 1**
   - `vip_b` — **VIP B**
   - `vip_a` — **VIP A**
   - `vvip` — **VVIP**
   - `president_suite` — **President Suite**
   Setiap kelas memiliki tarif akomodasi per malam yang berbeda dan dapat dikelola per tenant RS.
2. **Satu Tarif per Ruangan (`1 Room = 0..1 Tariff`):**
   - Hanya lokasi bertipe **Kamar / Ruangan (`physical_type = 'ro'`)** yang dapat memiliki `room_tariff_id` (kolom FK tunggal pada `master.locations`).
   - Ruangan non-rawat inap (mis. ruang poliklinik) tetap boleh `room_tariff_id = NULL`.
   - Lokasi non-ruangan (`si`, `bu`, `lvl`, `wa`, `area`) ditolak secara tegas jika diberikan `room_tariff_id`.
3. **Harga Bed Mengikuti Harga Ruangan (Automatic Inheritance):**
   - Lokasi bertipe **Tempat Tidur / Bed (`physical_type = 'bd'`)** **dilarang** memiliki tarif terpisah (`room_tariff_id` wajib `NULL`; pengisian eksplisit ditolak dengan `ValidationException`).
   - Harga efektif bed selalu diresolusi secara dinamis dari ruangan induknya (`parent` dengan `physical_type = 'ro'`) melalui `Location::effectiveRoomLocation()`, `Location::effectiveRoomTariffId()`, dan `LocationService::resolveEffectiveTariff()`.
   - Konsekuensi langsung:
     - Mengubah nominal tarif di Master Tarif Rawat Inap otomatis memperbarui harga seluruh kamar dan bed terkait.
     - Mengubah tarif sebuah kamar otomatis memperbarui harga seluruh bed di dalam kamar tersebut.
     - Memindahkan bed ke kamar lain otomatis membuat harga bed mengikuti tarif kamar barunya.

---

## 2. Skema Database (Multi-Tenant RLS)

**Migrasi:** `database/migrations/2026_01_01_003300_add_inpatient_room_tariff_fields.php`

- **`billing.tariffs`** (eksisting Phase 7, RLS aktif):
  - Ditambahkan `code VARCHAR(48) NULL` (`UNIQUE (tenant_id, code)` — `uq_tariffs_tenant_code`) dan `is_active BOOLEAN DEFAULT true` (`INDEX (tenant_id, care_class, is_active)` — `idx_tariffs_tenant_care_class`).
  - Kategori standar otomatis: `billing.tariff_categories.code = 'ACCOMMODATION'` (*Akomodasi Kamar Rawat Inap*).
  - Kolom `care_class` menyimpan nilai enum `InpatientCareClass` (`kelas_3`, `kelas_2`, `kelas_1`, `vip_b`, `vip_a`, `vvip`, `president_suite`).
- **`master.locations`** (eksisting Phase 2, RLS aktif):
  - Ditambahkan `room_tariff_id UUID NULL FK -> billing.tariffs(id) ON DELETE SET NULL` + indeks `idx_locations_tenant_room_tariff (tenant_id, room_tariff_id)`.

---

## 3. Arsitektur Lintas-Modul (Zero Cross-Module Eloquent Mutation)

- **Contract (`App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface`):**
  - `listActiveRoomTariffs(): Collection<int, InpatientRoomTariffDto>`
  - `findRoomTariff(string $tariffId): ?InpatientRoomTariffDto`
  - `findRoomTariffsByIds(array $tariffIds): array<string, InpatientRoomTariffDto>`
  - `assertValidRoomTariff(string $tariffId): InpatientRoomTariffDto`
- **Billing (`InpatientTariffService`):**
  - CRUD Master Tarif Kamar Rawat Inap, toggle aktif/nonaktif, *seed* 7 tarif default kelas RI, audit trail `billing.inpatient_tariff.*`.
- **Master (`LocationService` & `Location`):**
  - Validasi ketat: hanya `ro` yang boleh memiliki `room_tariff_id` aktif; `bd` dan non-`ro` ditolak.
  - `updateOperationalStatus()` tetap mempertahankan `room_tariff_id` kamar.
  - Halaman `admin.master.locations.{index,show}` & `org_manager.locations.index` menampilkan kolom **Kelas & Tarif Kamar** (langsung untuk `ro`, label *"Mengikuti ruang <kode>"* untuk `bd`) serta form pemilih tarif kondisional hanya saat `physical_type === 'ro'`.
- **Clinical (`Admission\EncounterController`):**
  - Dropdown pemilihan Bed RI (Admisi & Transfer Bed) serta kartu detail kunjungan menampilkan badge kelas perawatan dan tarif per malam yang diwarisi dari ruangan induk bed.

---

## 4. Routes & Navigasi

- **Admin Master Tarif Kamar RI (`middleware(['auth', 'role:admin'])`, prefix `/admin/billing/inpatient-tariffs`):**
  - `GET /` (`admin.billing.inpatient_tariffs.index`) — Ringkasan 7 kelas RI, filter kelas, tabel tarif, jumlah ruangan tertaut, drawer tambah/edit.
  - `POST /` (`admin.billing.inpatient_tariffs.store`) — Tambah tarif kamar baru.
  - `POST /seed-defaults` (`admin.billing.inpatient_tariffs.seed-defaults`) — Siapkan 7 tarif default kelas RI (idempoten).
  - `PUT /{tariff}` (`admin.billing.inpatient_tariffs.update`) — Ubah tarif/kelas/nominal.
  - `PATCH /{tariff}/toggle` (`admin.billing.inpatient_tariffs.toggle`) — Aktifkan/nonaktifkan tarif.
- **Sidebar (`RoleNavigationBuilder`):** Menu `Tarif Kamar RI` (`TARIF`) di grup *Master Organizations* pada role `admin`.
- **Seeder:** `Database\Seeders\InpatientTariffSeeder` (didaftarkan di `DatabaseSeeder`).

---

## 5. Rencana Pengembangan Lanjutan (Fase Berikutnya)

1. **Auto-Billing Akomodasi Harian Rawat Inap:** Scheduled job (`TenantAwareJob`) atau kalkulasi saat *discharge* / *transfer bed* yang membaca `effectiveRoomTariffId()` dari `clinical.encounter_locations` untuk otomatis membuat `billing.charge_items` per hari rawat (pro-rata perpindahan kelas/kamar).
2. **Override Tarif per Penjamin (`payer_plan_id`):** Dukungan tarif akomodasi khusus per plan asuransi/BPJS/korporasi di atas tarif dasar ruangan.
3. **Komponen Tarif Akomodasi (`billing.tariff_components`):** Pemecahan tarif kamar menjadi Jasa Sarana, Jasa Keperawatan, dan Gizi/BHP untuk distribusi akuntansi ERP.

---

## 6. Kriteria Verifikasi (Pest)

Teruji di `tests/Feature/InpatientRoomTariffTest.php`:
- Admin dapat membuat & mengelola tarif berbeda untuk seluruh 7 kelas (`Kelas 3`, `Kelas 2`, `Kelas 1`, `VIP B`, `VIP A`, `VVIP`, `President Suite`).
- Ruangan (`ro`) hanya memiliki 1 tarif; seluruh bed (`bd`) di dalamnya otomatis mewarisi harga ruangan tersebut saat tarif diubah nominalnya maupun saat kamar diganti kelas tarifnya.
- Penolakan validasi saat mencoba menetapkan tarif langsung pada `bd`, pada lokasi non-`ro` (`wa`), atau memakai tarif nonaktif.
- Status operasional kamar (`U/O/H`) tidak menghapus `room_tariff_id`.
- Layar Admisi RI menampilkan kelas & tarif warisan bed.
- Otorisasi RBAC (`403` untuk non-`admin`) serta isolasi Multi-Tenant RLS antar tenant RS.
