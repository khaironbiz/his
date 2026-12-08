<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

enum TenantSettingGroup: string
{
    case HOSPITAL = 'hospital';
    case UI = 'ui';
    case SECURITY = 'security';
    case CLINICAL = 'clinical';
    case PHARMACY = 'pharmacy';
    case FINANCE = 'finance';
    case INTEGRATION = 'integration';
    case SYSTEM = 'system';

    public function label(): string
    {
        return match ($this) {
            self::HOSPITAL => 'Profil & Kop RS',
            self::UI => 'Tampilan & UI',
            self::SECURITY => 'Keamanan 3FA',
            self::CLINICAL => 'Klinis & RME',
            self::PHARMACY => 'Farmasi & FEFO',
            self::FINANCE => 'Billing & ERP',
            self::INTEGRATION => 'Integrasi Eksternal',
            self::SYSTEM => 'Info Sistem & Lisensi',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::HOSPITAL => 'Identitas resmi rumah sakit, kode Kemenkes, dan kop dokumen cetak (resep, faktur, resume medis).',
            self::UI => 'Tema bawaan Neo-Medical, izin ganti tema pengguna, kepadatan tabel, dan format tanggal.',
            self::SECURITY => 'Batas idle timeout workstation klinis, lockout login 3-faktor, dan panjang minimum PIN.',
            self::CLINICAL => 'Kebijakan verifikasi DPJP pada CPPT SOAP, SLA verifikasi, durasi slot default, dan alert tanda vital.',
            self::PHARMACY => 'Kebijakan double-check obat high-alert, peringatan kedaluwarsa FEFO, dan masa berlaku resep.',
            self::FINANCE => 'Tarif PPN, jatuh tempo faktur, pembayaran parsial, dan akun COA default untuk jurnal otomatis ERP.',
            self::INTEGRATION => 'Konfigurasi lingkungan dan kredensial terenkripsi untuk SATUSEHAT Kemenkes dan BPJS Kesehatan.',
            self::SYSTEM => 'Ringkasan status lisensi resmi yankep.or.id dan metadata tenant aktif (hanya-baca).',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::HOSPITAL => 'RS',
            self::UI => 'UI',
            self::SECURITY => '3FA',
            self::CLINICAL => 'RME',
            self::PHARMACY => 'FEFO',
            self::FINANCE => 'ERP',
            self::INTEGRATION => 'API',
            self::SYSTEM => 'LOCK',
        };
    }

    public function isReadOnly(): bool
    {
        return $this === self::SYSTEM;
    }

    public function requiresProvenance(): bool
    {
        return in_array($this, [
            self::SECURITY,
            self::INTEGRATION,
            self::FINANCE,
            self::PHARMACY,
        ], true);
    }

    /**
     * @return array<int, self>
     */
    public static function editableCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $group): bool => ! $group->isReadOnly(),
        ));
    }
}
