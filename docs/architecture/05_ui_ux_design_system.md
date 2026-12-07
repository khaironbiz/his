# 05 — UI/UX Design System (Modern, Futuristik, Responsif & Ringan)

**Stack UI:** Blade Components + Tailwind CSS (Vite tree-shaken) + Alpine.js (~15 KB gzip) + Inline SVG Icons (Lucide/Heroicons).

## 1. Arah Visual (*Neo-Medical Minimalism*)
Tampilan klinis modern yang bersih, presisi, futuristik, dan nyaman dipakai shift panjang (termasuk jaga malam IGD/ICU/Farmasi):

- **Dual Theme (Default Config + Toggle di Topbar Semua Halaman):**
  - **Hierarki Tema:** `localStorage` (pilihan user, jika diizinkan) → `master.tenant_settings` (`ui.default_theme`: `light|dark|system`, `ui.allow_user_theme_toggle`: `true|false`).
  - **Toggle Global:** Diletakkan di topbar layout utama (`resources/views/layouts/app.blade.php`) sehingga otomatis muncul di setiap halaman tanpa duplikasi kode.
  - **Anti-FOUC:** Pasang inline script ringan di `<head>` sebelum CSS untuk menerapkan class `dark` agar tidak terjadi kedip putih saat navigasi halaman.
  - **Light (Default Siang):** Canvas `#F8FAFC` (`slate-50`), Card `#FFFFFF` + border tipis `slate-200/80`, Accent Cyan/Sky (`#0EA5E9` / `#06B6D4`), Teks `slate-900`.
  - **Dark (Shift Malam):** Canvas `#0B1120`, Surface `#111827/90`, Subtle luminous border `slate-800`, Accent Neon Cyan/Emerald, Glassmorphism (`backdrop-blur-md`) **hanya** pada topbar & modal (bukan pada tabel panjang agar GPU tetap ringan).
- **Semantic Clinical Safety Colors (Wajib Konsisten):**
  - **Critical / High-Alert / Alergi / Stop Obat:** Rose (`rose-500` / `rose-600`)
  - **Warning / LASA / Triase Kuning / Pending:** Amber (`amber-500`)
  - **Verified / Normal / Posted / Available:** Emerald (`emerald-500`)
  - **Primary Action / Active Encounter / Info:** Sky/Cyan (`sky-500` / `cyan-500`)
- **Tipografi:** `Plus Jakarta Sans` atau `Inter` untuk UI; `JetBrains Mono` dengan `tabular-nums` untuk MRN, dosis obat, tanda vital, nomor invoice, dan angka akuntansi agar kolom selalu sejajar.

## 2. Ergonomi UX & Alur Kerja Cepat (Rumah Sakit)
- **App Shell Adaptif:** Collapsible Sidebar (desktop) → Off-canvas Drawer (tablet/mobile), **Multi-Hospital Tenant Switcher** (pindah RS via one-time handoff token untuk dokter/staf dengan `GlobalIdentity` aktif di >1 RS), **Active Role Switcher** (dropdown pindah peran kerja untuk akun multi-role yang sekaligus membatasi menu sidebar dan akses route `role:*` hanya ke peran aktif), **Accordion Grup Navigasi**, Sticky Topbar dengan indikator tenant & peran aktif, toggle Light/Dark, dan **Command Palette (`Ctrl+K`)** berbasis Alpine.js untuk pencarian cepat menu peran aktif, berpindah peran, serta berpindah RS via keyboard.
- **Role-Focused Workspace:** Menu & widget dashboard disesuaikan per role (Dokter: antrean & split-view SOAP; Perawat: e-MAR & vital signs; Apoteker: antrean telaah & double-check; Kasir: shift & split billing; Akuntansi: jurnal & aging).
- **Zero-Friction Forms:**
  - Keyboard-friendly (`Tab` order rapi, `Ctrl+S` simpan, `Esc` tutup modal/drawer).
  - Gunakan **Slide-over Drawer** untuk preview/edit cepat (detail pasien, alergi, klarifikasi resep) tanpa kehilangan konteks daftar utama.
  - Inline error validation + `old()` state retention agar input klinis tidak pernah hilang saat gagal validasi.
  - Banner **Alergi & High-Alert** selalu *pinned* di bagian atas form peresepan/asuhan.

## 3. Responsif (Desktop, Tablet Visite & Mobile)
- **Desktop (`lg` / `xl`):** Split-view workspace (contoh: form CPPT SOAP di kiri, panel ringkasan alergi + tanda vital + riwayat obat *sticky* di kanan).
- **Tablet (`md` — Visite Dokter/Perawat):** Sidebar *auto-collapse*, tombol & input memiliki touch target minimal `44×44px`.
- **Mobile (`<md`):** Layout *single-column*, tabel operasional mendukung *card-stack view* atau horizontal scroll halus dengan kolom identitas *sticky*.

## 4. Aturan Performa ("Ringan & Cepat")
- **Zero Bloat:** Dilarang menambah framework JS berat (jQuery, Bootstrap JS, library chart/UI raksasa). Semua interaktivitas memakai **Alpine.js** + native browser API (`fetch`, `AbortController`, *debounce* 250–300 ms untuk *autocomplete* ICD-10/SNOMED/KFA).
- **Server-Rendered First:** HTML awal dirender langsung oleh Blade di FrankenPHP worker (TTFB cepat, hemat memori client).
- **Micro-Interactions Hemat CPU:** Gunakan transisi CSS ringan (`transition-colors`, `transition-transform duration-150`), hindari animasi berat dan hormati `prefers-reduced-motion`.
- **Komponen Blade Terpusat (`resources/views/components/ui/`):**
  `card`, `stat-card`, `badge`, `button`, `input`, `select-async` (autocomplete), `table`, `modal`, `drawer`, `toast`, `sweetalert`, `alert-clinical`, `command-palette`.
- **Notifikasi Global SweetAlert2 (`<x-ui.sweetalert />` & `window.hisAlert`):**
  - Bundled lokal via Vite (`sweetalert2`, tanpa CDN eksternal) dengan dukungan otomatis tema **Light/Dark** (*Neo-Medical Minimalism*) dan warna tombol semantik klinis (Emerald=Sukses, Rose=Gagal, Amber=Peringatan, Sky=Info).
  - Otomatis membaca flash session Laravel (`status`, `success`, `error`, `warning`, `info`) serta error validasi (`$errors`) pada layout utama (`resources/views/layouts/app.blade.php`) dan halaman login (`login.blade.php`).
  - Menyediakan helper JS global `window.hisAlert` (`success`, `error`, `warning`, `info`, `toast`, `confirm`) untuk aksi interaktif sisi klien.
