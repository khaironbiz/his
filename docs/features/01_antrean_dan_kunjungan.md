# 01 — Fitur Manajemen Kunjungan (Encounter), Antrean & Booking Slot (HL7 FHIR R4)

**Modul:** `Clinical` (+ Kontrak/Listener `Master` & `Patient`) | **Role:** `admission` (eksklusif pendaftaran/booking/transfer), `perawat` & `dokter` (antrean layanan aktif) | **Standar:** HL7 FHIR R4 `Encounter` & `Appointment` + Profil SATUSEHAT Kemenkes RI

## 1. Tujuan & Cakupan
- **Booking Jadwal & Slot Poliklinik (`clinical.appointments` + `master.schedule_slots`):** Pemesanan slot praktik (`free` → `busy` dengan `lockForUpdate()`), penomoran antrean poli otomatis (`queue_number`), pembatalan yang mengembalikan slot ke `free`, dan **Check-In** yang otomatis membuat `Encounter` Rawat Jalan (`appointment_id` terhubung).
- **Manajemen Kunjungan (`clinical.encounters`):** Pendaftaran kunjungan **RJ (`AMB`)**, **IGD (`EMER`)**, **RI (`IMP`)**, dan **Penunjang (`AMB`)**, penentuan DPJP (`ATND`), pemilihan lokasi/bed, transfer lokasi/bed, ganti DPJP, dan transisi status HL7 FHIR R4 lengkap dengan `statusHistory` serta endpoint `application/fhir+json` (zero `null` fields).
- **Alur Klinis per Layanan (`care_stage`):**
  - **Rawat Jalan (`RJ`):** `waiting_nurse` (`arrived`) → `nurse_assessment` (Perawat TTV/pengkajian awal, `in-progress`, otomatis menambah partisipan `SPRF`) → `waiting_doctor` (Perawat mengarahkan ke dokter, `in-progress`) → `doctor_exam` (Dokter CPPT/Resep, `in-progress`) → `completed` (`finished`).
  - **IGD (`IGD`):** `waiting_triage` (`arrived`) → `triage` (Triase IGD, FHIR `triaged`) → `doctor_exam` (`in-progress`) → `completed` (`finished`). Status `triaged` dibatasi khusus kelas `IGD`.
  - **Rawat Inap (`RI`):** Wajib memilih bed fisik (`bd`) berstatus `U` (*Unoccupied*) dengan `FOR UPDATE`. Okupasi otomatis `U` → `O`, transfer bed `O` → `H` (*Housekeeping*) & `U` → `O`, discharge `O` → `H`. Mencegah 2 RI aktif bersamaan untuk pasien yang sama.
- **Antrean Kunjungan Aktif (`dokter` & `perawat`):** Menggantikan pola `$demoEncounterId` tunggal pada `RoleNavigationBuilder`.

## 2. Pemetaan Skema Tambahan
- `clinical.encounters`: `appointment_id`, `service_provider_id`, `payer_id`, `sep_number`, `priority_code`, `care_stage`, `admission_source`, `discharge_disposition`, `reason_text`, `queue_number`, `status_history JSONB`, `cancel_reason`, `registered_by`, `fhir_id`, `fhir_payload JSONB`.
- `clinical.appointments`: `practitioner_id`, `location_id`, `payer_id`, `reason_text`, `cancel_reason`, `booked_by`.
- `clinical.encounter_locations`: `status` (`planned|active|reserved|completed`).

## 3. Routes & Otorisasi
- **Eksklusif `role:admission`:**
  - `GET/POST /admission/clinical/encounters` (`admission.clinical.encounters.{index,store}`)
  - `GET /admission/clinical/encounters/{encounter}` (`admission.clinical.encounters.show`)
  - `PATCH /admission/clinical/encounters/{encounter}/status` (`admission.clinical.encounters.update-status`)
  - `POST /admission/clinical/encounters/{encounter}/transfer-location` (`admission.clinical.encounters.transfer-location`)
  - `PATCH /admission/clinical/encounters/{encounter}/dpjp` (`admission.clinical.encounters.update-dpjp`)
  - `GET/POST /admission/clinical/appointments` (`admission.clinical.appointments.{index,store}`)
  - `POST /admission/clinical/appointments/{appointment}/check-in` (`admission.clinical.appointments.check-in`)
  - `PATCH /admission/clinical/appointments/{appointment}/cancel` (`admission.clinical.appointments.cancel`)
- **FHIR JSON (`role:admission,dokter,perawat,admin`):** `GET /clinical/encounters/{encounter}/fhir` (`clinical.encounters.fhir`)
- **Antrean Perawat & Dokter:** `GET /perawat/clinical/encounters`, `PATCH /perawat/clinical/encounters/{encounter}/stage`, `GET /dokter/clinical/encounters`, `PATCH /dokter/clinical/encounters/{encounter}/stage`.

## 4. Manajemen Jadwal Praktik & Slot oleh Admin (`Master` — HL7 FHIR R4 `Schedule` & `Slot`)
- **CRUD Jadwal Praktik (`master.schedules`):** Dokter (`Practitioner`), Poliklinik (`Location`), hari praktik (`1..7`), jam mulai–selesai (dengan proteksi anti-overlap), kuota, dan `slot_duration_minutes`.
- **Auto-Generate Slot Harian/Mingguan (`master.schedule_slots`):** Generate idempoten (maks. 60 hari, `UNIQUE (tenant_id, schedule_id, start_at)`) otomatis melewati slot eksisting.
- **Blokir Slot & Cuti Dokter:** Toggle blokir tunggal (`free` ↔ `blocked` / FHIR `busy-unavailable`) serta blokir massal rentang tanggal cuti dokter (`block-leave`) dengan proteksi agar slot `busy` (sudah dipesan pasien) tetap aman.
- **Routes (`middleware(['auth', 'role:admin'])`):**
  - `GET/POST /admin/master/schedules`, `PUT /admin/master/schedules/{schedule}`, `PATCH /admin/master/schedules/{schedule}/toggle`
  - `POST /admin/master/schedules/generate-slots`, `POST /admin/master/schedules/block-leave`
  - `PATCH /admin/master/slots/{slot}/toggle-block`
  - `GET /admin/master/schedules/{schedule}/fhir` & `GET /admin/master/slots/{slot}/fhir` (`application/fhir+json`)

## 5. Verifikasi (Pest)
- `tests/Feature/AdmissionEncounterManagementTest.php` & `tests/Feature/ScheduleAndSlotManagementTest.php` memverifikasi CRUD jadwal anti-overlap, auto-generate slot idempoten, blokir tunggal & cuti dokter, booking slot, check-in, alur RJ (Perawat → Dokter) vs IGD (Triase → Dokter), okupasi/transfer/discharge bed RI, payload `application/fhir+json`, otorisasi role (`403`), dan isolasi multi-tenant.
