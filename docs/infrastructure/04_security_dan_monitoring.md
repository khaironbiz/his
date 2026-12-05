# 04 — Kernel Tuning, Security Hardening & Monitoring

## 1. Tuning Kernel Ubuntu (`/etc/sysctl.d/99-his-postgres.conf`)
```ini
vm.swappiness = 1
vm.dirty_background_bytes = 67108864
vm.dirty_bytes = 536870912
vm.overcommit_memory = 2
vm.overcommit_ratio = 80
net.core.somaxconn = 4096
net.ipv4.tcp_max_syn_backlog = 4096
```
Aktifkan perubahan:
```bash
sudo sysctl --system
```

## 2. Firewall UFW (Host Bare Metal)
Hanya buka SSH, HTTP, dan HTTPS/HTTP3 (QUIC):
```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp
sudo ufw enable
```

## 3. Security Hardening Checklist
| Lapisan | Kontrol Keamanan |
| :--- | :--- |
| **Network** | PostgreSQL (`5432`), PgBouncer (`6432`), & Redis (`6379`) terisolasi di Docker network `his_internal`, tidak pernah diekspos ke host/publik. |
| **Edge / TLS** | Wildcard TLS via Cloudflare DNS-01 (`resolvers 1.1.1.1 8.8.8.8`), HSTS (`max-age=31536000; includeSubDomains; preload`), `nosniff`, `SAMEORIGIN`, `strict-origin-when-cross-origin`, hapus header `Server` & `X-Powered-By`, blokir hidden files (`/.*` -> `404`). |
| **Database Auth** | `scram-sha-256` di PostgreSQL & PgBouncer, `--data-checksums` aktif saat `initdb`, koneksi app wajib via role non-superuser `his_app_user`. |
| **Redis Auth** | `--requirepass ${REDIS_PASSWORD}`, AOF aktif (`--appendonly yes`), `maxmemory-policy noeviction` (mencegah kehilangan job queue). |
| **Backup & UU PDP** | Enkripsi `pgBackRest` menggunakan `aes-256-cbc` (`openssl rand -base64 48`) ke S3 off-site. |

## 4. Monitoring & Log Rotation
- **PostgreSQL Observability** (dikonfigurasi di `postgresql.conf`):
  - `shared_preload_libraries = 'pg_stat_statements'` (`track = all`, `max = 10000`) untuk profiling query berat.
  - `log_min_duration_statement = 500` (catat query lambat ≥ 500 ms).
  - `log_checkpoints = on`, `log_lock_waits = on`, `deadlock_timeout = 1s`, `log_line_prefix = '%m [%p] %u@%d '`.
- **PgBouncer Logging:** `log_pooler_errors = 1`, `stats_period = 60` (nonaktifkan `log_connections`/`log_disconnections` agar log tidak banjir).
- **Docker Container Log Rotation (`json-file`):**
  - `postgres`: `max-size: 50m`, `max-file: 5`
  - `app` & `queue`: `max-size: 20m`, `max-file: 5`
  - `scheduler`: `max-size: 10m`, `max-file: 3`
- **Backup Log:** `/var/log/his-backup.log` dari cron `pgBackRest` (full tiap Minggu 02:00, diff Senin–Sabtu 02:00).
