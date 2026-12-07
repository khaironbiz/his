<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

enum PharmacyOrderType: string
{
    case REGULAR = 'regular';
    case OOT = 'oot';
    case PRECURSOR = 'precursor';
    case PSYCHOTROPIC = 'psychotropic';
    case NARCOTIC = 'narcotic';

    public function label(): string
    {
        return match ($this) {
            self::REGULAR => 'SP Reguler',
            self::OOT => 'SP Obat-Obat Tertentu (OOT)',
            self::PRECURSOR => 'SP Prekursor Farmasi',
            self::PSYCHOTROPIC => 'SP Psikotropika',
            self::NARCOTIC => 'SP Narkotika',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
