<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Jenis encounter yang diperbolehkan pada sebuah Ward (`master.locations` dengan `physical_type = 'wa'`).
 * Setiap Ward hanya memiliki satu jenis encounter: Rawat Jalan (RJ), Rawat Inap (RI), atau Emergency (IGD).
 */
enum WardEncounterClass: string
{
    case RJ = 'RJ';
    case RI = 'RI';
    case IGD = 'IGD';

    public function label(): string
    {
        return match ($this) {
            self::RJ => 'Rawat Jalan (RJ)',
            self::RI => 'Rawat Inap (RI)',
            self::IGD => 'Emergency / IGD (IGD)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::RJ => 'Rawat Jalan',
            self::RI => 'Rawat Inap',
            self::IGD => 'Emergency (IGD)',
        };
    }

    public function fhirCode(): string
    {
        return match ($this) {
            self::RJ => 'AMB',
            self::RI => 'IMP',
            self::IGD => 'EMER',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::RJ => 'primary',
            self::RI => 'verified',
            self::IGD => 'warning',
        };
    }
}
