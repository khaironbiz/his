<?php

declare(strict_types=1);

namespace App\Modules\Master\Domain\Enums;

/**
 * Official HL7 FHIR R4 OrganizationType ValueSet
 * (`http://terminology.hl7.org/CodeSystem/organization-type`).
 */
enum FhirOrganizationType: string
{
    case PROV = 'prov';
    case DEPT = 'dept';
    case TEAM = 'team';
    case GOVT = 'govt';
    case INS = 'ins';
    case EDU = 'edu';
    case OTHER = 'other';

    public function display(): string
    {
        return match ($this) {
            self::PROV => 'Healthcare Provider',
            self::DEPT => 'Hospital Department',
            self::TEAM => 'Organizational team',
            self::GOVT => 'Government',
            self::INS => 'Insurance Company',
            self::EDU => 'Educational Institute',
            self::OTHER => 'Other',
        };
    }

    public function labelId(): string
    {
        return match ($this) {
            self::PROV => 'Fasilitas Layanan Kesehatan (RS/Klinik)',
            self::DEPT => 'Instalasi / Departemen / Poliklinik',
            self::TEAM => 'Tim Klinis / Komite',
            self::GOVT => 'Instansi Pemerintah',
            self::INS => 'Asuransi / Penjamin',
            self::EDU => 'Institusi Pendidikan',
            self::OTHER => 'Lainnya',
        };
    }
}
