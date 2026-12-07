# 06 — Manajemen `users` & `user_roles` oleh Admin (`IAM`)

Dokumen ini menjelaskan implementasi fitur manajemen akun staf (`master.users`) dan penugasan peran (`master.user_roles`) yang dikelola eksklusif oleh **`role:admin`** di modul `App\Modules\IAM`.

---

## 1. Cakupan Fitur & Kebijakan Domain

1. **No Hard Delete (Integritas RME & Audit):** Akun staf tidak pernah dihapus permanen (`DELETE`) karena berelasi dengan jejak rekam medis (`audit.audit_events`, `master.practitioners`, `clinical.*`, `billing.*`). Penghentian akses dilakukan lewat deaktivasi (`is_active = false`).
2. **Isolasi Multi-Tenant (PostgreSQL RLS + Validasi Tenant-Scoped):**
   - Validasi keunikan `email` & `username` menggunakan `Rule::unique(User::class, ...)->where('tenant_id', $tenantId)` (Model class, bukan string).
   - Validasi `role_ids.*` menggunakan `Rule::exists(Role::class, 'id')->where('tenant_id', $tenantId)` sehingga role lintas tenant selalu ditolak.
   - Setiap baris pivot `master.user_roles` menyertakan `id` UUID dan `tenant_id` di dalam `DB::transaction()`.
3. **Safeguard Anti-Self-Lockout & Last-Admin Guard:**
   - Admin tidak dapat menonaktifkan akun dirinya sendiri maupun mencabut role `admin` dari akun dirinya sendiri.
   - Sistem menolak penonaktifan atau pencabutan role `admin` jika target adalah satu-satunya akun `admin` aktif di tenant tersebut.
4. **Integrasi Kuota Lisensi (`yankep.or.id`):**
   - Pembuatan akun baru dan aktivasi kembali akun nonaktif (`is_active: false -> true`) wajib lolos `LicenseService::assertCanCreateUser()`.
   - Perubahan status aktif otomatis menyegarkan cache Redis (`his:license:state:{tenant_id}`) melalui `LicenseService::refreshAfterUserChange()`.
5. **Pemutusan Sesi Aktif:** `EnforceIdleTimeout` langsung memutus sesi (`Auth::logout()` + invalidate session) pada request berikutnya bila `is_active` berubah menjadi `false`.
6. **Badge Info Practitioner (Read-Only):** Halaman daftar staf menampilkan badge informasi *read-only* (`PPA: <Profesi> • <Spesialisasi>`) apabila akun terhubung ke `master.practitioners` melalui kontrak lintas modul `App\Modules\Master\Contracts\PractitionerLookupInterface` (tanpa mutasi lintas modul dan tanpa N+1 query).

---

## 2. Daftar Route Admin (`prefix: admin/iam`, `middleware: ['auth', 'role:admin']`)

| Method | URI | Route Name | Fungsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/iam/users` | `admin.iam.users.index` | Daftar akun staf (tabel ringkas per kolom + tombol `Kelola`) + filter (`q`, `role_id`, `status`) + KPI kuota lisensi + badge Practitioner |
| `POST` | `/admin/iam/users` | `admin.iam.users.store` | Tambah staf baru + assign `user_roles` awal + generate secret TOTP |
| `GET` | `/admin/iam/users/{user}` | `admin.iam.users.show` | Halaman terpisah kelola akun staf (ringkasan identitas, edit profil, kelola multi-role, reset PIN, unlock, reset TOTP, dan toggle status aktif) |
| `PUT` | `/admin/iam/users/{user}` | `admin.iam.users.update` | Edit profil (`name`, `email`, `username`) |
| `PUT` | `/admin/iam/users/{user}/roles` | `admin.iam.users.roles.sync` | Sinkronisasi atomik multi-role pada `master.user_roles` |
| `PATCH` | `/admin/iam/users/{user}/toggle-status` | `admin.iam.users.toggle-status` | Aktifkan / nonaktifkan akun (`is_active`) |
| `POST` | `/admin/iam/users/{user}/reset-pin` | `admin.iam.users.reset-pin` | Reset PIN (validasi `PinPolicyService`) + bersihkan lockout |
| `POST` | `/admin/iam/users/{user}/unlock` | `admin.iam.users.unlock` | Buka kunci lockout tanpa mereset secret TOTP |
| `POST` | `/admin/iam/users/{user}/reset-totp` | `admin.iam.users.reset-totp` | Reset secret Google Authenticator TOTP & recovery codes |

---

## 3. Audit Events (`audit.audit_events`)

Seluruh mutasi dicatat secara *append-only* via `AuditEventLoggerInterface` dengan enum `AuthEventType`:
- `iam.user.created`, `iam.user.updated`, `iam.user_roles.synced`, `iam.user.status_changed`, `iam.user.pin_reset`, `iam.user.unlocked`, `auth.totp.reset`.

---

## 4. Verifikasi Otomatis

Teruji di `tests/Feature/UserAndUserRoleManagementTest.php`:
- Filter pencarian/status & badge read-only `Practitioner`.
- Edit profil, validasi duplikat, dan sinkronisasi atomik `master.user_roles` + audit log.
- Self-Admin Guard, Self-Deactivation Guard, dan Last-Admin Guard.
- Toggle status + pemutusan sesi aktif + penegakan kuota seat lisensi `yankep.or.id`.
- Reset PIN (`PinPolicyService`) dan Unlock terpisah tanpa mereset TOTP.
- Otorisasi non-admin (`403`) dan isolasi Multi-Tenant RLS (Tenant A vs Tenant B).
