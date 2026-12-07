<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

/**
 * Standar tipe barcode kemasan perbekalan farmasi (termasuk 2D Barcode BPOM GS1 DataMatrix GTIN).
 */
enum BarcodeType: string
{
    case EAN13 = 'EAN13';
    case GS1_GTIN = 'GS1_GTIN';
    case CODE128 = 'CODE128';
    case INTERNAL = 'INTERNAL';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::EAN13 => 'EAN-13 (Barcode Kemasan)',
            self::GS1_GTIN => 'GS1 GTIN (2D Barcode BPOM)',
            self::CODE128 => 'Code 128',
            self::INTERNAL => 'Barcode Internal RS',
        };
    }
}
