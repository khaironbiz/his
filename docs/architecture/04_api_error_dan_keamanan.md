# 04 — Web/Blade, API, Error Handling, Transaksi ACID & Keamanan

## 1. Standar Web (Blade) & API Layer HTTP
- **Route Naming:** Wajib diawali prefix role `<role>.<module>.<action>` di `Routes/web.php` (halaman Blade) dan `Routes/api.php` (AJAX *autocomplete* ICD-10/KFA/pasien & bridging eksternal).
- **Web/Blade Flow (PRG & CSRF):**
  - Gunakan session guard berbasis cookie (driver `redis`) dengan proteksi `@csrf` di setiap form.
  - Terapkan pola **Post-Redirect-Get (PRG)** pada mutasi data + flash message (`session()->flash(...)`).
  - Interaktivitas klien (form racikan dinamis, modal konfirmasi *double-check*, *autocomplete*) menggunakan **Alpine.js** + endpoint JSON ringan.
- **Validasi (`FormRequest`):** Selalu gunakan explicit schema pada rule database (`exists:procurement.inventory_items,id`, `unique:clinical.patients,mrn,...` scoped per `tenant_id`).
- **DTO & Response:** Controller memetakan input tervalidasi ke `readonly DTO` (`Domain/DTOs/`), mendelegasikan ke `Service`, dan mengembalikan `View`/`RedirectResponse` (web) atau `JsonResource` (AJAX/API).

## 2. Integritas Transaksi ACID & Error Handling
- **Atomic Critical Flows:** Seluruh alur kritis lintas modul wajib dibungkus dalam `DB::transaction()`:
  1. Pemotongan stok FEFO (`procurement.fn_deduct_stock_fefo` dengan `FOR UPDATE` row locking — melempar exception jika `qty_needed <= 0` atau stok tidak mencukupi / kedaluwarsa).
  2. Pencatatan `pharmacy.medication_dispenses` & `medication_dispense_items`.
  3. Event *auto-billing* (`billing.charge_items`).
  4. Event jurnal COGS (`accounting.journal_entries` & `journal_lines`).
- **Database-Level Guardrails:**
  - Keseimbangan jurnal (`SUM(debit) = SUM(credit)` & `total_debit > 0`) dijaga oleh *Deferred Constraint Trigger* `trg_validate_journal_lines_balance` saat `COMMIT`. Jika tidak seimbang, transaksi otomatis *rollback*.
  - Stok negatif dicegah oleh fungsi PL/pgSQL FEFO sebelum *commit*.

## 3. Autentikasi Wajib (Username + PIN + Google Authenticator TOTP)
- **Kredensial Login:** Wajib memverifikasi `username` (scoped per `tenant_id`) + `PIN` (minimal 6 digit, tolak pola lemah seperti `123456`/`000000`/tanggal lahir, di-hash Argon2id/Bcrypt ke `pin_hash`) + **6-digit OTP Google Authenticator** (TOTP RFC 6238, 30s period, window ±1, menggunakan `pragmarx/google2fa` / `otphp`).
- **Penyimpanan Secret:** `totp_secret_encrypted` dan `recovery_codes_encrypted` (sekali pakai) wajib dienkripsi *at-rest* (`Crypt::encryptString`).
- **Anti-Replay OTP:** Simpan kombinasi OTP terpakai di Redis (`totp_used:{user_id}:{code}`, TTL 60 detik) agar 1 kode OTP tidak dapat digunakan ulang dalam window yang sama.
- **Proteksi Brute-Force & Pesan Generik:** Rate limiting Redis per `(tenant_id, username)` dan IP + *lockout* otomatis setelah 5× gagal (`failed_login_attempts` / `locked_until`). Selalu tampilkan pesan error generik (*"Username, PIN, atau OTP tidak valid"*) tanpa membedakan faktor mana yang salah.
- **Keamanan Session (*Shared Workstation* RS):** Panggil `session()->regenerate()` saat login, gunakan cookie `HttpOnly`, `Secure`, `SameSite=Lax`, serta terapkan **idle session timeout** (15–30 menit tidak aktif → otomatis lock/logout).
- **Re-verifikasi PIN Aksi Kritis:** Aksi berisiko tinggi (*double-check* obat *high-alert*, *stop obat*, *void* invoice, *hard-close* periode akuntansi) wajib meminta input ulang PIN sebagai verifikasi tanda tangan elektronik internal.
- **Onboarding & Reset:** User baru / pasca-reset Admin (jika HP hilang) wajib scan QR Google Authenticator dan memverifikasi 1 kode OTP sebelum `totp_confirmed_at` aktif. Semua event login sukses/gagal/lockout/reset wajib dicatat ke `audit.audit_events`.

## 4. Keamanan Multi-Tenant & Audit Trail (UU PDP / Kemenkes)
1. **Primary Key UUID (`gen_random_uuid()`):** Mencegah enumerasi ID lintas tenant dan aman untuk sinkronisasi eksternal (SATUSEHAT / BPJS).
2. **Isolasi Worker FrankenPHP / Octane:**
   - `SetTenantContext` dan setiap Queue Job **wajib** mereset `app.current_tenant_id` (`''`) dan `app()->forgetInstance('current_tenant_id')` di blok `finally` untuk mencegah kebocoran konteks saat exception terjadi.
   - PgBouncer wajib `pool_mode = session` dengan `server_reset_query = DISCARD ALL`.
3. **Least-Privilege DB User (`his_app_user`):**
   - `NOSUPERUSER NOCREATEDB NOCREATEROLE` agar `ENABLE` & `FORCE ROW LEVEL SECURITY` tidak pernah terlewati.
   - Schema `audit` hanya mendapat `SELECT, INSERT` (append-only; `UPDATE`/`DELETE` ditolak di level PostgreSQL).
4. **Provenance & Access Audit:**
   - Gunakan trait `RecordProvenance` (`app/Shared/Traits/RecordProvenance.php`) untuk mencatat perubahan data klinis secara append-only ke `audit.provenances`, `audit.provenance_targets`, dan `audit.provenance_agents`.
   - Catat akses baca/ekspor data sensitif pasien ke `audit.audit_events`.

## 5. Standar Verifikasi & Testing (Pest)
Setiap modul dan alur kritis wajib memiliki **Pest Feature Tests** yang memverifikasi:
- **Isolasi Multi-Tenant RLS:** Request/query dari *Tenant A* tidak dapat membaca, mengubah, atau menghapus data milik *Tenant B* (baik via Eloquent maupun raw SQL).
- **ACID Rollback:** Kegagalan pada salah satu tahap (mis. stok FEFO kurang atau jurnal tidak seimbang) membatalkan seluruh perubahan stok, dispense, billing, dan jurnal secara utuh.
- **Role Authorization:** Endpoint role tertentu menolak akses dari role yang tidak berwenang.
