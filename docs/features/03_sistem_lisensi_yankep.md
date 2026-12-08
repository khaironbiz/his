# 03 — Sistem Lisensi Resmi (`yankep.or.id`)

**Portal Resmi:** https://yankep.or.id | **Endpoint Verifikasi:** `POST https://yankep.or.id/api/licences` | **Kriptografi Offline:** Ed25519 (`ext-sodium`) | **Penyimpanan:** `master.tenant_settings` (`key = 'license.active'`) + Redis (`his:license:state:{tenant_id}`, TTL 24 jam)

## 1. Model Lisensi (Source-Available + Signed License Key)
- Kode sumber dapat dikembangkan secara terbuka, namun penggunaan aplikasi wajib memiliki **License Key resmi** yang hanya dapat diperoleh dengan mendaftar di **https://yankep.or.id**.
- **Anti-Pemalsuan (Asymmetric Ed25519):**
  - Server resmi `yankep.or.id` menandatangani payload lisensi memakai **Private Key** (tidak pernah disimpan di repo ini).
  - Aplikasi memverifikasi tanda tangan menggunakan **Public Key** (`YANKEP_LICENSE_PUBLIC_KEY` di `config/license.php`).
  - Format key offline: `YNKP-<base64url(json_payload)>.<base64url(ed25519_signature)>`.

## 2. Format Response Cek Lisensi (`POST https://yankep.or.id/api/licences`)
```json
{
  "license": "YNKP-LIVE-2026-001",
  "tenant_code": "RS-DEMO",
  "tenant_name": "RS Umum Nusantara",
  "max_user": 250,
  "current_user": 7,
  "valid_to": "2027-12-05"
}
```
- `LicenseService` mengirim header `X-API-KEY: <YANKEP_API_KEY>` (jika terkonfigurasi di `.env`) ke `POST https://yankep.or.id/api/licences`, lalu otomatis menormalisasi response di atas (termasuk kompatibilitas field `expires_at` / `max_users` / `active_users` maupun variasi penulisan `lisence` / `tenance_code` / `tenance_name`).
- **Blokir Login Saat `valid_to` Expired:** Baik di pengecekan online, offline Ed25519, maupun saat membaca cache Redis 24 jam, jika tanggal `valid_to` sudah lewat, `AuthService::attemptLogin()` (dan `LoginController::devQuickLogin()`) **otomatis menolak login seluruh user** dan mencatat `login.failed` (`reason = license_expired`) ke `audit.audit_events`.

## 3. Caching Redis 24 Jam, Refresh Tiap 1 Jam & Kuota User
- **Redis State (`his:license:state:{tenant_id}`):** Disimpan di Redis selama **24 jam** (`YANKEP_LICENSE_CACHE_HOURS=24`) berisi `valid`, `payload`, `active_users`, `max_users`, `remaining_seats`, `over_quota`, `synced_at`, `expires_cache_at`, dan `sync_error`.
- **Background Refresh Tiap 1 Jam:**
  - Scheduler (`routes/console.php`) menjalankan `php artisan license:sync` setiap jam (`->hourly()->withoutOverlapping()`).
  - Command melempar `RefreshTenantLicenseJob` (`TenantAwareJob`) ke antrean Redis untuk setiap tenant aktif, menghitung `active_users` (`master.users` dengan `is_active = true`), memverifikasi ke `POST https://yankep.or.id/api/licences` (menyertakan `active_users_count`), lalu memperbarui cache Redis 24 jam.
  - **Grace Period 24 Jam:** Jika `yankep.or.id` sedang tidak dapat dijangkau (timeout/5xx), lisensi valid di Redis tetap dipertahankan hingga sisa TTL 24 jam dengan mencatat `sync_error`. Jika server resmi menolak (`401`/`403`/`valid: false`), status langsung diubah tidak valid.
- **Auto-Refresh Saat Pembuatan User Baru:**
  - `UserManagementService::createUser()` memanggil `LicenseService::assertCanCreateUser()` sebelum menyimpan user (menolak jika `active_users >= max_users`), lalu segera memanggil `LicenseService::refreshAfterUserChange()` untuk memperbarui hitungan user di Redis secara real-time (dan melempar `RefreshTenantLicenseJob` di background bila mode online aktif).
  - **Keselamatan Klinis:** Kondisi `over_quota` tidak memaksa logout dokter/perawat yang sedang bertugas; sistem hanya memblokir penambahan user baru dan menampilkan peringatan di halaman lisensi.

