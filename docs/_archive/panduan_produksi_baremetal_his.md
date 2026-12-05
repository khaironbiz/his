# Panduan Infrastruktur Produksi Self-Hosted (Bare Metal) — HIS Multi-Tenant

**Versi Dokumen:** 1.0  
**Target Server:** Bare Metal Ubuntu LTS — AMD EPYC™ 9455P (48 Core, 256 GB RAM, 2×960 GB NVMe RAID 1)  
**Stack Produksi:** FrankenPHP (Caddy + Cloudflare DNS-01 Wildcard TLS), PgBouncer (Session Mode), PostgreSQL 16 + pgBackRest, Redis 7  
**Kepatuhan:** Isolasi Multi-Tenant RLS (`his_app_user` non-superuser), Enkripsi Backup AES-256-CBC (UU PDP), Backup PITR Off-Site  

---

## 1. Alokasi Resource Bare Metal (48 Core / 256 GB RAM)

Seluruh layanan dijalankan terisolasi dalam jaringan internal Docker (`his_internal`) tanpa mengekspos port 5432 atau 6379 ke publik.

| Layanan | Limit CPU | Limit RAM | Reservation RAM | Peran Utama |
| :--- | :---: | :---: | :---: | :--- |
| **PostgreSQL 16 + pgBackRest** | `24.0` Core | `128 GB` | `64 GB` | Database utama (`shared_buffers = 32GB`, `shm_size = 32g`). |
| **FrankenPHP (App + Caddy)** | `12.0` Core | `32 GB` | `16 GB` | Web/API server worker mode + Wildcard SSL otomatis. |
| **Laravel Queue Worker** | `6.0` Core | `16 GB` | `8 GB` | Bridging SATUSEHAT, BPJS VClaim/Antrol, & *export* berat. |
| **Redis 7** | `2.0` Core | `16 GB` | `8 GB` | Cache, Session, & Queue (`maxmemory 12gb`, `noeviction`). |
| **PgBouncer** | `2.0` Core | `2 GB` | `1 GB` | Connection pooler mode `session` (`DISCARD ALL`). |
| **Laravel Scheduler** | `1.0` Core | `2 GB` | `512 MB` | Tugas terjadwal / cron aplikasi. |
| **OS Host & Page Cache** | Sisa | `~60 GB` | — | Kernel Linux, NVMe I/O buffer, & *headroom* lonjakan. |

### Catatan Mitigasi Single Point of Failure (SPOF)
1. **Offload File Non-Relasional:** Simpan file DICOM/PACS, hasil scan PDF, dan berkas klaim ke Object Storage eksternal (`FILESYSTEM_DISK=s3`), jangan di disk NVMe 960 GB lokal.
2. **Backup PITR Real-Time:** Wajib aktifkan `pgBackRest` dengan `archive_timeout = 300` (RPO ≤ 5 menit) ke Object Storage terpisah.
3. **Evolusi High Availability:** Saat beban operasional mencapai 3–5+ rumah sakit dengan SLA ketat, tambahkan node kedua sebagai *Streaming Replica* PostgreSQL (sekaligus pemisah beban *query* laporan keuangan).

---

## 2. `docker-compose.prod.yml`

