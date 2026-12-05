# 03 — Integrasi Agentic AI (Antigravity IDE)

## 1. Pola Eksekusi Agentic (`Plan -> Execute -> Verify`)
Pengembangan dilakukan bertahap per sprint. Agent **tidak boleh** langsung menulis seluruh modul sekaligus tanpa persetujuan *Implementation Plan*.

### Pembagian Sprint
1. **Sprint 1 (Fondasi):**
   - 7 PostgreSQL Schemas + ekstensi `pgcrypto` & `pg_trgm`.
   - `config/database.php` (`search_path = 'public'`).
   - Shared Kernel di `app/Shared/`: `BaseGlobalModel`, `BaseTenantModel`, `BelongsToTenant`, `SetTenantContext`, `RecordProvenance`, `BaseRepository`.
   - Migrasi Fase 0 (`master.tenants`).
2. **Sprint 2 (Master & IAM):**
   - Migrasi Fase 1–2.
   - Seeder awal (`code_systems`, `roles`, `COA` standar RS).
3. **Sprint 3 (Klinis & Farmasi):**
   - Migrasi Fase 3–6.
   - Alur SOAP, Alergi CDS, Telaah Resep, Klarifikasi Substitusi, Racikan, *Double Check High-Alert*, & *Stop Obat*.
4. **Sprint 4 (Billing, Akuntansi, RLS & Testing):**
   - Migrasi Fase 7–10.
   - PL/pgSQL FEFO (`procurement.fn_deduct_stock_fefo`), Deferred Trigger Balance, Skrip RLS Otomatis.
   - Pest Feature Test isolasi Multi-Tenant (*Tenant A vs Tenant B*) & ACID rollback.

## 2. Aturan System Prompt (`AGENTS.md` / `.antigravityrules`)
Simpan di root proyek sebagai pagar ketat AI Coding Agent:

```markdown
# Laravel HIS + RME + ERP — AI Coding Agent Rules
- Modular Monolith (`app/Modules/<ModuleName>/`) + Service-Repository + Domain Events.
- No cross-module Eloquent Model mutation; use Contracts/ and Domain/Events/.
- Controllers grouped by Role folder (`Http/Controllers/<Role>/...`); route names prefixed with `<role>.<module>.<action>`.
- Always use explicit PostgreSQL schema prefix (`master.`, `clinical.`, `pharmacy.`, `billing.`, `accounting.`, `procurement.`, `audit.`) in Migrations, Models, Pivots, and Validation.
- Primary Keys: UUID. Audit tables (`audit.*`): Append-only (no UPDATE/DELETE).
- Global tables (`master.tenants`, `master.code_systems`, `master.terminology_concepts`, `master.permissions`) extend `BaseGlobalModel`.
- All other 99 tables include `tenant_id` (composite unique & leading index) and extend `BaseTenantModel`.
- Wrap FEFO stock deduction, dispense, auto-billing, and COGS journal in `DB::transaction()`.
- Always write Pest Feature Tests verifying Multi-Tenant RLS isolation and ACID rollback.
```

## 3. Kickoff Prompt Sprint 1 untuk Antigravity Agent
```text
Baca .antigravityrules (atau AGENTS.md) dan docs/architecture/ secara menyeluruh.
Jangan langsung menulis kode seluruh modul.

Untuk tahap pertama (Sprint 1 - Fondasi), buatkan Implementation Plan terlebih dahulu untuk:
1. Migrasi inisialisasi 7 PostgreSQL Schemas (master, clinical, pharmacy, billing, accounting, procurement, audit) beserta ekstensi pgcrypto & pg_trgm.
2. Konfigurasi config/database.php dengan search_path = 'public'.
3. Pembuatan Shared Kernel di app/Shared/:
   - BaseGlobalModel & BaseTenantModel (UUID + explicit schema support)
   - Trait BelongsToTenant (Global Scope + auto-fill tenant_id)
   - Middleware SetTenantContext (set_config PostgreSQL RLS + reset di blok finally)
   - Trait RecordProvenance (append-only ke audit.provenances)
4. Migrasi Fase 0 untuk master.tenants.

Tunggu persetujuan saya pada Implementation Plan sebelum mulai membuat file.
```
