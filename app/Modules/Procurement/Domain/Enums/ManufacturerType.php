<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

/**
 * Klasifikasi jenis Manufacturer (Industri Farmasi / Prinsipal Alkes & BMHP).
 */
enum ManufacturerType: string
{
    case PHARMA = 'pharma';
    case ALKES = 'alkes';
    case BOTH = 'both';

    public function label(): string
    {
        return match ($this) {
            self::PHARMA => 'Industri Farmasi',
            self::ALKES => 'Prinsipal Alkes & BMHP',
            self::BOTH => 'Farmasi & Alkes/BMHP',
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
