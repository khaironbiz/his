<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Domain\Enums;

/**
 * Tahap alur layanan klinis lokal RS (di luar root JSON FHIR agar Encounter.status tetap murni HL7 FHIR R4).
 *
 * - Rawat Jalan (RJ): waiting_nurse -> nurse_assessment -> waiting_doctor -> doctor_exam -> completed
 * - IGD: waiting_triage -> triage -> doctor_exam -> completed
 * - Rawat Inap (RI): admitted -> inpatient_care -> completed
 * - Penunjang: waiting_service -> in_service -> completed
 */
enum EncounterCareStage: string
{
    case WAITING_NURSE = 'waiting_nurse';
    case NURSE_ASSESSMENT = 'nurse_assessment';
    case WAITING_DOCTOR = 'waiting_doctor';
    case WAITING_TRIAGE = 'waiting_triage';
    case TRIAGE = 'triage';
    case DOCTOR_EXAM = 'doctor_exam';
    case ADMITTED = 'admitted';
    case INPATIENT_CARE = 'inpatient_care';
    case WAITING_SERVICE = 'waiting_service';
    case IN_SERVICE = 'in_service';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::WAITING_NURSE => 'Menunggu Perawat',
            self::NURSE_ASSESSMENT => 'Pemeriksaan Perawat',
            self::WAITING_DOCTOR => 'Menunggu Dokter',
            self::WAITING_TRIAGE => 'Menunggu Triase IGD',
            self::TRIAGE => 'Triase IGD',
            self::DOCTOR_EXAM => 'Pemeriksaan Dokter',
            self::ADMITTED => 'Admisi Rawat Inap',
            self::INPATIENT_CARE => 'Perawatan Rawat Inap',
            self::WAITING_SERVICE => 'Menunggu Penunjang',
            self::IN_SERVICE => 'Pemeriksaan Penunjang',
            self::COMPLETED => 'Selesai',
            self::CANCELLED => 'Dibatalkan',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::WAITING_NURSE, self::WAITING_TRIAGE, self::ADMITTED, self::WAITING_SERVICE => 'primary',
            self::NURSE_ASSESSMENT, self::TRIAGE, self::WAITING_DOCTOR => 'warning',
            self::DOCTOR_EXAM, self::INPATIENT_CARE, self::IN_SERVICE => 'verified',
            self::COMPLETED => 'neutral',
            self::CANCELLED => 'critical',
        };
    }

    public function targetFhirStatus(): FhirEncounterStatus
    {
        return match ($this) {
            self::WAITING_NURSE, self::WAITING_TRIAGE, self::ADMITTED, self::WAITING_SERVICE => FhirEncounterStatus::ARRIVED,
            self::TRIAGE => FhirEncounterStatus::TRIAGED,
            self::NURSE_ASSESSMENT, self::WAITING_DOCTOR, self::DOCTOR_EXAM, self::INPATIENT_CARE, self::IN_SERVICE => FhirEncounterStatus::IN_PROGRESS,
            self::COMPLETED => FhirEncounterStatus::FINISHED,
            self::CANCELLED => FhirEncounterStatus::CANCELLED,
        };
    }

    public function canTransitionTo(self $target, FhirEncounterClass $encounterClass): bool
    {
        return match ($encounterClass) {
            FhirEncounterClass::RJ => match ($this) {
                self::WAITING_NURSE => in_array($target, [self::NURSE_ASSESSMENT, self::CANCELLED], true),
                self::NURSE_ASSESSMENT => in_array($target, [self::WAITING_DOCTOR, self::CANCELLED], true),
                self::WAITING_DOCTOR => in_array($target, [self::DOCTOR_EXAM, self::CANCELLED], true),
                self::DOCTOR_EXAM => in_array($target, [self::COMPLETED, self::CANCELLED], true),
                default => false,
            },
            FhirEncounterClass::IGD => match ($this) {
                self::WAITING_TRIAGE => in_array($target, [self::TRIAGE, self::DOCTOR_EXAM, self::CANCELLED], true),
                self::TRIAGE => in_array($target, [self::DOCTOR_EXAM, self::CANCELLED], true),
                self::DOCTOR_EXAM => in_array($target, [self::COMPLETED, self::CANCELLED], true),
                default => false,
            },
            FhirEncounterClass::RI => match ($this) {
                self::ADMITTED => in_array($target, [self::INPATIENT_CARE, self::CANCELLED], true),
                self::INPATIENT_CARE => in_array($target, [self::COMPLETED, self::CANCELLED], true),
                default => false,
            },
            FhirEncounterClass::PENUNJANG => match ($this) {
                self::WAITING_SERVICE => in_array($target, [self::IN_SERVICE, self::CANCELLED], true),
                self::IN_SERVICE => in_array($target, [self::COMPLETED, self::CANCELLED], true),
                default => false,
            },
        };
    }
}