## 4. Pengamanan Enterprise Healthcare
- **Anti-Spoofing Response Online (Ed25519 Signed Response):** Jika `YANKEP_LICENSE_REQUIRE_SIGNED_RESPONSE=true` (atau header `X-Yankep-Signature` dikirim oleh `yankep.or.id`), aplikasi memverifikasi tanda tangan Ed25519 atas `"{X-Yankep-Timestamp}.{raw_body}"` memakai `YANKEP_LICENSE_PUBLIC_KEY` dengan batas *timestamp skew* ±5 menit (`YANKEP_LICENSE_SIGNATURE_MAX_SKEW=300`).
- **Instance Fingerprint (`instance_id`):** Setiap heartbeat ke `POST https://yankep.or.id/api/licences` (dan response `GET /api/license/current-users`) menyertakan `instance_id` deterministik (atau `YANKEP_INSTANCE_ID` dari `.env`) untuk mendeteksi duplikasi server ilegal.
- **Peringatan H-14, Alert Navbar & Pemulihan Admin Tanpa SSH:** Saat status lisensi tidak valid (`valid = false`), navbar global menampilkan alert semantik rose **`Lisensi tidak aktif`** (mengarah ke `/admin/master/settings?group=system` untuk `role:admin` dan `/license/activate` untuk peran lain). Saat sisa masa berlaku `<= 14 hari` (`YANKEP_LICENSE_WARNING_DAYS=14`), banner peringatan otomatis tampil di workspace. Jika `valid_to` terlanjur expired (login ditutup), Admin RS tetap dapat memperbarui key lewat `POST /license/recover` di `/license/activate` menggunakan verifikasi `username + PIN + TOTP` Admin tanpa perlu akses SSH.

## 5. Aturan Validasi, Enforcement & Routes
- **Middleware `EnsureValidLicense`:** Aktif ketika `HIS_LICENSE_ENFORCED=true` (default `true` di `production`, `false` di `local`/`testing`). Membaca status langsung dari Redis tanpa HTTP call di request klinis.
- **Audit Trail:** Setiap aktivasi lisensi dicatat ke `audit.audit_events` (`license.activated`) beserta `max_users` & `active_users`.
- `GET /admin/master/settings?group=system` (`admin.master.settings.index`, `role:admin`) — Manajemen status & aktivasi lisensi terintegrasi di dalam **Pengaturan RS → Info Sistem & Lisensi**.
- `POST /admin/master/settings/license/activate` (`admin.master.settings.license.activate`, `role:admin`) — Verifikasi & aktivasi License Key langsung dari halaman Pengaturan RS.
- `GET /license/activate` (`license.activate`) — Halaman aktivasi/pemulihan mandiri (dipakai oleh `EnsureValidLicense` saat lisensi belum aktif dan pemulihan darurat saat login terkunci).
- `POST /license/activate` (`license.activate.store`, `role:admin`) — Verifikasi & aktivasi License Key pada halaman aktivasi mandiri.
- `POST /license/recover` (`license.recover`, `throttle:10,1`) — Pembaruan License Key darurat oleh Admin RS (verifikasi 3 faktor Admin) saat `valid_to` expired dan login terkunci.
- `GET /api/license/current-users` (`api.license.current-users`, `throttle:60,1`) — API *server-to-server* untuk dibaca oleh `yankep.or.id`.
  - **Pemisahan Kredensial (`.env`):** `YANKEP_LICENSE_KEY` (lisensi resmi) dan `YANKEP_API_KEY` (API key khusus server-to-server) disimpan terpisah di `.env`. License Key **ditolak** jika dipakai sebagai API key.
  - **Header Wajib:** `X-Tenant-Code: <kode_rs>` (atau subdomain RS) + `Authorization: Bearer <YANKEP_API_KEY>` (atau header `X-Api-Key` / `X-Yankep-Api-Key`).
  - **Query Opsional:** `?fresh=1` untuk memaksa hitung ulang langsung dari DB & memperbarui Redis.
  - **Privasi (Zero PII):** Hanya mengembalikan angka agregat (`active_users`, `inactive_users`, `total_users`, `max_users`, `remaining_seats`, `over_quota`, `roles_breakdown`, `synced_at`) — tidak pernah mengekspos nama/email/username staf maupun data pasien.
