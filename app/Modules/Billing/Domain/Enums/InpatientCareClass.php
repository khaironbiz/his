<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain\Enums;

/**
 * Standard inpatient care classes (Kelas Rawat Inap) supported across the HIS.
 */
enum InpatientCareClass: string
{
    case KELAS_3 = 'kelas_3';
    case KELAS_2 = 'kelas_2';
    case KELAS_1 = 'kelas_1';
    case VIP_B = 'vip_b';
    case VIP_A = 'vip_a';
    case VVIP = 'vvip';
    case PRESIDENT_SUITE = 'president_suite';

    public function label(): string
    {
        return match ($this) {
            self::KELAS_3 => 'Kelas 3',
            self::KELAS_2 => 'Kelas 2',
            self::KELAS_1 => 'Kelas 1',
            self::VIP_B => 'VIP B',
            self::VIP_A => 'VIP A',
            self::VVIP => 'VVIP',
            self::PRESIDENT_SUITE => 'President Suite',
        };
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::KELAS_3 => 1,
            self::KELAS_2 => 2,
            self::KELAS_1 => 3,
            self::VIP_B => 4,
            self::VIP_A => 5,
            self::VVIP => 6,
            self::PRESIDENT_SUITE => 7,
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::KELAS_3, self::KELAS_2 => 'neutral',
            self::KELAS_1 => 'info',
            self::VIP_B, self::VIP_A => 'verified',
            self::VVIP => 'warning',
            self::PRESIDENT_SUITE => 'danger',
        };
    }

    public function defaultTariffCode(): string
    {
        return match ($this) {
            self::KELAS_3 => 'TRF-RI-KLS3',
            self::KELAS_2 => 'TRF-RI-KLS2',
            self::KELAS_1 => 'TRF-RI-KLS1',
            self::VIP_B => 'TRF-RI-VIPB',
            self::VIP_A => 'TRF-RI-VIPA',
            self::VVIP => 'TRF-RI-VVIP',
            self::PRESIDENT_SUITE => 'TRF-RI-PRES',
        };
    }

    public function defaultTariffName(): string
    {
        return 'Tarif Kamar Rawat Inap '.$this->label();
    }

    public function defaultDemoAmount(): float
    {
        return match ($this) {
            self::KELAS_3 => 250000.00,
            self::KELAS_2 => 450000.00,
            self::KELAS_1 => 700000.00,
            self::VIP_B => 1100000.00,
            self::VIP_A => 1500000.00,
            self::VVIP => 2250000.00,
            self::PRESIDENT_SUITE => 4500000.00,
        };
    }

    /**
     * @return list<self>
     */
    public static function ordered(): array
    {
        return [
            self::KELAS_3,
            self::KELAS_2,
            self::KELAS_1,
            self::VIP_B,
            self::VIP_A,
            self::VVIP,
            self::PRESIDENT_SUITE,
        ];
    }
}
