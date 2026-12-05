# 07 — Schema `audit` (6 Tabel — Append-Only & Tenant-Scoped, RLS Active)

**External FKs:**
- `tenant_id -> master.tenants(id)` (semua 6 tabel)
- `master.users`, `master.practitioners` (`provenance_agents`, `audit_events`)
- `clinical.patients` (`patient_consents`, `audit_events`)
- Polimorfik lintas schema (`provenance_targets.target_schema`, `target_table`, `target_id`)

**Aturan Hak Akses:** Role `his_app_user` hanya memiliki `SELECT, INSERT` pada schema `audit` (**dilarang `UPDATE` / `DELETE`**) untuk kepatuhan UU PDP & regulasi RME Kemenkes RI.

## Skema Ringkas (6 Tabel)

| Tabel | Kolom Kunci, Constraint & Catatan Teknis | Fungsi |
| :--- | :--- | :--- |
| `audit.provenances` | `id UUID`, `tenant_id`, `activity_code`, `reason`, `recorded_at`; **PARTITIONED BY RANGE (`recorded_at`)** | Rekam jejak perubahan data klinis standar **FHIR Provenance** |
| `audit.provenance_targets` | `id UUID PK`, `tenant_id`, `provenance_id FK`, `target_schema`, `target_table`, `target_id UUID` | Referensi entitas target yang diubah |
| `audit.provenance_agents` | `id UUID PK`, `tenant_id`, `provenance_id FK`, `agent_type` (user/practitioner/system), `agent_id`, `digital_signature` | Aktor pelaku aktivitas & tanda tangan digital |
| `audit.audit_events` | `id UUID PK`, `tenant_id`, `actor_user_id FK`, `patient_id FK`, `event_type` (login/read/export/security), `ip_address`, `metadata JSONB`, `occurred_at` | Log keamanan, login, & akses baca/ekspor data sensitif pasien (UU PDP) |
| `audit.patient_consents` | `id UUID PK`, `tenant_id`, `patient_id FK -> clinical.patients`, `consent_type` (general/tindakan/SATUSEHAT), `status`, `signed_at`, `document_ref` | Persetujuan tindakan medis, general consent, & pertukaran data SATUSEHAT |
| `audit.integration_logs` | `id UUID PK`, `tenant_id`, `channel` (SATUSEHAT/BPJS VClaim/Antrol/LIS/PACS), `endpoint`, `http_status`, `request_payload JSONB`, `response_payload JSONB`, `created_at` | Log request/response bridging eksternal |