```yaml
services:
  app:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.prod
    container_name: his_app
    restart: always
    ports:
      - "80:80"
      - "443:443"
      - "443:443/udp"
    env_file:
      - .env.production
    environment:
      CLOUDFLARE_API_TOKEN: ${CLOUDFLARE_API_TOKEN}
      HIS_BASE_DOMAIN: ${HIS_BASE_DOMAIN:-his.rs-anda.id}
    volumes:
      - ./docker/frankenphp/Caddyfile:/etc/caddy/Caddyfile:ro
      - storage_app:/app/storage/app
      - caddy_data:/data
      - caddy_config:/config
    depends_on:
      pgbouncer:
        condition: service_healthy
      redis:
        condition: service_healthy
    deploy:
      resources:
        limits:
          cpus: "12.0"
          memory: 32G
        reservations:
          cpus: "4.0"
          memory: 16G
    logging:
      driver: "json-file"
      options:
        max-size: "20m"
        max-file: "5"
    networks:
      - his_internal

  queue:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.prod
    container_name: his_queue
    restart: always
    command: php artisan queue:work redis --queue=high,default,bridging --sleep=2 --tries=3 --max-time=3600 --memory=512
    env_file:
      - .env.production
    volumes:
      - storage_app:/app/storage/app
    depends_on:
      pgbouncer:
        condition: service_healthy
      redis:
        condition: service_healthy
    deploy:
      resources:
        limits:
          cpus: "6.0"
          memory: 16G
        reservations:
          cpus: "2.0"
          memory: 8G
    logging:
      driver: "json-file"
      options:
        max-size: "20m"
        max-file: "5"
    networks:
      - his_internal

  scheduler:
    build:
      context: .
      dockerfile: docker/frankenphp/Dockerfile.prod
    container_name: his_scheduler
    restart: always
    command: php artisan schedule:work
    env_file:
      - .env.production
    depends_on:
      pgbouncer:
        condition: service_healthy
      redis:
        condition: service_healthy
    deploy:
      resources:
        limits:
          cpus: "1.0"
          memory: 2G
    logging:
      driver: "json-file"
      options:
        max-size: "10m"
        max-file: "3"
    networks:
      - his_internal

  pgbouncer:
    image: edoburu/pgbouncer:v1.23.1-p0
    container_name: his_pgbouncer
    restart: always
    volumes:
      - ./docker/pgbouncer/pgbouncer.ini:/etc/pgbouncer/pgbouncer.ini:ro
      - ./docker/pgbouncer/userlist.txt:/etc/pgbouncer/userlist.txt:ro
    depends_on:
      postgres:
        condition: service_healthy
    deploy:
      resources:
        limits:
          cpus: "2.0"
          memory: 2G
        reservations:
          memory: 1G
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -h 127.0.0.1 -p 6432 -U his_app_user"]
      interval: 10s
      timeout: 5s
      retries: 5
    networks:
      - his_internal

  postgres:
    build:
      context: ./docker/postgres
      dockerfile: Dockerfile.prod
    container_name: his_postgres
    restart: always
    command: postgres -c config_file=/etc/postgresql/postgresql.conf
    environment:
      POSTGRES_DB: his_rs
      POSTGRES_USER: postgres
      POSTGRES_PASSWORD: ${POSTGRES_SUPERUSER_PASSWORD}
      POSTGRES_INITDB_ARGS: "--auth-host=scram-sha-256 --data-checksums"
    volumes:
      - pg_data:/var/lib/postgresql/data
      - ./docker/postgres/postgresql.conf:/etc/postgresql/postgresql.conf:ro
      - ./docker/postgres/pgbackrest.conf:/etc/pgbackrest/pgbackrest.conf:ro
      - ./docker/postgres/init.sql:/docker-entrypoint-initdb.d/01_init.sql:ro
    shm_size: 32g
    deploy:
      resources:
        limits:
          cpus: "24.0"
          memory: 128G
        reservations:
          cpus: "12.0"
          memory: 64G
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U postgres -d his_rs"]
      interval: 10s
      timeout: 5s
      retries: 10
    logging:
      driver: "json-file"
      options:
        max-size: "50m"
        max-file: "5"
    networks:
      - his_internal

  redis:
    image: redis:7-alpine
    container_name: his_redis
    restart: always
    command: >
      redis-server
      --requirepass ${REDIS_PASSWORD}
      --appendonly yes
      --maxmemory 12gb
      --maxmemory-policy noeviction
    volumes:
      - redis_data:/data
    deploy:
      resources:
        limits:
          cpus: "2.0"
          memory: 16G
        reservations:
          memory: 8G
    healthcheck:
      test: ["CMD", "redis-cli", "-a", "${REDIS_PASSWORD}", "ping"]
      interval: 10s
      timeout: 3s
      retries: 5
    networks:
      - his_internal

volumes:
  pg_data:
  redis_data:
  storage_app:
  caddy_data:
  caddy_config:

networks:
  his_internal:
    driver: bridge
```

---

## 3. FrankenPHP & Wildcard SSL Multi-Tenant

