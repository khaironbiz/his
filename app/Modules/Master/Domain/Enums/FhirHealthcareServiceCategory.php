<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Internal HIS healthcare service categories mapped to HL7 FHIR R4 Service Category
 * (`http://terminology.hl7.org/CodeSystem/service-category`).
 */
enum FhirHealthcareServiceCategory: string
{
    case OUTPATIENT = 'outpatient';
    case EMERGENCY = 'emergency';
    case INPATIENT = 'inpatient';
    case ICU = 'icu';
    case IBS = 'ibs';
    case HEMODIALYSIS = 'hemodialysis';
    case DIAGNOSTIC = 'diagnostic';
    case PHARMACY = 'pharmacy';
    case REHAB = 'rehab';

    public function label(): string
    {
        return match ($this) {
            self::OUTPATIENT => 'Rawat Jalan / Poliklinik',
            self::EMERGENCY => 'Instalasi Gawat Darurat (IGD)',
            self::INPATIENT => 'Rawat Inap',
            self::ICU => 'Perawatan Intensif (ICU/NICU/PICU)',
            self::IBS => 'Instalasi Bedah Sentral (IBS)',
            self::HEMODIALYSIS => 'Hemodialisa',
            self::DIAGNOSTIC => 'Penunjang Diagnostik (Lab/Radiologi)',
            self::PHARMACY => 'Instalasi Farmasi',
            self::REHAB => 'Rehabilitasi Medik',
        };
    }

    /**
     * HL7 FHIR R4 service-category code.
     */
    public function fhirCode(): string
    {
        return match ($this) {
            self::OUTPATIENT => '17',
            self::EMERGENCY => '15',
            self::INPATIENT, self::ICU => '35',
            self::IBS => '28',
            self::HEMODIALYSIS => '27',
            self::DIAGNOSTIC, self::REHAB => '25',
            self::PHARMACY => '31',
        };
    }

    /**
     * HL7 FHIR R4 service-category display.
     */
    public function fhirDisplay(): string
    {
        return match ($this) {
            self::OUTPATIENT => 'General Practice',
            self::EMERGENCY => 'Emergency',
            self::INPATIENT, self::ICU => 'Hospital',
            self::IBS => 'Surgery',
            self::HEMODIALYSIS => 'Specialist Medical',
            self::DIAGNOSTIC, self::REHAB => 'Allied Health',
            self::PHARMACY => 'Pharmacy',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::EMERGENCY, self::ICU => 'danger',
            self::IBS, self::HEMODIALYSIS => 'warn',
            self::OUTPATIENT, self::INPATIENT => 'primary',
            self::DIAGNOSTIC, self::PHARMACY, self::REHAB => 'verified',
        };
    }
}
