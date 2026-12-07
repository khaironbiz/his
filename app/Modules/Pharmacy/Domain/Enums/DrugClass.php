<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Domain\Enums;

/**
 * Klasifikasi Golongan Obat sesuai regulasi BPOM RI & Kemenkes RI.
 */
enum DrugClass: string
{
    case BEBAS = 'BEBAS';
    case BEBAS_TERBATAS = 'BEBAS_TERBATAS';
    case KERAS = 'KERAS';
    case PSIKOTROPIKA = 'PSIKOTROPIKA';
    case NARKOTIKA = 'NARKOTIKA';
    case OOT = 'OOT';
    case OBAT_TRADISIONAL = 'OBAT_TRADISIONAL';
    case SUPLEMEN = 'SUPLEMEN';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::BEBAS => 'Obat Bebas',
            self::BEBAS_TERBATAS => 'Obat Bebas Terbatas',
            self::KERAS => 'Obat Keras',
            self::PSIKOTROPIKA => 'Psikotropika',
            self::NARKOTIKA => 'Narkotika',
            self::OOT => 'Obat-Obat Tertentu (OOT)',
            self::OBAT_TRADISIONAL => 'Obat Tradisional / Fitofarmaka',
            self::SUPLEMEN => 'Suplemen Kesehatan',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::NARKOTIKA, self::PSIKOTROPIKA => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300',
            self::OOT, self::KERAS => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
            self::BEBAS_TERBATAS => 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300',
            self::BEBAS, self::OBAT_TRADISIONAL, self::SUPLEMEN => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
        };
    }
}
