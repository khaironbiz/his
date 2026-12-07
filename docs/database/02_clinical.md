# 02 — Schema `clinical` (26 Tabel — Tenant-Scoped, RLS Active)

**External FKs:** `tenant_id -> master.tenants(id)` (semua 26 tabel); `master.{terminology_concepts,practitioners,professions,users,locations,healthcare_services,schedule_slots,payers}`.

## Skema Ringkas (26 Tabel — semua punya `id UUID PK`, `tenant_id`)

| Tabel | Kolom Kunci & Constraint | Fungsi |
| :--- | :--- | :--- |
| `clinical.patients` | `mrn`, `user_id` (nullable FK `master.users`), `full_name`, `mother_name`, `gender`, `birth_place`, `birth_date`, `nik_encrypted`/`nik_hash`, `mother_nik_encrypted`/`mother_nik_hash`, `religion_code`, `marital_status_code`, `education_code`, `occupation_code`, `ethnicity`, `language_code`, `citizenship`, `ktp_*` & `domicile_*` (Kemendagri), `mobile_phone`, `home_phone`, `email`, `is_newborn`, `multiple_birth_order`, `is_unknown_identity`, `is_deceased`, `ihs_patient_id`, `fhir_payload JSONB`; **`UNIQUE (tenant_id, mrn)`** | Identitas pasien (Kamus Data RME Kemenkes KMK 1423/2022 + FHIR SATUSEHAT) |
| `clinical.patient_identifiers` | `patient_id FK`, `system`, `value` | Multi-ID (NIK, BPJS, Paspor, RM lama) |
| `clinical.patient_contacts` | `patient_id FK`, `relationship`, `name`, `phone` | Kontak darurat & penanggung jawab |
| `clinical.appointments` | `patient_id FK`, `schedule_slot_id FK -> master.schedule_slots`, `practitioner_id`, `location_id`, `payer_id`, `queue_number`, `status` (`booked\|arrived\|fulfilled\|cancelled\|noshow`), `reason_text`, `cancel_reason`, `booked_by`, `scheduled_at` | Reservasi antrean & booking slot poli (FHIR Appointment / Antrol BPJS) |
| `clinical.encounters` | `patient_id FK`, `appointment_id FK`, `encounter_number`, `class` (`RJ\|IGD\|RI\|PENUNJANG`), `status` (FHIR R4), `priority_code`, `care_stage`, `admission_source`, `discharge_disposition`, `reason_text`, `queue_number`, `status_history JSONB`, `cancel_reason`, `dpjp_practitioner_id FK`, `location_id FK`, `service_provider_id`, `payer_id`, `sep_number`, `registered_by`, `fhir_id`, `fhir_payload JSONB`; **`UNIQUE (tenant_id, encounter_number)`** | Kunjungan klinis standar HL7 FHIR R4 / SATUSEHAT |
| `clinical.encounter_participants` | `encounter_id FK`, `practitioner_id FK`, `role` (`dpjp\|consultant\|primary_nurse`) | Tim klinis (DPJP `ATND`, konsulen `CON`, perawat PJ `SPRF`) |
| `clinical.encounter_locations` | `encounter_id FK`, `location_id FK`, `status` (`planned\|active\|reserved\|completed`), `started_at`, `ended_at` | Transfer kamar/bed & riwayat lokasi FHIR |
| `clinical.triage_assessments` | `encounter_id FK`, `scale` (ESI/ATS), `chief_complaint`, `gcs`, `pain_score` | Asesmen triase IGD |
| `clinical.observations` | `encounter_id FK`, `patient_id FK`, `loinc_code`, `effective_at`, `value_*`; **PARTITIONED RANGE (`effective_at`)** | Tanda vital, antropometri, observasi |
| `clinical.allergy_intolerances` | `patient_id FK`, `substance_code`, `criticality`, `reaction`, `clinical_status` | Alergi obat/makanan/lingkungan (**CDS**) |
| `clinical.conditions` | `encounter_id FK`, `patient_id FK`, `code` (ICD-10/11, SNOMED), `type` (`admission\|working\|primary\|secondary\|discharge`) | Diagnosis medis |
| `clinical.clinical_notes` | `encounter_id FK`, `author_id FK`, `profession_id FK`, `subjective`, `objective`, `assessment`, `plan`, `signed_at`, `verified_by_dpjp_id` | CPPT **SOAP** lintas profesi + TTE & verifikasi DPJP |
| `clinical.care_plans` | `encounter_id FK`, `profession_id FK`, `standard` (SDKI/SLKI/SIKI, ADIME, fisioterapi) | Rencana asuhan multidisiplin |
| `clinical.care_plan_activities` | `care_plan_id FK`, `status`, `performed_at` | Intervensi & implementasi harian |
| `clinical.procedures` | `encounter_id FK`, `code` (ICD-9-CM/SNOMED), `performer_id FK`, `assistant_id FK`, `started_at`, `ended_at` | Tindakan medis & keperawatan |
| `clinical.service_requests` | `encounter_id FK`, `category` (Lab/Rad/Konsul/Rehab), `requester_id FK`, `status` | Order penunjang |
| `clinical.specimens` | `service_request_id FK`, `barcode`, `sample_type`, `collected_at`, `received_at` | Manajemen spesimen lab |
| `clinical.diagnostic_reports` | `service_request_id FK`, `encounter_id FK`, `dicom_study_uid`, `conclusion`, `status` | Hasil akhir lab & radiologi (PACS) |
| `clinical.diagnostic_report_observations` | `diagnostic_report_id FK`, `observation_id FK` | Relasi laporan diagnostik ke `observations` |
| `clinical.imaging_studies` | `diagnostic_report_id FK`, `dicom_study_uid`, `modality`, `series_count`, `pacs_viewer_url` | Metadata studi DICOM |
| `clinical.surgical_schedules` | `encounter_id FK`, `operating_room_id FK`, `surgeon_id FK`, `anesthesiologist_id FK`, `scheduled_at` | Penjadwalan kamar operasi (IBS) |
| `clinical.surgical_records` | `surgical_schedule_id FK`, `who_checklist JSONB`, `operation_notes`, `anesthesia_notes` | Laporan operasi, WHO Checklist, anestesi |
| `clinical.nursing_assessments` | `encounter_id FK`, `fall_risk_score` (Morse/Humpty Dumpty), `braden_score`, `nutrition_score` | Pengkajian awal keperawatan |
| `clinical.fluid_balances` | `encounter_id FK`, `intake_ml`, `output_ml`, `recorded_at` | Keseimbangan cairan (RI & ICU) |
| `clinical.discharge_summaries` | `encounter_id FK`, `discharge_condition`, `followup_instructions`, `discharge_medications` | Resume medis pulang |
| `clinical.referrals` | `encounter_id FK`, `direction` (internal/eksternal), `target_facility`, `channel` (SISRUTE/P-Care/VClaim) | Surat rujukan internal & eksternal |
