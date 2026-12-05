<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Official HL7 FHIR R4 LocationPhysicalType ValueSet
 * (`http://terminology.hl7.org/CodeSystem/location-physical-type`).
 */
enum FhirLocationPhysicalType: string
{
    case SI = 'si';
    case BU = 'bu';
    case LVL = 'lvl';
    case WA = 'wa';
    case RO = 'ro';
    case BD = 'bd';
    case AREA = 'area';

    public function display(): string
    {
        return match ($this) {
            self::SI => 'Site',
            self::BU => 'Building',
            self::LVL => 'Level',
            self::WA => 'Ward',
            self::RO => 'Room',
            self::BD => 'Bed',
            self::AREA => 'Area',
        };
    }

    public function labelId(): string
    {
        return match ($this) {
            self::SI => 'Area / Kawasan RS (Site)',
            self::BU => 'Gedung (Building)',
            self::LVL => 'Lantai (Level)',
            self::WA => 'Bangsal / Unit Rawat (Ward)',
            self::RO => 'Kamar / Ruangan / Poli (Room)',
            self::BD => 'Tempat Tidur (Bed)',
            self::AREA => 'Zona / Area Khusus',
        };
    }
}
