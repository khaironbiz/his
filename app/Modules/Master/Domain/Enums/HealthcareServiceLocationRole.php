<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Operational role of a physical Location within a HealthcareService mapping.
 */
enum HealthcareServiceLocationRole: string
{
    case PRIMARY_SERVICE = 'primary_service';
    case CONSULTATION = 'consultation';
    case TRIAGE = 'triage';
    case WARD = 'ward';
    case PROCEDURE = 'procedure';
    case WAITING = 'waiting';
    case SUPPORT = 'support';

    public function label(): string
    {
        return match ($this) {
            self::PRIMARY_SERVICE => 'Ruang Layanan Utama',
            self::CONSULTATION => 'Ruang Konsultasi / Poli',
            self::TRIAGE => 'Area Triase / Asesmen',
            self::WARD => 'Bangsal / Ruang Rawat',
            self::PROCEDURE => 'Ruang Tindakan / OK',
            self::WAITING => 'Ruang Tunggu',
            self::SUPPORT => 'Ruang Penunjang',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::PRIMARY_SERVICE, self::CONSULTATION => 'primary',
            self::TRIAGE, self::PROCEDURE => 'danger',
            self::WARD => 'verified',
            self::WAITING, self::SUPPORT => 'neutral',
        };
    }
}
