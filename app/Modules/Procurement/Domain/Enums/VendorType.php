<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

enum VendorType: string
{
    case PBF = 'pbf';
    case ALKES = 'alkes';
    case GENERAL = 'general';

    public function label(): string
    {
        return match ($this) {
            self::PBF => 'PBF (Pedagang Besar Farmasi)',
            self::ALKES => 'Distributor Alkes / IPAK',
            self::GENERAL => 'Pemasok Umum / Non-Medis',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::PBF => 'PBF',
            self::ALKES => 'Alkes',
            self::GENERAL => 'Umum',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
