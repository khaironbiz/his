# 01 — Multi-Tenancy, PostgreSQL RLS & RBAC

## 1. Klasifikasi 103 Tabel
- **4 Tabel Global** (tanpa `tenant_id`, extend `BaseGlobalModel`):
  - `master.tenants`
  - `master.code_systems`
  - `master.terminology_concepts`
  - `master.permissions`
- **99 Tabel Tenant-Scoped** (wajib `tenant_id UUID NOT NULL REFERENCES master.tenants(id)`, extend `BaseTenantModel`):
  - Wajib *composite unique* untuk nomor dokumen lokal: `UNIQUE (tenant_id, mrn)`, `UNIQUE (tenant_id, invoice_number)`, `UNIQUE (tenant_id, account_code)`.
  - Wajib `tenant_id` sebagai kolom terdepan (*leading column*) pada indeks operasional.
  - Trait `BelongsToTenant`: Global Scope filter `tenant_id` + auto-fill `tenant_id` saat `creating`.

## 2. Middleware `SetTenantContext` (FrankenPHP / Octane Safe)
Setiap HTTP request wajib menetapkan variabel sesi PostgreSQL `app.current_tenant_id` dan **meresetnya di blok `finally`** agar tidak bocor lintas tenant pada *long-lived worker*:

```php
// app/Shared/Middleware/SetTenantContext.php
DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$tenant->id]);
app()->instance('current_tenant_id', $tenant->id);

try {
    return $next($request);
} finally {
    DB::statement("SELECT set_config('app.current_tenant_id', '', false)");
    app()->forgetInstance('current_tenant_id');
}
```

## 3. Queue Jobs Multi-Tenant
Setiap queued Job (bridging SATUSEHAT, BPJS, *export* laporan) wajib:
1. Membawa properti `public string $tenantId;`.
2. Memanggil `DB::statement("SELECT set_config('app.current_tenant_id', ?, false)", [$this->tenantId])` di awal `handle()`.
3. Mereset `set_config('app.current_tenant_id', '', false)` di blok `finally`.

## 4. Inisialisasi Database & Non-Superuser RLS (`docker/postgres/init.sql`)
Superuser PostgreSQL melewati RLS. Gunakan role non-superuser `his_app_user` sejak fase *development* agar RLS selalu aktif dan schema `audit` bersifat *append-only*:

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

## 5. RBAC & Role-Separated Controllers/Routes
- Mendukung 30–50+ role akses per RS (`master.roles`, `master.role_permissions`, `master.user_roles`) dengan `master.permissions` global berformat `module.resource.action`.
- **Role Standar Aktif:** `admin` (IAM & Organisasi HL7 FHIR), `admission` (eksklusif Pendaftaran Pasien RME Kemenkes), `dokter`, `perawat`, `apoteker`, `kasir`, `akuntansi`.
- **Controllers dipisah per folder Role:** `Http/Controllers/{Admin,Admission,Dokter,Perawat,Apoteker,Kasir,Akuntansi}/`.
- **Role-Filtered Sidebar Menu:** Dikelola terpusat di `app/Shared/Support/RoleNavigationBuilder.php` — setiap user hanya melihat menu yang sesuai dengan role akunnya.
- **Middleware Priority:** `SetTenantContext` wajib diprioritaskan sebelum `StartSession` dan `SubstituteBindings` di `bootstrap/app.php`, serta koneksi PostgreSQL (termasuk Neon/PgBouncer) wajib memakai **Session Mode** (bukan transaction pooler).
- **Penamaan route wajib diawali role:** `<role>.<module>.<action>`
  - Contoh: `admission.patient.registrations.store`, `admin.master.organizations.store`, `apoteker.pharmacy.clarifications.store`.
