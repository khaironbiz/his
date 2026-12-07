<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Curated HL7 FHIR R4 Service Type (`http://terminology.hl7.org/CodeSystem/service-type`)
 * and recommended SNOMED-CT Specialty (`http://snomed.info/sct`) presets for Indonesian hospitals.
 */
enum FhirHealthcareServiceType: string
{
    case GENERAL_PRACTICE = '124';
    case INTERNAL_MEDICINE = '394';
    case PEDIATRICS = '412';
    case OBSTETRICS_GYNECOLOGY = '345';
    case SURGERY = '499';
    case EMERGENCY_MEDICINE = '221';
    case INTENSIVE_CARE = '326';
    case CARDIOLOGY = '165';
    case NEUROLOGY = '339';
    case OPHTHALMOLOGY = '157';
    case ENT = '178';
    case DENTAL = '88';
    case HEMODIALYSIS = '362';
    case RADIOLOGY = '310';
    case PATHOLOGY_LAB = '540';
    case PHARMACY = '64';
    case PHYSIOTHERAPY = '359';

    public function display(): string
    {
        return match ($this) {
            self::GENERAL_PRACTICE => 'General Practice',
            self::INTERNAL_MEDICINE => 'Internal Medicine',
            self::PEDIATRICS => 'Paediatrics',
            self::OBSTETRICS_GYNECOLOGY => 'Obstetrics & Gynaecology',
            self::SURGERY => 'General Surgery',
            self::EMERGENCY_MEDICINE => 'Emergency Medicine',
            self::INTENSIVE_CARE => 'Intensive Care',
            self::CARDIOLOGY => 'Cardiology',
            self::NEUROLOGY => 'Neurology',
            self::OPHTHALMOLOGY => 'Ophthalmology',
            self::ENT => 'Ear, Nose and Throat',
            self::DENTAL => 'Dental',
            self::HEMODIALYSIS => 'Renal / Haemodialysis',
            self::RADIOLOGY => 'Radiology',
            self::PATHOLOGY_LAB => 'Pathology / Clinical Laboratory',
            self::PHARMACY => 'Pharmacy',
            self::PHYSIOTHERAPY => 'Physiotherapy',
        };
    }

    public function defaultSnomedSpecialtyCode(): string
    {
        return match ($this) {
            self::GENERAL_PRACTICE => '394802001',
            self::INTERNAL_MEDICINE => '419192003',
            self::PEDIATRICS => '394537008',
            self::OBSTETRICS_GYNECOLOGY => '394585009',
            self::SURGERY => '394609007',
            self::EMERGENCY_MEDICINE => '773568002',
            self::INTENSIVE_CARE => '408478003',
            self::CARDIOLOGY => '394579002',
            self::NEUROLOGY => '394591006',
            self::OPHTHALMOLOGY => '394594003',
            self::ENT => '418960008',
            self::DENTAL => '394812008',
            self::HEMODIALYSIS => '394589003',
            self::RADIOLOGY => '394914008',
            self::PATHOLOGY_LAB => '394595002',
            self::PHARMACY => '394807007',
            self::PHYSIOTHERAPY => '394602003',
        };
    }

    public function defaultSnomedSpecialtyDisplay(): string
    {
        return match ($this) {
            self::GENERAL_PRACTICE => 'General medicine',
            self::INTERNAL_MEDICINE => 'Internal medicine',
            self::PEDIATRICS => 'Pediatric specialty',
            self::OBSTETRICS_GYNECOLOGY => 'Obstetrics and gynecology',
            self::SURGERY => 'General surgery',
            self::EMERGENCY_MEDICINE => 'Emergency medicine',
            self::INTENSIVE_CARE => 'Critical care medicine',
            self::CARDIOLOGY => 'Cardiology',
            self::NEUROLOGY => 'Neurology',
            self::OPHTHALMOLOGY => 'Ophthalmology',
            self::ENT => 'Otolaryngology',
            self::DENTAL => 'Dental medicine specialties',
            self::HEMODIALYSIS => 'Nephrology',
            self::RADIOLOGY => 'Radiology',
            self::PATHOLOGY_LAB => 'Pathology',
            self::PHARMACY => 'Clinical pharmacy',
            self::PHYSIOTHERAPY => 'Rehabilitation',
        };
    }
}
