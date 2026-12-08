<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Master\Domain\DTOs\SettingDefinitionDto;
use App\Modules\Master\Domain\Enums\TenantSettingGroup;
use App\Modules\Master\Domain\Enums\TenantSettingValueType;
use App\Modules\Master\Support\UiColorPalette;
use Illuminate\Validation\Rule;

/**
 * Schema-driven registry of all hospital settings managed in `master.tenant_settings`.
 *
 * Guarantees type safety, strict validation guardrails, secret encryption flags,
 * and absolute protection of system-locked keys (e.g. `license.*`, `system.*`).
 */
final class TenantSettingRegistry
{
    /**
     * Key prefixes that MUST NEVER be modified or deleted through the Tenant Settings service/UI.
     *
     * @var array<int, string>
     */
    public const SYSTEM_LOCKED_PREFIXES = [
        'license.',
        'system.',
    ];

    /**
     * @var array<string, SettingDefinitionDto>|null
     */
    private ?array $definitions = null;

    /**
     * @return array<string, SettingDefinitionDto>
     */
    public function all(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $items = [
            // =========================================================================
            // 1. HOSPITAL — Profil & Kop Surat RS
            // =========================================================================
            new SettingDefinitionDto(
                key: 'hospital.display_name',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Nama Resmi Rumah Sakit (Kop Surat)',
                description: 'Nama resmi yang ditampilkan pada kop resep, faktur billing, resume medis, dan dokumen cetak.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:180'],
                placeholder: 'RS Umum Daerah Nusantara',
                tenantAttributeFallback: 'name',
            ),
            new SettingDefinitionDto(
                key: 'hospital.tagline',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Subjudul / Tagline Kop Surat',
                description: 'Baris subjudul opsional di bawah nama RS pada kop dokumen cetak (mis. Terakreditasi Paripurna).',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:180'],
                placeholder: 'Terakreditasi Paripurna KARS / STARKES',
            ),
            new SettingDefinitionDto(
                key: 'hospital.class',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Kelas Fasilitas Kesehatan',
                description: 'Klasifikasi kelas rumah sakit atau fasilitas layanan kesehatan sesuai izin operasional Kemenkes.',
                type: TenantSettingValueType::ENUM,
                default: 'C',
                rules: ['required', Rule::in(['A', 'B', 'C', 'D', 'KLINIK'])],
                options: [
                    'A' => 'RS Kelas A',
                    'B' => 'RS Kelas B',
                    'C' => 'RS Kelas C',
                    'D' => 'RS Kelas D',
                    'KLINIK' => 'Klinik Utama / Pratama',
                ],
            ),
            new SettingDefinitionDto(
                key: 'hospital.kemkes_code',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Kode Fasyankes Kemenkes (RS Online)',
                description: 'Kode 7 digit registrasi rumah sakit dari Direktorat Jenderal Pelayanan Kesehatan Kemenkes.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]*$/'],
                placeholder: '3171012',
            ),
            new SettingDefinitionDto(
                key: 'hospital.address',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Alamat Lengkap RS',
                description: 'Alamat fisik lengkap untuk kop surat, resep elektronik, dan faktur pajak/billing.',
                type: TenantSettingValueType::TEXT,
                default: '',
                rules: ['nullable', 'string', 'max:500'],
                placeholder: 'Jl. Kesehatan No. 10, Jakarta Pusat 10430',
            ),
            new SettingDefinitionDto(
                key: 'hospital.phone',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Nomor Telepon / Call Center',
                description: 'Nomor telepon utama RS yang tercantum pada kop dokumen cetak.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:48'],
                placeholder: '(021) 555-0199',
            ),
            new SettingDefinitionDto(
                key: 'hospital.email',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Email Resmi RS',
                description: 'Alamat email resmi korespondensi administrasi rumah sakit.',
                type: TenantSettingValueType::EMAIL,
                default: '',
                rules: ['nullable', 'email', 'max:120'],
                placeholder: 'humas@rs-nusantara.go.id',
            ),
            new SettingDefinitionDto(
                key: 'hospital.website',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Website Resmi RS',
                description: 'URL portal publik rumah sakit (opsional).',
                type: TenantSettingValueType::URL,
                default: '',
                rules: ['nullable', 'url', 'max:180'],
                placeholder: 'https://rs-nusantara.go.id',
            ),
            new SettingDefinitionDto(
                key: 'hospital.npwp',
                group: TenantSettingGroup::HOSPITAL,
                label: 'NPWP Rumah Sakit',
                description: 'Nomor Pokok Wajib Pajak untuk keperluan faktur tagihan korporasi & pengadaan PBF.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:32'],
                placeholder: '01.234.567.8-012.000',
            ),
            new SettingDefinitionDto(
                key: 'hospital.director_name',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Nama Direktur / Penanggung Jawab',
                description: 'Nama lengkap beserta gelar pimpinan RS untuk penandatanganan dokumen resmi & BAP.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:160'],
                placeholder: 'dr. Budi Santoso, MARS',
            ),
            new SettingDefinitionDto(
                key: 'hospital.document_footer',
                group: TenantSettingGroup::HOSPITAL,
                label: 'Catatan Kaki (Footer) Dokumen Cetak',
                description: 'Teks footer standar yang dicetak pada bagian bawah kwitansi, resep, dan surat keterangan.',
                type: TenantSettingValueType::TEXT,
                default: 'Dokumen ini dicetak secara elektronik melalui SIMRS dan sah tanpa tanda tangan basah.',
                rules: ['nullable', 'string', 'max:300'],
            ),

            // =========================================================================
            // 2. UI — Tampilan & UX Neo-Medical
            // =========================================================================
            new SettingDefinitionDto(
                key: 'ui.color_preset',
                group: TenantSettingGroup::UI,
                label: 'Palet Warna Tampilan Website',
                description: 'Pilih tema warna elegan bawaan atau mode Kustom untuk menyesuaikan identitas visual RS. Warna semantik klinis (Rose/Amber/Emerald) tetap terjaga.',
                type: TenantSettingValueType::ENUM,
                default: UiColorPalette::DEFAULT_PRESET,
                rules: ['sometimes', 'required', Rule::in(UiColorPalette::validPresetKeys())],
                options: UiColorPalette::selectOptions(),
            ),
            new SettingDefinitionDto(
                key: 'ui.custom_primary_color',
                group: TenantSettingGroup::UI,
                label: 'Warna Utama Kustom (Light Mode)',
                description: 'Warna utama tombol, navigasi aktif, dan aksen merek pada mode terang (format HEX #RRGGBB). Aktif saat palet diset ke Kustom.',
                type: TenantSettingValueType::COLOR,
                default: UiColorPalette::DEFAULT_PRIMARY_HEX,
                rules: ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                placeholder: '#0284C7',
            ),
            new SettingDefinitionDto(
                key: 'ui.custom_accent_color',
                group: TenantSettingGroup::UI,
                label: 'Warna Aksen Kustom (Dark Mode & Gradien)',
                description: 'Warna aksen sekunder untuk gradien logo dan tombol/sorotan pada mode gelap (format HEX #RRGGBB). Aktif saat palet diset ke Kustom.',
                type: TenantSettingValueType::COLOR,
                default: UiColorPalette::DEFAULT_ACCENT_HEX,
                rules: ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                placeholder: '#06B6D4',
            ),
            new SettingDefinitionDto(
                key: 'ui.light_bg_preset',
                group: TenantSettingGroup::UI,
                label: 'Warna Latar Belakang Website (Light Mode)',
                description: 'Pilih nuansa latar belakang kanvas aplikasi saat Light Mode aktif, atau pilih Kustom untuk warna HEX sendiri. Tidak memengaruhi Dark Mode.',
                type: TenantSettingValueType::ENUM,
                default: UiColorPalette::DEFAULT_LIGHT_BG_PRESET,
                rules: ['sometimes', 'required', Rule::in(UiColorPalette::validLightBgPresetKeys())],
                options: UiColorPalette::lightBgSelectOptions(),
            ),
            new SettingDefinitionDto(
                key: 'ui.custom_light_bg_color',
                group: TenantSettingGroup::UI,
                label: 'Warna Latar Belakang Kustom (Light Mode)',
                description: 'Warna latar belakang kustom kanvas aplikasi pada Light Mode (format HEX #RRGGBB). Disarankan warna cerah/pastel agar teks dan kartu tetap kontras.',
                type: TenantSettingValueType::COLOR,
                default: UiColorPalette::DEFAULT_LIGHT_BG_HEX,
                rules: ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                placeholder: '#F8FAFC',
            ),
            new SettingDefinitionDto(
                key: 'ui.sidebar_bg_preset',
                group: TenantSettingGroup::UI,
                label: 'Warna Sidebar Navigasi (Light Mode)',
                description: 'Pilih gaya sidebar terang lembut atau sidebar gelap eksekutif (teks & ikon otomatis menyesuaikan kontras), atau Kustom HEX.',
                type: TenantSettingValueType::ENUM,
                default: UiColorPalette::DEFAULT_SIDEBAR_BG_PRESET,
                rules: ['sometimes', 'required', Rule::in(UiColorPalette::validSidebarBgPresetKeys())],
                options: UiColorPalette::sidebarBgSelectOptions(),
            ),
            new SettingDefinitionDto(
                key: 'ui.custom_sidebar_bg_color',
                group: TenantSettingGroup::UI,
                label: 'Warna Sidebar Kustom (HEX)',
                description: 'Warna kustom latar belakang sidebar navigasi pada Light Mode (format HEX #RRGGBB). Kontras teks otomatis beralih terang jika warna gelap.',
                type: TenantSettingValueType::COLOR,
                default: UiColorPalette::DEFAULT_SIDEBAR_BG_HEX,
                rules: ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                placeholder: '#FFFFFF',
            ),
            new SettingDefinitionDto(
                key: 'ui.card_bg_preset',
                group: TenantSettingGroup::UI,
                label: 'Warna Permukaan Card (Light Mode)',
                description: 'Pilih warna permukaan kartu konten & KPI pada Light Mode, atau Kustom HEX.',
                type: TenantSettingValueType::ENUM,
                default: UiColorPalette::DEFAULT_CARD_BG_PRESET,
                rules: ['sometimes', 'required', Rule::in(UiColorPalette::validCardBgPresetKeys())],
                options: UiColorPalette::cardBgSelectOptions(),
            ),
            new SettingDefinitionDto(
                key: 'ui.custom_card_bg_color',
                group: TenantSettingGroup::UI,
                label: 'Warna Card Kustom (HEX)',
                description: 'Warna kustom permukaan kartu pada Light Mode (format HEX #RRGGBB). Disarankan warna putih atau pastel sangat terang.',
                type: TenantSettingValueType::COLOR,
                default: UiColorPalette::DEFAULT_CARD_BG_HEX,
                rules: ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
                placeholder: '#FFFFFF',
            ),
            new SettingDefinitionDto(
                key: 'ui.default_theme',
                group: TenantSettingGroup::UI,
                label: 'Tema Bawaan Workspace',
                description: 'Tema awal saat staf membuka aplikasi sebelum memilih preferensi pribadi di browser.',
                type: TenantSettingValueType::ENUM,
                default: 'light',
                rules: ['required', Rule::in(['light', 'dark', 'system'])],
                options: [
                    'light' => 'Light Mode (Klinis Cerah)',
                    'dark' => 'Dark Mode (Shift Malam)',
                    'system' => 'Ikuti Preferensi OS',
                ],
                configFallbackKey: 'his.ui.default_theme',
                legacyTenantSettingsPath: 'ui.default_theme',
            ),
            new SettingDefinitionDto(
                key: 'ui.allow_user_theme_toggle',
                group: TenantSettingGroup::UI,
                label: 'Izinkan Staf Mengganti Tema (Light/Dark)',
                description: 'Jika dinonaktifkan, seluruh workstation RS dikunci pada tema bawaan di atas.',
                type: TenantSettingValueType::BOOLEAN,
                default: true,
                rules: ['required', 'boolean'],
                configFallbackKey: 'his.ui.allow_user_theme_toggle',
                legacyTenantSettingsPath: 'ui.allow_user_theme_toggle',
            ),
            new SettingDefinitionDto(
                key: 'ui.compact_table_density',
                group: TenantSettingGroup::UI,
                label: 'Mode Tabel Padat (Compact Density)',
                description: 'Mengurangi padding baris tabel data klinis & ERP untuk layar monitor beresolusi rendah.',
                type: TenantSettingValueType::BOOLEAN,
                default: false,
                rules: ['required', 'boolean'],
            ),
            new SettingDefinitionDto(
                key: 'ui.date_format',
                group: TenantSettingGroup::UI,
                label: 'Format Tanggal Tampilan',
                description: 'Format standar tanggal pada tabel kunjungan, resep, dan laporan.',
                type: TenantSettingValueType::ENUM,
                default: 'd/m/Y',
                rules: ['required', Rule::in(['d/m/Y', 'd M Y', 'Y-m-d'])],
                options: [
                    'd/m/Y' => '31/12/2026 (DD/MM/YYYY)',
                    'd M Y' => '31 Des 2026 (DD Mon YYYY)',
                    'Y-m-d' => '2026-12-31 (ISO-8601)',
                ],
            ),

            // =========================================================================
            // 3. SECURITY — Keamanan Workstation & Auth 3-Faktor
            // =========================================================================
            new SettingDefinitionDto(
                key: 'security.idle_timeout_minutes',
                group: TenantSettingGroup::SECURITY,
                label: 'Batas Idle Timeout Workstation',
                description: 'Durasi tidak aktif sebelum sesi staf otomatis logout demi keamanan data RME di komputer bersama.',
                type: TenantSettingValueType::INTEGER,
                default: 20,
                rules: ['required', 'integer', 'min:5', 'max:120'],
                unit: 'menit',
                configFallbackKey: 'his.auth.idle_timeout_minutes',
            ),
            new SettingDefinitionDto(
                key: 'security.max_failed_attempts',
                group: TenantSettingGroup::SECURITY,
                label: 'Batas Percobaan Login Gagal (Lockout)',
                description: 'Jumlah kegagalan PIN/TOTP berturut-turut sebelum akun dikunci otomatis.',
                type: TenantSettingValueType::INTEGER,
                default: 5,
                rules: ['required', 'integer', 'min:3', 'max:10'],
                unit: 'kali',
                configFallbackKey: 'his.auth.max_failed_attempts',
            ),
            new SettingDefinitionDto(
                key: 'security.lockout_minutes',
                group: TenantSettingGroup::SECURITY,
                label: 'Durasi Penguncian Akun (Lockout)',
                description: 'Lamanya akun terkunci setelah melampaui batas percobaan login gagal.',
                type: TenantSettingValueType::INTEGER,
                default: 15,
                rules: ['required', 'integer', 'min:5', 'max:60'],
                unit: 'menit',
                configFallbackKey: 'his.auth.lockout_minutes',
            ),
            new SettingDefinitionDto(
                key: 'security.pin_min_length',
                group: TenantSettingGroup::SECURITY,
                label: 'Panjang Minimum PIN Staf',
                description: 'Jumlah digit angka minimum yang wajib dipenuhi saat pembuatan atau reset PIN staf.',
                type: TenantSettingValueType::INTEGER,
                default: 6,
                rules: ['required', 'integer', 'min:6', 'max:12'],
                unit: 'digit',
                configFallbackKey: 'his.auth.pin_min_length',
            ),

            // =========================================================================
            // 4. CLINICAL — Kebijakan Klinis & RME
            // =========================================================================
            new SettingDefinitionDto(
                key: 'clinical.cppt_require_dpjp_verification',
                group: TenantSettingGroup::CLINICAL,
                label: 'Wajib Verifikasi DPJP pada CPPT PPA',
                description: 'CPPT yang ditulis Perawat/PPA lain berstatus preliminary sampai diverifikasi Dokter DPJP (standar STARKES).',
                type: TenantSettingValueType::BOOLEAN,
                default: true,
                rules: ['required', 'boolean'],
            ),
            new SettingDefinitionDto(
                key: 'clinical.cppt_dpjp_sla_hours',
                group: TenantSettingGroup::CLINICAL,
                label: 'Target SLA Verifikasi DPJP',
                description: 'Batas waktu target verifikasi CPPT oleh DPJP (umumnya 1×24 jam untuk akreditasi RS).',
                type: TenantSettingValueType::INTEGER,
                default: 24,
                rules: ['required', 'integer', 'min:1', 'max:72'],
                unit: 'jam',
            ),
            new SettingDefinitionDto(
                key: 'clinical.default_slot_minutes',
                group: TenantSettingGroup::CLINICAL,
                label: 'Durasi Slot Janji Temu Default',
                description: 'Durasi bawaan per slot poliklinik saat generator slot dijalankan.',
                type: TenantSettingValueType::INTEGER,
                default: 15,
                rules: ['required', 'integer', 'min:5', 'max:120'],
                unit: 'menit',
            ),
            new SettingDefinitionDto(
                key: 'clinical.vital_critical_alert_enabled',
                group: TenantSettingGroup::CLINICAL,
                label: 'Aktifkan Auto-Flag Kritis Tanda Vital (LOINC)',
                description: 'Tampilkan peringatan visual Rose secara otomatis bila hasil tanda vital melewati ambang kritis.',
                type: TenantSettingValueType::BOOLEAN,
                default: true,
                rules: ['required', 'boolean'],
            ),

            // =========================================================================
            // 5. PHARMACY — Kebijakan Farmasi & FEFO
            // =========================================================================
            new SettingDefinitionDto(
                key: 'pharmacy.require_high_alert_double_check',
                group: TenantSettingGroup::PHARMACY,
                label: 'Wajib Double-Check Obat High-Alert (LASA/HAM)',
                description: 'Mewajibkan verifikasi apoteker kedua sebelum penyerahan obat berkategori High-Alert.',
                type: TenantSettingValueType::BOOLEAN,
                default: true,
                rules: ['required', 'boolean'],
            ),
            new SettingDefinitionDto(
                key: 'pharmacy.fefo_near_expiry_days',
                group: TenantSettingGroup::PHARMACY,
                label: 'Ambang Peringatan Near-Expiry FEFO',
                description: 'Jumlah hari sebelum tanggal kedaluwarsa batch obat ditandai kuning (Amber) pada stok gudang & farmasi.',
                type: TenantSettingValueType::INTEGER,
                default: 90,
                rules: ['required', 'integer', 'min:30', 'max:365'],
                unit: 'hari',
            ),
            new SettingDefinitionDto(
                key: 'pharmacy.prescription_validity_days',
                group: TenantSettingGroup::PHARMACY,
                label: 'Masa Berlaku Resep Rawat Jalan',
                description: 'Batas hari sejak resep dibuat hingga masih dapat dilayani oleh Instalasi Farmasi.',
                type: TenantSettingValueType::INTEGER,
                default: 3,
                rules: ['required', 'integer', 'min:1', 'max:30'],
                unit: 'hari',
            ),
            new SettingDefinitionDto(
                key: 'pharmacy.allow_dispense_expired_batch',
                group: TenantSettingGroup::PHARMACY,
                label: 'Izinkan Dispense Batch Kedaluwarsa',
                description: 'Sangat disarankan tetap NONAKTIF demi keselamatan pasien (patient safety).',
                type: TenantSettingValueType::BOOLEAN,
                default: false,
                rules: ['required', 'boolean'],
            ),

            // =========================================================================
            // 6. FINANCE — Billing & Akuntansi ERP
            // =========================================================================
            new SettingDefinitionDto(
                key: 'billing.tax_ppn_rate',
                group: TenantSettingGroup::FINANCE,
                label: 'Tarif PPN Default (%)',
                description: 'Persentase PPN default untuk item non-bebas pajak pada billing dan pengadaan.',
                type: TenantSettingValueType::FLOAT,
                default: 11.0,
                rules: ['required', 'numeric', 'min:0', 'max:20'],
                unit: '%',
            ),
            new SettingDefinitionDto(
                key: 'billing.invoice_due_days',
                group: TenantSettingGroup::FINANCE,
                label: 'Jatuh Tempo Faktur Penjamin / Korporasi',
                description: 'Jumlah hari jatuh tempo default sejak faktur diterbitkan.',
                type: TenantSettingValueType::INTEGER,
                default: 7,
                rules: ['required', 'integer', 'min:0', 'max:90'],
                unit: 'hari',
            ),
            new SettingDefinitionDto(
                key: 'billing.allow_partial_payment',
                group: TenantSettingGroup::FINANCE,
                label: 'Izinkan Pembayaran Parsial / Split Payment',
                description: 'Mengizinkan kasir menerima pembayaran bertahap atau kombinasi metode bayar (tunai/QRIS/penjamin).',
                type: TenantSettingValueType::BOOLEAN,
                default: true,
                rules: ['required', 'boolean'],
            ),
            new SettingDefinitionDto(
                key: 'accounting.default_cogs_coa',
                group: TenantSettingGroup::FINANCE,
                label: 'Kode Akun COA Beban Pokok (COGS Farmasi)',
                description: 'Kode akun debit otomatis saat jurnal COGS diposting dari event dispense farmasi.',
                type: TenantSettingValueType::STRING,
                default: '5101',
                rules: ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9.-]+$/'],
                placeholder: '5101',
            ),
            new SettingDefinitionDto(
                key: 'accounting.default_inventory_coa',
                group: TenantSettingGroup::FINANCE,
                label: 'Kode Akun COA Persediaan Farmasi',
                description: 'Kode akun kredit otomatis persediaan saat pemotongan stok FEFO.',
                type: TenantSettingValueType::STRING,
                default: '1301',
                rules: ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9.-]+$/'],
                placeholder: '1301',
            ),
            new SettingDefinitionDto(
                key: 'accounting.default_ar_coa',
                group: TenantSettingGroup::FINANCE,
                label: 'Kode Akun COA Piutang Pasien / Penjamin',
                description: 'Kode akun piutang default untuk tagihan BPJS, asuransi swasta, dan korporasi.',
                type: TenantSettingValueType::STRING,
                default: '1103',
                rules: ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9.-]+$/'],
                placeholder: '1103',
            ),
            new SettingDefinitionDto(
                key: 'accounting.default_cash_coa',
                group: TenantSettingGroup::FINANCE,
                label: 'Kode Akun COA Kas / Bank Penerimaan',
                description: 'Kode akun kas default saat kasir mencatat pelunasan faktur.',
                type: TenantSettingValueType::STRING,
                default: '1101',
                rules: ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9.-]+$/'],
                placeholder: '1101',
            ),
            new SettingDefinitionDto(
                key: 'accounting.fiscal_year_start_month',
                group: TenantSettingGroup::FINANCE,
                label: 'Bulan Awal Tahun Buku',
                description: 'Bulan dimulainya periode pelaporan fiskal rumah sakit (1 = Januari).',
                type: TenantSettingValueType::INTEGER,
                default: 1,
                rules: ['required', 'integer', 'min:1', 'max:12'],
                unit: 'bulan',
            ),

            // =========================================================================
            // 7. INTEGRATION — SATUSEHAT Kemenkes & BPJS Kesehatan
            // =========================================================================
            new SettingDefinitionDto(
                key: 'integration.satusehat.enabled',
                group: TenantSettingGroup::INTEGRATION,
                label: 'Aktifkan Bridging SATUSEHAT Kemenkes',
                description: 'Mengaktifkan sinkronisasi HL7 FHIR R4 (Patient, Encounter, Observation, Composition, MedicationRequest).',
                type: TenantSettingValueType::BOOLEAN,
                default: false,
                rules: ['required', 'boolean'],
            ),
            new SettingDefinitionDto(
                key: 'integration.satusehat.env',
                group: TenantSettingGroup::INTEGRATION,
                label: 'Lingkungan SATUSEHAT',
                description: 'Gunakan Sandbox (Staging) untuk uji coba sebelum beralih ke Production.',
                type: TenantSettingValueType::ENUM,
                default: 'sandbox',
                rules: ['required', Rule::in(['sandbox', 'production'])],
                options: [
                    'sandbox' => 'Sandbox / Staging Kemenkes',
                    'production' => 'Production SATUSEHAT',
                ],
            ),
            new SettingDefinitionDto(
                key: 'integration.satusehat.org_id',
                group: TenantSettingGroup::INTEGRATION,
                label: 'SATUSEHAT Organization ID',
                description: 'UUID Organization ID resmi rumah sakit dari portal SATUSEHAT Kemenkes.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:64'],
                placeholder: '10000004',
                tenantAttributeFallback: 'satusehat_org_id',
            ),
            new SettingDefinitionDto(
                key: 'integration.satusehat.client_id',
                group: TenantSettingGroup::INTEGRATION,
                label: 'SATUSEHAT Client ID',
                description: 'OAuth2 Client ID dari developer portal SATUSEHAT.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:180'],
            ),
            new SettingDefinitionDto(
                key: 'integration.satusehat.client_secret',
                group: TenantSettingGroup::INTEGRATION,
                label: 'SATUSEHAT Client Secret',
                description: 'OAuth2 Client Secret (disimpan terenkripsi AES-256 dan tidak pernah ditampilkan kembali).',
                type: TenantSettingValueType::SECRET,
                default: '',
                rules: ['nullable', 'string', 'max:255'],
                isSecret: true,
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.enabled',
                group: TenantSettingGroup::INTEGRATION,
                label: 'Aktifkan Bridging BPJS Kesehatan (VClaim / Antrol)',
                description: 'Mengaktifkan integrasi peserta, SEP, dan antrean online BPJS Kesehatan.',
                type: TenantSettingValueType::BOOLEAN,
                default: false,
                rules: ['required', 'boolean'],
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.env',
                group: TenantSettingGroup::INTEGRATION,
                label: 'Lingkungan BPJS Kesehatan',
                description: 'Pilih Development (dvlp) untuk pengujian atau Production untuk operasional.',
                type: TenantSettingValueType::ENUM,
                default: 'dev',
                rules: ['required', Rule::in(['dev', 'production'])],
                options: [
                    'dev' => 'Development (dvlp.bpjs-kesehatan.go.id)',
                    'production' => 'Production (apijkn.bpjs-kesehatan.go.id)',
                ],
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.ppk_code',
                group: TenantSettingGroup::INTEGRATION,
                label: 'Kode PPK BPJS Kesehatan',
                description: 'Kode 8 digit PPK Faskes rujukan tingkat lanjut.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:32'],
                placeholder: '0112R001',
                tenantAttributeFallback: 'bpjs_ppk_code',
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.cons_id',
                group: TenantSettingGroup::INTEGRATION,
                label: 'BPJS Consumer ID (Cons-ID)',
                description: 'Consumer ID resmi dari BPJS Kesehatan.',
                type: TenantSettingValueType::STRING,
                default: '',
                rules: ['nullable', 'string', 'max:64'],
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.secret_key',
                group: TenantSettingGroup::INTEGRATION,
                label: 'BPJS Consumer Secret Key',
                description: 'Secret key HMAC-SHA256 BPJS (disimpan terenkripsi).',
                type: TenantSettingValueType::SECRET,
                default: '',
                rules: ['nullable', 'string', 'max:255'],
                isSecret: true,
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.user_key_vclaim',
                group: TenantSettingGroup::INTEGRATION,
                label: 'BPJS User Key — VClaim',
                description: 'Header user_key untuk endpoint VClaim 2.0 (disimpan terenkripsi).',
                type: TenantSettingValueType::SECRET,
                default: '',
                rules: ['nullable', 'string', 'max:255'],
                isSecret: true,
            ),
            new SettingDefinitionDto(
                key: 'integration.bpjs.user_key_antrol',
                group: TenantSettingGroup::INTEGRATION,
                label: 'BPJS User Key — Antrean Online (Antrol)',
                description: 'Header user_key untuk endpoint Antrean Online RS (disimpan terenkripsi).',
                type: TenantSettingValueType::SECRET,
                default: '',
                rules: ['nullable', 'string', 'max:255'],
                isSecret: true,
            ),
        ];

        $indexed = [];
        foreach ($items as $item) {
            $indexed[$item->key] = $item;
        }

        return $this->definitions = $indexed;
    }

    public function find(string $key): ?SettingDefinitionDto
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * @return array<string, SettingDefinitionDto>
     */
    public function forGroup(TenantSettingGroup $group): array
    {
        return array_filter(
            $this->all(),
            static fn (SettingDefinitionDto $def): bool => $def->group === $group,
        );
    }

    public function isSystemLockedKey(string $key): bool
    {
        $normalized = strtolower(trim($key));

        foreach (self::SYSTEM_LOCKED_PREFIXES as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return true;
            }
        }

        $definition = $this->find($key);

        return $definition !== null && $definition->isSystemLocked;
    }

    /**
     * Build Laravel validation rules for `values.<key>` payloads of a specific group.
     *
     * @return array<string, array<int, mixed>>
     */
    public function validationRulesForGroup(TenantSettingGroup $group): array
    {
        $rules = [
            'values' => ['required', 'array'],
            'clear_secrets' => ['sometimes', 'array'],
            'clear_secrets.*' => ['string'],
        ];

        foreach ($this->forGroup($group) as $definition) {
            $fieldKey = 'values.'.str_replace('.', '_', $definition->key);
            $rules[$fieldKey] = $definition->rules;
        }

        return $rules;
    }

    /**
     * Convert a dotted setting key into a safe HTML form input name suffix.
     */
    public static function formFieldName(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
