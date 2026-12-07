<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Klasifikasi jenis penjamin (payer) pada `master.payers.type`.
 */
enum PayerType: string
{
    case SELF_PAY = 'self_pay';
    case BPJS = 'bpjs';
    case INSURANCE = 'insurance';
    case CORPORATE = 'corporate';

    public function label(): string
    {
        return match ($this) {
            self::SELF_PAY => 'Umum / Pribadi',
            self::BPJS => 'BPJS Kesehatan',
            self::INSURANCE => 'Asuransi Swasta',
            self::CORPORATE => 'Jaminan Perusahaan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::SELF_PAY => 'neutral',
            self::BPJS => 'verified',
            self::INSURANCE => 'primary',
            self::CORPORATE => 'warning',
        };
    }
}
