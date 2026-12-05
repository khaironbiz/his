# 03 — PostgreSQL 16 Tuning & Backup PITR (`pgBackRest`)

## 1. `docker/postgres/Dockerfile.prod`
```dockerfile
FROM postgres:16-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    pgbackrest ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN mkdir -p /var/log/pgbackrest /var/spool/pgbackrest /etc/pgbackrest \
    && chown -R postgres:postgres /var/log/pgbackrest /var/spool/pgbackrest /etc/pgbackrest
```

## 2. `docker/postgres/postgresql.conf` (128 GB RAM / 24 Core / NVMe RAID 1)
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

## 3. `docker/postgres/pgbackrest.conf` (S3 + AES-256-CBC)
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

## 4. Inisialisasi, Cron & Disaster Recovery Drill (PITR)
```bash
# 1. Inisialisasi pertama kali
docker exec -u postgres his_postgres pgbackrest --stanza=his_prod stanza-create
docker exec -u postgres his_postgres pgbackrest --stanza=his_prod check
docker exec -u postgres his_postgres pgbackrest --stanza=his_prod --type=full backup
```

### Jadwal Cron Host Ubuntu (`crontab -e`)
```cron
0 2 * * 0 docker exec -u postgres his_postgres pgbackrest --stanza=his_prod --type=full backup >> /var/log/his-backup.log 2>&1
0 2 * * 1-6 docker exec -u postgres his_postgres pgbackrest --stanza=his_prod --type=diff backup >> /var/log/his-backup.log 2>&1
```

### Uji Restore PITR
```bash
docker run --rm \
  -v pg_data_restore:/var/lib/postgresql/data \
  -v ./docker/postgres/pgbackrest.conf:/etc/pgbackrest/pgbackrest.conf:ro \
  --user postgres his_postgres_image \
  pgbackrest --stanza=his_prod --delta --type=time \
    --target="2026-12-05 14:25:00+07" --target-action=promote restore
```
