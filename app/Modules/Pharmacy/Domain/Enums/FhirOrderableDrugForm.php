<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Domain\Enums;

/**
 * HL7 FHIR R4 / SATUSEHAT Kemenkes Orderable Drug Form codes
 * (`http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm`).
 */
enum FhirOrderableDrugForm: string
{
    case TAB = 'TAB';
    case CAP = 'CAP';
    case BTL = 'BTL';
    case AMP = 'AMP';
    case VIAL = 'VIAL';
    case SACH = 'SACH';
    case POWD = 'POWD';
    case CREAM = 'CREAM';
    case OINT = 'OINT';
    case DROP = 'DROP';
    case SUPP = 'SUPP';
    case INJ = 'INJ';

    public const SYSTEM = 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm';

    public const KEMKES_FORM_SYSTEM = 'http://terminology.kemkes.go.id/CodeSystem/medication-form';

    public function kemkesFormCode(): string
    {
        return match ($this) {
            self::TAB => 'BS066',
            self::CAP => 'BS019',
            self::BTL => 'BS055',
            self::AMP, self::VIAL, self::INJ => 'BS016',
            self::SACH, self::POWD => 'BS047',
            self::CREAM => 'BS030',
            self::OINT => 'BS042',
            self::DROP => 'BS023',
            self::SUPP => 'BS062',
        };
    }

    public function labelId(): string
    {
        return match ($this) {
            self::TAB => 'Tablet',
            self::CAP => 'Kapsul',
            self::BTL => 'Botol',
            self::AMP => 'Ampul',
            self::VIAL => 'Vial',
            self::SACH => 'Sachet',
            self::POWD => 'Puyer / Serbuk',
            self::CREAM => 'Krim / Tube',
            self::OINT => 'Salep / Tube',
            self::DROP => 'Tetes',
            self::SUPP => 'Suppositoria',
            self::INJ => 'Injeksi',
        };
    }

    /**
     * Resolve an enum case from explicit code or infer sensibly from medication name.
     */
    public static function resolve(?string $code, ?string $medicationName = null): self
    {
        if ($code !== null && trim($code) !== '') {
            $matched = self::tryFrom(strtoupper(trim($code)));
            if ($matched !== null) {
                return $matched;
            }
        }

        $name = mb_strtolower((string) $medicationName);

        return match (true) {
            str_contains($name, 'kapsul'), str_contains($name, 'caps') => self::CAP,
            str_contains($name, 'sirup'), str_contains($name, 'syrup'), str_contains($name, 'botol'), str_contains($name, 'susp') => self::BTL,
            str_contains($name, 'ampul') => self::AMP,
            str_contains($name, 'vial'), str_contains($name, 'insulin') => self::VIAL,
            str_contains($name, 'sachet') => self::SACH,
            str_contains($name, 'puyer'), str_contains($name, 'serbuk') => self::POWD,
            str_contains($name, 'krim'), str_contains($name, 'cream') => self::CREAM,
            str_contains($name, 'salep'), str_contains($name, 'oint') => self::OINT,
            str_contains($name, 'tetes'), str_contains($name, 'drop') => self::DROP,
            str_contains($name, 'supp') => self::SUPP,
            str_contains($name, 'inj') => self::INJ,
            default => self::TAB,
        };
    }
}
