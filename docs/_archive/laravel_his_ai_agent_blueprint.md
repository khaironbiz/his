# Laravel HIS + RME + ERP — AI Coding Agent Blueprint

**Versi Dokumen:** 2.1  
**Target Stack:** PHP 8.3+, Laravel 11/12, FrankenPHP, PostgreSQL 16 (7 Schemas + Multi-Tenant RLS), Redis 7  
**Arsitektur:** Modular Monolith + Service-Repository Pattern + Domain Events  
**IDE Target:** Antigravity IDE (berbasis `AGENTS.md` & Sprint Plan)  

---

## 1. Struktur Direktori Modular Monolith

```text
his-laravel/
├── AGENTS.md                                      # System rules ketat untuk AI Coding Agent
├── docker-compose.yml                             # Local Dev standar (Ubuntu/Linux)
├── docker-compose.dev.yml                         # Local Dev ringan (Windows / WSL2)
├── docker-compose.prod.yml                        # Production Self-Hosted (lihat panduan_produksi_baremetal_his.md)
├── docs/
│   ├── architecture/
│   │   ├── perencanaan_desain_database_his.md     # Blueprint 103 tabel (v2.0)
│   │   └── laravel_his_ai_agent_blueprint.md      # Dokumen ini (v2.1)
│   └── infrastructure/
│       └── panduan_produksi_baremetal_his.md      # Runbook Produksi Bare Metal & PITR
├── app/
│   ├── Shared/                                    # Shared Kernel lintas modul
│   │   ├── Models/
│   │   │   ├── BaseGlobalModel.php
│   │   │   └── BaseTenantModel.php
│   │   ├── Traits/
│   │   │   ├── BelongsToTenant.php
│   │   │   └── RecordProvenance.php
│   │   ├── Repositories/
│   │   │   └── BaseRepository.php
│   │   ├── Middleware/
│   │   │   └── SetTenantContext.php
│   │   └── Contracts/
│   └── Modules/                                   # 11 Modul Domain Terisolasi
│       ├── Master/
│       ├── IAM/
│       ├── Patient/
│       ├── Clinical/
│       ├── Nursing/
│       ├── Diagnostics/
│       ├── Pharmacy/
│       ├── Billing/
│       ├── Accounting/
│       ├── Procurement/
│       └── Audit/
```

### Struktur Internal Setiap Modul
```text
app/Modules/<ModuleName>/
├── Contracts/                 # Interface untuk komunikasi sinkron lintas modul
├── Domain/
│   ├── Enums/                 # Backed Enums PHP 8.3+
│   ├── Events/                # Domain Events (auto-billing, COGS journal, provenance)
│   └── DTOs/                  # Readonly DTOs
├── Http/
│   ├── Controllers/           # WAJIB dipisah ke folder per Role!
│   │   ├── Admin/
│   │   ├── Dokter/
│   │   ├── Perawat/
│   │   ├── Apoteker/
│   │   ├── Kasir/
│   │   └── Akuntansi/
│   ├── Requests/
│   └── Resources/
├── Listeners/
├── Models/
├── Repositories/
├── Services/
└── Routes/
    └── api.php                # Nama route diawali role: <role>.<module>.<action>
```

---

## 2. Aturan Batas Modul & Konvensi Kode

1. **Dilarang Mutasi Model Lintas Modul:** Modul A tidak boleh meng-import dan melakukan `create/update/delete` langsung ke Eloquent Model milik Modul B. Gunakan `Contracts/` untuk pembacaan sinkron dan `Domain/Events/` untuk efek samping (*auto-billing*, *COGS journal*, notifikasi, *provenance*).
2. **Role-Separated Controllers & Routes:**
   - Setiap *role* memiliki folder controller sendiri (`Http/Controllers/Apoteker/...`, `Http/Controllers/Dokter/...`).
   - Penamaan route wajib diawali role: `apoteker.pharmacy.clarification.store`, `dokter.pharmacy.clarification.respond`, `admin.employee.store`.
3. **Thin Controllers, Fat Services:** Controller hanya melakukan validasi (`FormRequest`), memanggil `Service` dengan `readonly DTO`, dan mengembalikan `JsonResource`.
4. **Explicit PostgreSQL Schema Prefix (Wajib):**
   - Set `search_path => 'public'` di `config/database.php` agar tabel sistem Laravel tetap di `public`.
   - Seluruh tabel bisnis wajib menyertakan nama schema di Migration (`Schema::create('pharmacy.medication_dispenses', ...)`), Eloquent Model (`protected $table = 'pharmacy.medication_dispenses';`), Pivot, dan FormRequest (`exists:procurement.inventory_items,id`).

---

## 3. Arsitektur Multi-Tenant Terpusat & PostgreSQL RLS

### 3.1. Klasifikasi Tabel (Total 103 Tabel)
- **4 Tabel Global (Tanpa `tenant_id`, extend `BaseGlobalModel`):**
  - `master.tenants`
  - `master.code_systems`
  - `master.terminology_concepts`
  - `master.permissions`