### 3.1. `docker/frankenphp/Dockerfile.prod`
```dockerfile
FROM dunglas/frankenphp:1-builder-php8.3-alpine AS builder

RUN XCADDY_SETCAP=1 \
    CGO_ENABLED=1 \
    XCADDY_GO_BUILD_FLAGS="-ldflags='-w -s'" \
    xcaddy build \
    --output /usr/local/bin/frankenphp \
    --with github.com/dunglas/frankenphp/caddy \
    --with github.com/caddy-dns/cloudflare

FROM dunglas/frankenphp:1-php8.3-alpine

COPY --from=builder /usr/local/bin/frankenphp /usr/local/bin/frankenphp

RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    redis \
    pcntl \
    bcmath \
    intl \
    zip \
    opcache

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
RUN { \
    echo 'opcache.enable=1'; \
    echo 'opcache.memory_consumption=256'; \
    echo 'opcache.interned_strings_buffer=32'; \
    echo 'opcache.max_accelerated_files=20000'; \
    echo 'opcache.validate_timestamps=0'; \
    echo 'memory_limit=512M'; \
    echo 'upload_max_filesize=50M'; \
    echo 'post_max_size=55M'; \
    } > "$PHP_INI_DIR/conf.d/99-his-prod.ini"

WORKDIR /app

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --optimize-autoloader

COPY . .
RUN php artisan package:discover --ansi \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
```

### 3.2. `docker/frankenphp/Caddyfile`
```caddyfile
{
    frankenphp {
        num_threads 24
        worker {
            file /app/public/index.php
            num 16
        }
    }
    servers {
        protocols h1 h2 h3
    }
}

{$HIS_BASE_DOMAIN}, *.{$HIS_BASE_DOMAIN} {
    root * /app/public
    encode zstd br gzip

    tls {
        dns cloudflare {env.CLOUDFLARE_API_TOKEN}
        resolvers 1.1.1.1 8.8.8.8
    }

    header {
        Strict-Transport-Security "max-age=31536000; includeSubDomains; preload"
        X-Content-Type-Options "nosniff"
        X-Frame-Options "SAMEORIGIN"
        Referrer-Policy "strict-origin-when-cross-origin"
        -Server
        -X-Powered-By
    }

    @hidden path /.*
    respond @hidden 404

    php_server {
        resolve_root_symlink
    }
}
```

---

## 4. PgBouncer (`docker/pgbouncer/pgbouncer.ini`)

```ini
[databases]
his_rs = host=postgres port=5432 dbname=his_rs

[pgbouncer]
listen_addr = 0.0.0.0
listen_port = 6432
auth_type = scram-sha-256
auth_file = /etc/pgbouncer/userlist.txt

# WAJIB 'session' jika SetTenantContext memakai set_config(..., false)
pool_mode = session
server_reset_query = DISCARD ALL

max_client_conn = 1500
default_pool_size = 120
min_pool_size = 20
reserve_pool_size = 30
reserve_pool_timeout = 3

server_idle_timeout = 300
client_idle_timeout = 0
query_timeout = 60
ignore_startup_parameters = extra_float_digits, search_path

log_connections = 0
log_disconnections = 0
log_pooler_errors = 1
stats_period = 60
```

Ambil hash untuk `docker/pgbouncer/userlist.txt` dari PostgreSQL:
```sql
SELECT rolname, rolpassword FROM pg_authid WHERE rolname = 'his_app_user';
```

---

## 5. PostgreSQL 16 Tuning & Image pgBackRest

### 5.1. `docker/postgres/Dockerfile.prod`
```dockerfile
FROM postgres:16-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    pgbackrest \
    ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN mkdir -p /var/log/pgbackrest /var/spool/pgbackrest /etc/pgbackrest \
    && chown -R postgres:postgres /var/log/pgbackrest /var/spool/pgbackrest /etc/pgbackrest
```

