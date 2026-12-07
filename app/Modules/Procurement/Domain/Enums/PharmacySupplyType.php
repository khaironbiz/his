<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

/**
 * Klasifikasi perbekalan farmasi yang dikelola Gudang Farmasi RS.
 */
enum PharmacySupplyType: string
{
    case OBAT = 'obat';
    case ALKES_HABIS_PAKAI = 'alkes_habis_pakai';
    case BMHP = 'bmhp';

    public function label(): string
    {
        return match ($this) {
            self::OBAT => 'Obat',
            self::ALKES_HABIS_PAKAI => 'Alat Kesehatan Habis Pakai',
            self::BMHP => 'BMHP (Bahan Medis Habis Pakai)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::OBAT => 'Obat',
            self::ALKES_HABIS_PAKAI => 'Alkes HP',
            self::BMHP => 'BMHP',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
