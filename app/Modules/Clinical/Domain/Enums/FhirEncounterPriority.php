<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Enums;

/**
 * HL7 v3-ActPriority untuk Encounter.priority.
 */
enum FhirEncounterPriority: string
{
    case ROUTINE = 'R';
    case URGENT = 'UR';
    case EMERGENCY = 'EM';

    public function label(): string
    {
        return match ($this) {
            self::ROUTINE => 'Rutin (Routine)',
            self::URGENT => 'Segera (Urgent)',
            self::EMERGENCY => 'Gawat Darurat (Emergency)',
        };
    }

    public function fhirDisplay(): string
    {
        return match ($this) {
            self::ROUTINE => 'routine',
            self::URGENT => 'urgent',
            self::EMERGENCY => 'emergency',
        };
    }
}
