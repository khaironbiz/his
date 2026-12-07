<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

enum WarehouseScope: string
{
    case PHARMACY = 'pharmacy';
    case GENERAL = 'general';
    case NUTRITION = 'nutrition';

    public function label(): string
    {
        return match ($this) {
            self::PHARMACY => 'Gudang Farmasi',
            self::GENERAL => 'Gudang Umum',
            self::NUTRITION => 'Gudang Gizi',
        };
    }

    public function defaultPrefix(): string
    {
        return match ($this) {
            self::PHARMACY => 'OBT',
            self::GENERAL => 'UMM',
            self::NUTRITION => 'GIZ',
        };
    }

    /** @return list<string> */
    public function allowedSupplyTypes(): array
    {
        return match ($this) {
            self::PHARMACY => PharmacySupplyType::values(),
            self::GENERAL => ['umum'],
            self::NUTRITION => ['gizi'],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
