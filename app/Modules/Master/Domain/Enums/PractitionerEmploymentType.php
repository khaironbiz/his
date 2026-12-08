<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

enum PractitionerEmploymentType: string
{
    case PERMANENT = 'permanent';
    case CONTRACT = 'contract';
    case VISITING = 'visiting';
    case RESIDENT = 'resident';
    case INTERN = 'intern';

    public function label(): string
    {
        return match ($this) {
            self::PERMANENT => 'Tetap (Full-Time)',
            self::CONTRACT => 'Kontrak / Mitra',
            self::VISITING => 'Dokter Tamu / Konsulen',
            self::RESIDENT => 'PPDS / Residen',
            self::INTERN => 'Internship / Co-Ass',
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