- **99 Tabel Tenant-Scoped (Wajib `tenant_id UUID NOT NULL REFERENCES master.tenants(id)`, extend `BaseTenantModel`):**
  - Wajib *composite unique* untuk nomor dokumen lokal: `UNIQUE (tenant_id, mrn)`, `UNIQUE (tenant_id, invoice_number)`, `UNIQUE (tenant_id, account_code)`.
  - Wajib `tenant_id` sebagai kolom terdepan pada indeks operasional.

### 3.2. Middleware `SetTenantContext` (FrankenPHP / Octane Safe)
Setiap HTTP request harus menetapkan variabel sesi PostgreSQL `app.current_tenant_id` dan **wajib meresetnya di blok `finally`** agar tidak bocor ke request tenant lain pada *long-lived worker* FrankenPHP/Octane:

```php
// Pola wajib di app/Shared/Middleware/SetTenantContext.php
DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$tenant->id]);
app()->instance('current_tenant_id', $tenant->id);

try {
    return $next($request);
} finally {
    DB::statement("SELECT set_config('app.current_tenant_id', '', false)");
    app()->forgetInstance('current_tenant_id');
}
```

### 3.3. Queue Jobs Multi-Tenant
Setiap queued Job (bridging SATUSEHAT, BPJS, *export* laporan) wajib membawa properti `public string $tenantId;` dan memanggil `set_config('app.current_tenant_id', $this->tenantId, false)` di awal `handle()` serta meresetnya di blok `finally`.

---

## 4. Urutan Migrasi 10 Fase (Anti-Error Foreign Key)

Jalankan pembuatan migrasi secara berurutan agar tidak terjadi *error* dependensi antar schema:
- **Fase 0:** Inisialisasi 7 PostgreSQL Schemas (`master`, `clinical`, `pharmacy`, `billing`, `accounting`, `procurement`, `audit`), ekstensi `pgcrypto` & `pg_trgm`, dan tabel `master.tenants`.
- **Fase 1:** Global Terminologi (`master.code_systems`, `master.terminology_concepts`) & `master.permissions`.
- **Fase 2:** IAM & Master RS (`roles`, `users`, `professions`, `organizations`, `locations`, `healthcare_services`, `practitioners`, `schedules`, `payers`, `document_sequences`).
- **Fase 3:** Pengadaan & Gudang (`procurement.*` — vendors, items, warehouses, stock_batches, stock_movements, PR/PO/GRN).
- **Fase 4:** Pasien & Kunjungan (`clinical.patients`, `appointments`, `encounters`, `triage`, `observations` partitioned, `allergy_intolerances`, `conditions`).
- **Fase 5:** Asuhan Klinis & Penunjang (`clinical_notes` SOAP, `care_plans` multidisiplin, `procedures`, `service_requests`, `specimens`, `diagnostic_reports`, `imaging_studies`, `surgical_*`, `nursing_assessments`, `discharge_summaries`).
- **Fase 6:** Farmasi (`pharmacy.*` — medications, requests, ingredients racikan, reviews per-item, clarifications substitusi, dispenses dengan double-check, e-MAR, returns).
- **Fase 7:** Billing & Klaim (`billing.*` — tariffs, charge_items, invoices, payments, deposits, insurance_claims, cashier_shifts).
- **Fase 8:** Akuntansi (`accounting.*` — COA, cost_centers, fiscal_periods, journal_entries, journal_lines + Deferred Trigger Balance, AR/AP, bank, fixed_assets).
- **Fase 9:** Audit & Provenance (`audit.*` — provenances partitioned, targets, agents, audit_events, patient_consents, integration_logs).
- **Fase 10:** PL/pgSQL `procurement.fn_deduct_stock_fefo` & **Skrip PL/pgSQL Otomatis Aktivasi RLS** pada 99 tabel *tenant-scoped* (lihat `perencanaan_desain_database_his.md` Bagian 5).

---

## 5. Setup Local Development (Ubuntu/Linux & Windows WSL2)

### 5.1. Inisialisasi Database (`docker/postgres/init.sql`) — Wajib untuk Keduanya
Superuser PostgreSQL melewati RLS. Skrip ini membuat user non-superuser `his_app_user` agar RLS aktif sejak fase *development*:

```sql
CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE SCHEMA IF NOT EXISTS master;
CREATE SCHEMA IF NOT EXISTS clinical;
CREATE SCHEMA IF NOT EXISTS pharmacy;
CREATE SCHEMA IF NOT EXISTS billing;
CREATE SCHEMA IF NOT EXISTS accounting;
CREATE SCHEMA IF NOT EXISTS procurement;
CREATE SCHEMA IF NOT EXISTS audit;

DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'his_app_user') THEN
        CREATE ROLE his_app_user LOGIN PASSWORD 'secret_app_password' NOSUPERUSER NOCREATEDB NOCREATEROLE;
    END IF;
END $$;

GRANT USAGE, CREATE ON SCHEMA public, master, clinical, pharmacy, billing, accounting, procurement, audit TO his_app_user;

ALTER DEFAULT PRIVILEGES IN SCHEMA public, master, clinical, pharmacy, billing, accounting, procurement
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO his_app_user;

ALTER DEFAULT PRIVILEGES IN SCHEMA public, master, clinical, pharmacy, billing, accounting, procurement, audit
    GRANT USAGE, SELECT ON SEQUENCES TO his_app_user;

ALTER DEFAULT PRIVILEGES IN SCHEMA audit
    GRANT SELECT, INSERT ON TABLES TO his_app_user;
```

