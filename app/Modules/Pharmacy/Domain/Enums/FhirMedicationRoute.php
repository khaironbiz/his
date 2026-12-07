<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Domain\Enums;

/**
 * HL7 FHIR R4 / SNOMED-CT Route of Administration codes for MedicationRequest.dosageInstruction.route.
 */
enum FhirMedicationRoute: string
{
    case ORAL = 'O';
    case INTRAVENOUS = 'IV';
    case INTRAMUSCULAR = 'IM';
    case SUBCUTANEOUS = 'SC';
    case TOPICAL = 'TOP';
    case INHALATION = 'INH';
    case OPHTHALMIC = 'OPHTH';
    case OTIC = 'OT';
    case RECTAL = 'PR';
    case SUBLINGUAL = 'SL';

    public const ATC_SYSTEM = 'http://www.whocc.no/atc';

    public function atcDisplay(): string
    {
        return match ($this) {
            self::ORAL => 'Oral',
            self::INTRAVENOUS => 'Intravenous',
            self::INTRAMUSCULAR => 'Intramuscular',
            self::SUBCUTANEOUS => 'Subcutaneous',
            self::TOPICAL => 'Topical',
            self::INHALATION => 'Inhalation',
            self::OPHTHALMIC => 'Ophthalmic',
            self::OTIC => 'Otic',
            self::RECTAL => 'Rectal',
            self::SUBLINGUAL => 'Sublingual',
        };
    }

    public function snomedCode(): string
    {
        return match ($this) {
            self::ORAL => '26643006',
            self::INTRAVENOUS => '47625008',
            self::INTRAMUSCULAR => '78421000',
            self::SUBCUTANEOUS => '34206005',
            self::TOPICAL => '6064005',
            self::INHALATION => '447694001',
            self::OPHTHALMIC => '54485002',
            self::OTIC => '10547007',
            self::RECTAL => '37161004',
            self::SUBLINGUAL => '37839007',
        };
    }

    public function display(): string
    {
        return match ($this) {
            self::ORAL => 'Oral route',
            self::INTRAVENOUS => 'Intravenous route',
            self::INTRAMUSCULAR => 'Intramuscular route',
            self::SUBCUTANEOUS => 'Subcutaneous route',
            self::TOPICAL => 'Topical route',
            self::INHALATION => 'Inhalation route',
            self::OPHTHALMIC => 'Ophthalmic route',
            self::OTIC => 'Otic route',
            self::RECTAL => 'Per rectum',
            self::SUBLINGUAL => 'Sublingual route',
        };
    }

    public function labelId(): string
    {
        return match ($this) {
            self::ORAL => 'Oral (Diminum)',
            self::INTRAVENOUS => 'Intravena (IV)',
            self::INTRAMUSCULAR => 'Intramuskular (IM)',
            self::SUBCUTANEOUS => 'Subkutan (SC)',
            self::TOPICAL => 'Topikal (Oles)',
            self::INHALATION => 'Inhalasi / Nebulizer',
            self::OPHTHALMIC => 'Tetes / Salep Mata',
            self::OTIC => 'Tetes Telinga',
            self::RECTAL => 'Rektal / Suppositoria',
            self::SUBLINGUAL => 'Sublingual (Bawah Lidah)',
        };
    }
}
