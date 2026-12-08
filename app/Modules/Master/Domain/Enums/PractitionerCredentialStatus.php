<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

enum PractitionerCredentialStatus: string
{
    case VALID = 'valid';
    case EXPIRING_SOON = 'expiring_soon';
    case EXPIRED = 'expired';
    case INCOMPLETE = 'incomplete';

    public function label(): string
    {
        return match ($this) {
            self::VALID => 'Kredensial Valid',
            self::EXPIRING_SOON => 'Akan Habis (≤90 Hari)',
            self::EXPIRED => 'STR/SIP Kedaluwarsa',
            self::INCOMPLETE => 'STR/SIP Belum Lengkap',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::VALID => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800',
            self::EXPIRING_SOON => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800',
            self::EXPIRED => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800',
            self::INCOMPLETE => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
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
