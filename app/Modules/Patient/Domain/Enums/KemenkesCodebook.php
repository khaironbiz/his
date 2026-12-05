<?php

declare(strict_types=1);

namespace App\Modules\Patient\Domain\Enums;

/**
 * Official Kemenkes RI RME Data Dictionary codebooks (KMK HK.01.07/MENKES/1423/2022)
 * with SATUSEHAT HL7 FHIR R4 mappings.
 */
final class KemenkesCodebook
{
    /** @var array<string, string> */
    public const RELIGIONS = [
        '1' => 'Islam',
        '2' => 'Kristen (Protestan)',
        '3' => 'Katolik',
        '4' => 'Hindu',
        '5' => 'Buddha',
        '6' => 'Konghucu',
        '7' => 'Penghayat Kepercayaan',
        '8' => 'Lainnya',
    ];

    /** @var array<string, array{label: string, fhir_code: string, fhir_display: string}> */
    public const MARITAL_STATUSES = [
        '1' => ['label' => 'Belum Kawin', 'fhir_code' => 'S', 'fhir_display' => 'Never Married'],
        '2' => ['label' => 'Kawin', 'fhir_code' => 'M', 'fhir_display' => 'Married'],
        '3' => ['label' => 'Cerai Hidup', 'fhir_code' => 'D', 'fhir_display' => 'Divorced'],
        '4' => ['label' => 'Cerai Mati', 'fhir_code' => 'W', 'fhir_display' => 'Widowed'],
    ];

    /** @var array<string, string> */
    public const EDUCATIONS = [
        '0' => 'Tidak Sekolah',
        '1' => 'SD',
        '2' => 'SLTP Sederajat',
        '3' => 'SLTA Sederajat',
        '4' => 'D1–D3 Sederajat',
        '5' => 'D4',
        '6' => 'S1',
        '7' => 'S2',
        '8' => 'S3',
    ];

    /** @var array<string, string> */
    public const OCCUPATIONS = [
        '0' => 'Tidak Bekerja',
        '1' => 'PNS',
        '2' => 'TNI / POLRI',
        '3' => 'BUMN',
        '4' => 'Pegawai Swasta / Wirausaha',
        '5' => 'Lain-lain',
    ];
}
