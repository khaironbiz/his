<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Enums;

/**
 * Mapping kelas kunjungan RS ke HL7 v3-ActCode (SATUSEHAT Encounter.class).
 */
enum FhirEncounterClass: string
{
    case RJ = 'RJ';
    case IGD = 'IGD';
    case RI = 'RI';
    case PENUNJANG = 'PENUNJANG';

    public function label(): string
    {
        return match ($this) {
            self::RJ => 'Rawat Jalan (Poliklinik)',
            self::IGD => 'Instalasi Gawat Darurat (IGD)',
            self::RI => 'Rawat Inap (RI)',
            self::PENUNJANG => 'Penunjang Medis (Lab/Radiologi)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::RJ => 'Rawat Jalan',
            self::IGD => 'IGD',
            self::RI => 'Rawat Inap',
            self::PENUNJANG => 'Penunjang',
        };
    }

    public function fhirCode(): string
    {
        return match ($this) {
            self::RJ, self::PENUNJANG => 'AMB',
            self::IGD => 'EMER',
            self::RI => 'IMP',
        };
    }

    public function fhirDisplay(): string
    {
        return match ($this) {
            self::RJ, self::PENUNJANG => 'ambulatory',
            self::IGD => 'emergency',
            self::RI => 'inpatient encounter',
        };
    }

    public function sequenceCode(): string
    {
        return match ($this) {
            self::RJ => 'RJ',
            self::IGD => 'IGD',
            self::RI => 'RI',
            self::PENUNJANG => 'PNJ',
        };
    }

    public function initialCareStage(FhirEncounterStatus $status): EncounterCareStage
    {
        if ($status === FhirEncounterStatus::CANCELLED) {
            return EncounterCareStage::CANCELLED;
        }

        if ($status === FhirEncounterStatus::FINISHED) {
            return EncounterCareStage::COMPLETED;
        }

        return match ($this) {
            self::RJ => $status === FhirEncounterStatus::IN_PROGRESS
                ? EncounterCareStage::NURSE_ASSESSMENT
                : EncounterCareStage::WAITING_NURSE,
            self::IGD => match ($status) {
                FhirEncounterStatus::TRIAGED => EncounterCareStage::TRIAGE,
                FhirEncounterStatus::IN_PROGRESS => EncounterCareStage::DOCTOR_EXAM,
                default => EncounterCareStage::WAITING_TRIAGE,
            },
            self::RI => $status === FhirEncounterStatus::IN_PROGRESS
                ? EncounterCareStage::INPATIENT_CARE
                : EncounterCareStage::ADMITTED,
            self::PENUNJANG => $status === FhirEncounterStatus::IN_PROGRESS
                ? EncounterCareStage::IN_SERVICE
                : EncounterCareStage::WAITING_SERVICE,
        };
    }
}
