<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Enums;

/**
 * HL7 FHIR R4 Encounter.status ValueSet (http://hl7.org/fhir/encounter-status).
 */
enum FhirEncounterStatus: string
{
    case PLANNED = 'planned';
    case ARRIVED = 'arrived';
    case TRIAGED = 'triaged';
    case IN_PROGRESS = 'in-progress';
    case FINISHED = 'finished';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PLANNED => 'Terjadwal (Planned)',
            self::ARRIVED => 'Datang (Arrived)',
            self::TRIAGED => 'Triase IGD (Triaged)',
            self::IN_PROGRESS => 'Dalam Pelayanan (In-Progress)',
            self::FINISHED => 'Selesai (Finished)',
            self::CANCELLED => 'Dibatalkan (Cancelled)',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::PLANNED, self::ARRIVED => 'primary',
            self::TRIAGED => 'warning',
            self::IN_PROGRESS => 'verified',
            self::FINISHED => 'neutral',
            self::CANCELLED => 'critical',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::FINISHED, self::CANCELLED], true);
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(FhirEncounterClass $encounterClass): array
    {
        return match ($this) {
            self::PLANNED => [self::ARRIVED, self::CANCELLED],
            self::ARRIVED => $encounterClass === FhirEncounterClass::IGD
                ? [self::TRIAGED, self::IN_PROGRESS, self::CANCELLED]
                : [self::IN_PROGRESS, self::CANCELLED],
            self::TRIAGED => [self::IN_PROGRESS, self::CANCELLED],
            self::IN_PROGRESS => [self::FINISHED, self::CANCELLED],
            self::FINISHED, self::CANCELLED => [],
        };
    }

    public function canTransitionTo(self $target, FhirEncounterClass $encounterClass): bool
    {
        return in_array($target, $this->allowedTransitions($encounterClass), true);
    }
}
