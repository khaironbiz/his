<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Domain\Enums;

enum VendorDistributionType: string
{
    case PRINCIPAL = 'principal';
    case AUTHORIZED = 'authorized';
    case SUB_DISTRIBUTOR = 'sub_distributor';

    public function label(): string
    {
        return match ($this) {
            self::PRINCIPAL => 'Distributor Utama (Principal)',
            self::AUTHORIZED => 'Distributor Resmi',
            self::SUB_DISTRIBUTOR => 'Sub-Distributor',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
