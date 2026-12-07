<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Enums;

/**
 * HL7 FHIR R4 Appointment.status.
 */
enum FhirAppointmentStatus: string
{
    case BOOKED = 'booked';
    case ARRIVED = 'arrived';
    case FULFILLED = 'fulfilled';
    case CANCELLED = 'cancelled';
    case NOSHOW = 'noshow';

    public function label(): string
    {
        return match ($this) {
            self::BOOKED => 'Terpesan (Booked)',
            self::ARRIVED => 'Check-In (Arrived)',
            self::FULFILLED => 'Dilayani (Fulfilled)',
            self::CANCELLED => 'Dibatalkan',
            self::NOSHOW => 'Tidak Hadir',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::BOOKED => 'primary',
            self::ARRIVED => 'warning',
            self::FULFILLED => 'verified',
            self::CANCELLED, self::NOSHOW => 'critical',
        };
    }
}
