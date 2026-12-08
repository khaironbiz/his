<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * HL7 FHIR R4 PractitionerRole.code valueset (`http://terminology.hl7.org/CodeSystem/practitioner-role`
 * extended with Indonesian hospital PPA roles).
 */
enum FhirPractitionerRoleCode: string
{
    case DOCTOR = 'doctor';
    case NURSE = 'nurse';
    case MIDWIFE = 'midwife';
    case PHARMACIST = 'pharmacist';
    case THERAPIST = 'therapist';
    case LAB_ANALYST = 'lab_analyst';
    case RADIOGRAPHER = 'radiographer';
    case NUTRITIONIST = 'nutritionist';
    case PSYCHOLOGIST = 'psychologist';
    case RESEARCHER = 'researcher';
    case TEACHER = 'teacher';
    case ICT = 'ict';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::DOCTOR => 'Dokter / DPJP',
            self::NURSE => 'Perawat',
            self::MIDWIFE => 'Bidan',
            self::PHARMACIST => 'Apoteker / Farmasi',
            self::THERAPIST => 'Fisioterapis / Terapis',
            self::LAB_ANALYST => 'Analis Laboratorium (ATLM)',
            self::RADIOGRAPHER => 'Radiografer',
            self::NUTRITIONIST => 'Nutrisionis / Dietisien',
            self::PSYCHOLOGIST => 'Psikolog Klinis',
            self::RESEARCHER => 'Peneliti Klinis',
            self::TEACHER => 'Pendidik / Preseptor',
            self::ICT => 'Teknologi Informasi / SIMRS',
            self::OTHER => 'Tenaga Kesehatan Lainnya',
        };
    }

    public function fhirSystem(): string
    {
        return match ($this) {
            self::DOCTOR, self::NURSE, self::PHARMACIST, self::RESEARCHER, self::TEACHER, self::ICT => 'http://terminology.hl7.org/CodeSystem/practitioner-role',
            default => 'http://snomed.info/sct',
        };
    }

    public function fhirCode(): string
    {
        return match ($this) {
            self::DOCTOR => 'doctor',
            self::NURSE => 'nurse',
            self::PHARMACIST => 'pharmacist',
            self::RESEARCHER => 'researcher',
            self::TEACHER => 'teacher',
            self::ICT => 'ict',
            self::MIDWIFE => '309453006',
            self::THERAPIST => '36682004',
            self::LAB_ANALYST => '61246008',
            self::RADIOGRAPHER => '159016003',
            self::NUTRITIONIST => '159033005',
            self::PSYCHOLOGIST => '59944000',
            self::OTHER => '223366009',
        };
    }

    public function fhirDisplay(): string
    {
        return match ($this) {
            self::DOCTOR => 'Doctor',
            self::NURSE => 'Nurse',
            self::PHARMACIST => 'Pharmacist',
            self::RESEARCHER => 'Researcher',
            self::TEACHER => 'Teacher/educator',
            self::ICT => 'ICT professional',
            self::MIDWIFE => 'Registered midwife',
            self::THERAPIST => 'Physiotherapist',
            self::LAB_ANALYST => 'Laboratory medicine specialist',
            self::RADIOGRAPHER => 'Radiographer',
            self::NUTRITIONIST => 'Dietitian',
            self::PSYCHOLOGIST => 'Psychologist',
            self::OTHER => 'Healthcare professional',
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
