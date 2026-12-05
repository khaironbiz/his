<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Official HL7 v2-0116 Bed/Location OperationalStatus ValueSet
 * (`http://terminology.hl7.org/CodeSystem/v2-0116`).
 */
enum FhirLocationOperationalStatus: string
{
    case UNOCCUPIED = 'U';
    case OCCUPIED = 'O';
    case HOUSEKEEPING = 'H';
    case CLOSED = 'C';
    case CONTAMINATED = 'K';
    case ISOLATED = 'I';

    public function display(): string
    {
        return match ($this) {
            self::UNOCCUPIED => 'Unoccupied',
            self::OCCUPIED => 'Occupied',
            self::HOUSEKEEPING => 'Housekeeping',
            self::CLOSED => 'Closed',
            self::CONTAMINATED => 'Contaminated',
            self::ISOLATED => 'Isolated',
        };
    }

    public function labelId(): string
    {
        return match ($this) {
            self::UNOCCUPIED => 'Tersedia (Unoccupied)',
            self::OCCUPIED => 'Terisi (Occupied)',
            self::HOUSEKEEPING => 'Pembersihan (Housekeeping)',
            self::CLOSED => 'Tutup (Closed)',
            self::CONTAMINATED => 'Terkontaminasi',
            self::ISOLATED => 'Isolasi',
        };
    }

    /**
     * Maps HL7 v2-0116 operational status to internal hospital quick status.
     */
    public function internalStatus(): string
    {
        return match ($this) {
            self::UNOCCUPIED => 'available',
            self::OCCUPIED => 'occupied',
            self::HOUSEKEEPING => 'cleaning',
            self::CLOSED, self::CONTAMINATED, self::ISOLATED => 'maintenance',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::UNOCCUPIED => 'verified',
            self::OCCUPIED => 'primary',
            self::HOUSEKEEPING => 'warning',
            self::CLOSED, self::CONTAMINATED, self::ISOLATED => 'critical',
        };
    }
}