### 5.2. `docker/postgres/postgresql.conf` (128 GB RAM / 24 Core / NVMe RAID 1)
```ini
# Koneksi & Keamanan
listen_addresses = '*'
max_connections = 300
password_encryption = scram-sha-256

# Memori
shared_buffers = 32GB
effective_cache_size = 96GB
work_mem = 32MB
maintenance_work_mem = 2GB
autovacuum_work_mem = 1GB
huge_pages = try

# CPU & Parallelism
max_worker_processes = 24
max_parallel_workers = 16
max_parallel_workers_per_gather = 4
max_parallel_maintenance_workers = 4

# Storage NVMe RAID 1
random_page_cost = 1.1
effective_io_concurrency = 200
maintenance_io_concurrency = 100

# WAL & Backup PITR (pgBackRest)
wal_level = replica
archive_mode = on
archive_command = 'pgbackrest --stanza=his_prod archive-push %p'
archive_timeout = 300
wal_buffers = 64MB
wal_compression = zstd
max_wal_size = 16GB
min_wal_size = 4GB
checkpoint_timeout = 15min
checkpoint_completion_target = 0.9

# Autovacuum
autovacuum_max_workers = 6
autovacuum_naptime = 30s
autovacuum_vacuum_cost_limit = 1000
autovacuum_vacuum_scale_factor = 0.05
autovacuum_analyze_scale_factor = 0.02

# Monitoring
shared_preload_libraries = 'pg_stat_statements'
pg_stat_statements.track = all
pg_stat_statements.max = 10000
log_min_duration_statement = 500
log_checkpoints = on
log_lock_waits = on
deadlock_timeout = 1s
log_line_prefix = '%m [%p] %u@%d '
```

---

## 6. Tuning Kernel Ubuntu & Firewall (UFW)

### 6.1. `/etc/sysctl.d/99-his-postgres.conf`
```ini
vm.swappiness = 1
vm.dirty_background_bytes = 67108864
vm.dirty_bytes = 536870912
vm.overcommit_memory = 2
vm.overcommit_ratio = 80
net.core.somaxconn = 4096
net.ipv4.tcp_max_syn_backlog = 4096
```
Aktifkan: `sudo sysctl --system`

### 6.2. Firewall UFW
```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp
sudo ufw enable
```

---

## 7. Runbook Backup PITR (`pgBackRest`) & Uji Restore

### 7.1. `docker/postgres/pgbackrest.conf`
```ini
[global]
repo1-type=s3
repo1-path=/his-pgbackrest
repo1-s3-bucket=his-prod-backup-jkt
repo1-s3-endpoint=nos.wjv-1.neo.id
repo1-s3-region=ap-southeast-3
repo1-s3-key=ISI_ACCESS_KEY_ANDA
repo1-s3-key-secret=ISI_SECRET_KEY_ANDA
repo1-s3-uri-style=path

# Enkripsi Backup AES-256 (Generate: openssl rand -base64 48)
repo1-cipher-type=aes-256-cbc
repo1-cipher-pass=ISI_KUNCI_ENKRIPSI_PANJANG

compress-type=zst
compress-level=3
process-max=6
archive-async=y
spool-path=/var/spool/pgbackrest

repo1-retention-full=4
repo1-retention-diff=14
start-fast=y
log-level-console=info
log-level-file=detail

[his_prod]
pg1-path=/var/lib/postgresql/data
pg1-port=5432
pg1-user=postgres
```

### 7.2. Inisialisasi & Jadwal Cron Ubuntu
```bash
# Inisialisasi pertama kali
docker exec -u postgres his_postgres pgbackrest --stanza=his_prod stanza-create
docker exec -u postgres his_postgres pgbackrest --stanza=his_prod check
docker exec -u postgres his_postgres pgbackrest --stanza=his_prod --type=full backup
```

Tambahkan di `crontab -e` host Ubuntu:
```cron
0 2 * * 0 docker exec -u postgres his_postgres pgbackrest --stanza=his_prod --type=full backup >> /var/log/his-backup.log 2>&1
0 2 * * 1-6 docker exec -u postgres his_postgres pgbackrest --stanza=his_prod --type=diff backup >> /var/log/his-backup.log 2>&1
```

### 7.3. Prosedur Uji Restore PITR (*Disaster Recovery Drill*)
```bash
docker run --rm \
  -v pg_data_restore:/var/lib/postgresql/data \
  -v ./docker/postgres/pgbackrest.conf:/etc/pgbackrest/pgbackrest.conf:ro \
  --user postgres \
  his_postgres_image \
  pgbackrest --stanza=his_prod \
    --delta \
    --type=time \
    --target="2026-12-05 14:25:00+07" \
    --target-action=promote \
    restore
```
