# 00 — Overview, Tech Stack & Local Dev Setup

**Versi:** 2.1 | **Arsitektur:** Modular Monolith + Service-Repository + Domain Events | **IDE:** Antigravity IDE

## 1. Target Stack
- **Backend:** PHP 8.3+, Laravel 11/12, FrankenPHP
- **Frontend:** Blade + Tailwind CSS + Alpine.js (Vite)
- **Database:** PostgreSQL 16 (7 Explicit Schemas + Multi-Tenant RLS, 103 tabel)
- **Cache / Session / Queue:** Redis 7

## 2. Struktur Direktori Modular Monolith
```text
his-laravel/
├── .antigravityrules / AGENTS.md       # System rules untuk AI Coding Agent
├── docker-compose.yml                  # Local Dev standar (Ubuntu/Linux)
├── docker-compose.dev.yml              # Local Dev ringan (Windows / WSL2)
├── docker-compose.prod.yml             # Production Bare Metal (lihat docs/infrastructure/)
├── docs/
│   ├── architecture/                   # 00–04 Blueprint arsitektur & coding rules
│   ├── database/                       # 00–08 Skema 103 tabel, PL/pgSQL, RLS & query
│   └── infrastructure/                 # 00–04 Runbook produksi Bare Metal & PITR
├── resources/
│   ├── css/ & js/                      # Tailwind CSS + Alpine.js entrypoints (Vite)
│   └── views/                          # Shared layouts/ & reusable Blade components/
├── app/
│   ├── Shared/                         # Shared Kernel lintas modul
│   │   ├── Models/                     # BaseGlobalModel.php, BaseTenantModel.php
│   │   ├── Traits/                     # BelongsToTenant.php, RecordProvenance.php
│   │   ├── Repositories/               # BaseRepository.php
│   │   ├── Middleware/                 # SetTenantContext.php
│   │   └── Contracts/
│   └── Modules/                        # 11 Modul Domain Terisolasi
│       ├── Master/        ├── IAM/           ├── Patient/
│       ├── Clinical/      ├── Nursing/       ├── Diagnostics/
│       ├── Pharmacy/      ├── Billing/       ├── Accounting/
│       ├── Procurement/   └── Audit/
```

## 3. Local Dev Ringan (Windows / WSL2)
> **Aturan Wajib Windows:** Simpan proyek di filesystem Linux WSL2 (`~/projects/his-laravel`), **bukan** `/mnt/c/...` (NTFS) agar I/O `vendor/` cepat.

### `.wslconfig` (`C:\Users\<NamaUser>\.wslconfig`)
Jalankan `wsl --shutdown` di PowerShell setelah menyimpan:
```ini
[wsl2]
memory=4GB
processors=4
swap=2GB
autoMemoryReclaim=gradual
```

### `docker/frankenphp/Dockerfile.dev` (Tanpa `--watch` agar Hemat CPU)
```dockerfile
FROM dunglas/frankenphp:1-php8.3-alpine
RUN install-php-extensions pdo_pgsql pgsql redis pcntl bcmath intl zip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
CMD ["frankenphp", "php-server", "--listen", ":8000", "--root", "/app/public"]
```

### `docker-compose.dev.yml`
```yaml
services:
  app:
    build: { context: ., dockerfile: docker/frankenphp/Dockerfile.dev }
    container_name: his_dev_app
    ports: ["8000:8000"]
    environment: { APP_ENV: local, APP_DEBUG: "true", SERVER_NAME: ":8000" }
    volumes: [".:/app"]
    depends_on:
      postgres: { condition: service_healthy }
      redis: { condition: service_healthy }
    deploy: { resources: { limits: { memory: 512M } } }
    networks: [his_dev_net]

  queue:
    build: { context: ., dockerfile: docker/frankenphp/Dockerfile.dev }
    container_name: his_dev_queue
    profiles: ["queue"]
    command: php artisan queue:work redis --sleep=3 --tries=1 --memory=128
    volumes: [".:/app"]
    depends_on:
      postgres: { condition: service_healthy }
      redis: { condition: service_healthy }
    deploy: { resources: { limits: { memory: 256M } } }
    networks: [his_dev_net]

  postgres:
    image: postgres:16-alpine
    container_name: his_dev_postgres
    ports: ["5432:5432"]
    command: postgres -c shared_buffers=256MB -c work_mem=8MB -c max_connections=50 -c synchronous_commit=off
    environment: { POSTGRES_DB: his_rs, POSTGRES_USER: postgres, POSTGRES_PASSWORD: secret_dev_password }
    volumes:
      - pg_dev_data:/var/lib/postgresql/data
      - ./docker/postgres/init.sql:/docker-entrypoint-initdb.d/01_init.sql:ro
    healthcheck: { test: ["CMD-SHELL", "pg_isready -U postgres -d his_rs"], interval: 5s, timeout: 3s, retries: 10 }
    deploy: { resources: { limits: { memory: 512M } } }
    networks: [his_dev_net]

  redis:
    image: redis:7-alpine
    container_name: his_dev_redis
    ports: ["6379:6379"]
    command: redis-server --save "" --appendonly no --maxmemory 128mb
    healthcheck: { test: ["CMD", "redis-cli", "ping"], interval: 5s, timeout: 3s, retries: 5 }
    deploy: { resources: { limits: { memory: 192M } } }
    networks: [his_dev_net]

volumes: { pg_dev_data: }
networks: { his_dev_net: { driver: bridge } }
```
