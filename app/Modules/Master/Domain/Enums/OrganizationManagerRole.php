<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Structural management & PIC roles assignable to a hospital Organization unit.
 */
enum OrganizationManagerRole: string
{
    case HEAD_OF_INSTALLATION = 'head_of_installation';
    case HEAD_OF_UNIT = 'head_of_unit';
    case HEAD_OF_ROOM = 'head_of_room';
    case DEPUTY_MANAGER = 'deputy_manager';
    case UNIT_ADMIN = 'unit_admin';
    case PIC = 'pic';

    public function label(): string
    {
        return match ($this) {
            self::HEAD_OF_INSTALLATION => 'Kepala Instalasi',
            self::HEAD_OF_UNIT => 'Kepala Unit / Poliklinik',
            self::HEAD_OF_ROOM => 'Kepala Ruang (Karu)',
            self::DEPUTY_MANAGER => 'Wakil Kepala / Koordinator',
            self::UNIT_ADMIN => 'Admin Unit Organisasi',
            self::PIC => 'Penanggung Jawab (PIC)',
        };
    }

    /**
     * HL7 FHIR R4 ContactEntityType code (`http://terminology.hl7.org/CodeSystem/contactentity-type`).
     */
    public function fhirPurposeCode(): string
    {
        return match ($this) {
            self::HEAD_OF_INSTALLATION,
            self::HEAD_OF_UNIT,
            self::HEAD_OF_ROOM,
            self::DEPUTY_MANAGER,
            self::UNIT_ADMIN => 'ADMIN',
            self::PIC => 'PATINF',
        };
    }

    public function fhirPurposeDisplay(): string
    {
        return match ($this->fhirPurposeCode()) {
            'ADMIN' => 'Administrative',
            default => 'Patient',
        };
    }
}