### 5.2. Local Dev Ringan Khusus Windows / WSL2 (`docker-compose.dev.yml`)
**Aturan Wajib di Windows:** Simpan proyek di *filesystem* Linux WSL2 (`~/projects/his-laravel`), **bukan** di `/mnt/c/...` (NTFS) agar I/O `vendor/` tidak lambat.

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.dev
    container_name: his_dev_app
    ports:
      - "8000:8000"
    environment:
      APP_ENV: local
      APP_DEBUG: "true"
      SERVER_NAME: ":8000"
    volumes:
      - .:/app
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
    deploy:
      resources:
        limits:
          memory: 512M
    networks:
      - his_dev_net

  queue:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.dev
    container_name: his_dev_queue
    profiles: ["queue"]
    command: php artisan queue:work redis --sleep=3 --tries=1 --memory=128
    volumes:
      - .:/app
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
    deploy:
      resources:
        limits:
          memory: 256M
    networks:
      - his_dev_net

  postgres:
    image: postgres:16-alpine
    container_name: his_dev_postgres
    ports:
      - "5432:5432"
    command: >
      postgres
      -c shared_buffers=256MB
      -c work_mem=8MB
      -c max_connections=50
      -c synchronous_commit=off
    environment:
      POSTGRES_DB: his_rs
      POSTGRES_USER: postgres
      POSTGRES_PASSWORD: secret_dev_password
    volumes:
      - pg_dev_data:/var/lib/postgresql/data
      - ./docker/postgres/init.sql:/docker-entrypoint-initdb.d/01_init.sql:ro
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U postgres -d his_rs"]
      interval: 5s
      timeout: 3s
      retries: 10
    deploy:
      resources:
        limits:
          memory: 512M
    networks:
      - his_dev_net

  redis:
    image: redis:7-alpine
    container_name: his_dev_redis
    ports:
      - "6379:6379"
    command: redis-server --save "" --appendonly no --maxmemory 128mb
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      timeout: 3s
      retries: 5
    deploy:
      resources:
        limits:
          memory: 192M
    networks:
      - his_dev_net

volumes:
  pg_dev_data:

networks:
  his_dev_net:
    driver: bridge
```

### 5.3. `docker/frankenphp/Dockerfile.dev` (Tanpa `--watch` agar Hemat CPU)
```dockerfile
FROM dunglas/frankenphp:1-php8.3-alpine

RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    redis \
    pcntl \
    bcmath \
    intl \
    zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

CMD ["frankenphp", "php-server", "--listen", ":8000", "--root", "/app/public"]
```

### 5.4. Pembatasan RAM WSL2 (`C:\Users\<NamaUser>\.wslconfig`)
```ini
[wsl2]
memory=4GB
processors=4
swap=2GB
autoMemoryReclaim=gradual
```
Jalankan `wsl --shutdown` di PowerShell setelah menyimpan file.

---

## 6. Panduan Eksekusi Antigravity IDE & `AGENTS.md`

### 6.1. Pembagian Sprint Agentic (Pola Plan -> Execute -> Verify)
1. **Sprint 1 (Fondasi):** 7 Schemas, `config/database.php`, `app/Shared/` (`BaseGlobalModel`, `BaseTenantModel`, `BelongsToTenant`, `SetTenantContext`, `RecordProvenance`), migrasi Fase 0 (`master.tenants`).
2. **Sprint 2 (Master & IAM):** Migrasi Fase 1–2 + Seeder awal (`code_systems`, `roles`, `COA` standar RS).
3. **Sprint 3 (Klinis & Farmasi):** Migrasi Fase 3–6, alur SOAP, Alergi CDS, Telaah Resep, Klarifikasi Substitusi, Racikan, *Double Check High-Alert*, & *Stop Obat*.
4. **Sprint 4 (Billing, Akuntansi, RLS & Testing):** Migrasi Fase 7–10, PL/pgSQL FEFO, Deferred Trigger Balance, Skrip RLS Otomatis, & Pest Feature Test isolasi Multi-Tenant (*Tenant A vs Tenant B*).

### 6.2. Isi File `AGENTS.md` (Simpan di Root Proyek)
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

### 6.3. Kickoff Prompt Sprint 1 untuk Antigravity Agent
```text
Baca AGENTS.md dan docs/architecture/laravel_his_ai_agent_blueprint.md secara menyeluruh.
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
