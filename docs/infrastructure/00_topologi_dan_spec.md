# 00 — Topologi Produksi Bare Metal & Alokasi Resource

**Versi:** 1.0 | **Target Server:** Bare Metal Ubuntu LTS — AMD EPYC™ 9455P (48 Core, 256 GB RAM, 2×960 GB NVMe RAID 1)  
**Stack:** FrankenPHP (Caddy + Cloudflare DNS-01 Wildcard TLS), PgBouncer (Session Mode), PostgreSQL 16 + pgBackRest, Redis 7  
**Kepatuhan:** Multi-Tenant RLS (`his_app_user` non-superuser), Enkripsi Backup AES-256-CBC (UU PDP), PITR Off-Site

## 1. Isolasi Jaringan
Seluruh layanan dijalankan dalam jaringan internal Docker `his_internal` (driver `bridge`). Hanya port `80/tcp`, `443/tcp`, dan `443/udp` (FrankenPHP/Caddy) yang diekspos ke publik. Port PostgreSQL (`5432`), PgBouncer (`6432`), dan Redis (`6379`) **tidak diekspos** ke publik.

## 2. Alokasi Resource Bare Metal (48 Core / 256 GB RAM)
| Layanan | Limit CPU | Limit RAM | Reservation CPU / RAM | Peran Utama |
| :--- | :---: | :---: | :---: | :--- |
| **PostgreSQL 16 + pgBackRest** | `24.0` Core | `128 GB` | `12.0` Core / `64 GB` | Database utama (`shared_buffers = 32GB`, `shm_size = 32g`). |
| **FrankenPHP (App + Caddy)** | `12.0` Core | `32 GB` | `4.0` Core / `16 GB` | Web/API server worker mode + Wildcard SSL otomatis. |
| **Laravel Queue Worker** | `6.0` Core | `16 GB` | `2.0` Core / `8 GB` | Bridging SATUSEHAT, BPJS VClaim/Antrol, & *export* berat. |
| **Redis 7** | `2.0` Core | `16 GB` | — / `8 GB` | Cache, Session, & Queue (`maxmemory 12gb`, `noeviction`). |
| **PgBouncer** | `2.0` Core | `2 GB` | — / `1 GB` | Connection pooler mode `session` (`DISCARD ALL`). |
| **Laravel Scheduler** | `1.0` Core | `2 GB` | — / `512 MB` | Tugas terjadwal / cron aplikasi (`schedule:work`). |
| **OS Host & Page Cache** | Sisa | `~60 GB` | — | Kernel Linux, NVMe I/O buffer, & *headroom* lonjakan. |

## 3. Mitigasi Single Point of Failure (SPOF)
1. **Offload File Non-Relasional:** Simpan DICOM/PACS, scan PDF, dan berkas klaim ke Object Storage eksternal (`FILESYSTEM_DISK=s3`), jangan di NVMe 960 GB lokal.
2. **Backup PITR Real-Time:** Aktifkan `pgBackRest` dengan `archive_timeout = 300` (RPO ≤ 5 menit) ke Object Storage terpisah (terenkripsi AES-256-CBC).
3. **Evolusi High Availability:** Saat melayani 3–5+ rumah sakit dengan SLA ketat, tambahkan node kedua sebagai *Streaming Replica* PostgreSQL sekaligus *read replica* untuk query laporan keuangan.

## 4. Indeks Dokumen Infrastruktur
- [01_docker_compose_prod.md](file:///c:/xampp/htdocs/his/docs/infrastructure/01_docker_compose_prod.md) — Konfigurasi lengkap `docker-compose.prod.yml`
- [02_frankenphp_dan_pgbouncer.md](file:///c:/xampp/htdocs/his/docs/infrastructure/02_frankenphp_dan_pgbouncer.md) — `Dockerfile.prod`, `Caddyfile`, `pgbouncer.ini`, & `userlist.txt`
- [03_postgres_dan_backup_pitr.md](file:///c:/xampp/htdocs/his/docs/infrastructure/03_postgres_dan_backup_pitr.md) — PostgreSQL 16 tuning, `pgbackrest.conf`, cron, & DR restore drill
- [04_security_dan_monitoring.md](file:///c:/xampp/htdocs/his/docs/infrastructure/04_security_dan_monitoring.md) — Kernel sysctl, Firewall UFW, TLS/Headers, & observability
