<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

enum StorageCondition: string
{
    case AMBIENT = 'ambient';
    case COOL_15_25 = 'cool_15_25';
    case COLD_2_8 = 'cold_2_8';
    case FROZEN = 'frozen';
    case CONTROLLED = 'controlled';

    public function label(): string
    {
        return match ($this) {
            self::AMBIENT => 'Suhu Ruang (Ambient)',
            self::COOL_15_25 => 'Sejuk (15–25°C)',
            self::COLD_2_8 => 'Dingin / Chiller (2–8°C)',
            self::FROZEN => 'Beku / Freezer (< 0°C)',
            self::CONTROLLED => 'Lemari Terkunci (Narkotika/Psikotropika/High-Alert)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
