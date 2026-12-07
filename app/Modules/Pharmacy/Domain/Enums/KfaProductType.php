<?php

declare(strict_types=1);

namespace App\Modules\Pharmacy\Domain\Enums;

/**
 * Klasifikasi hierarki kode Kamus Farmasi dan Alat Kesehatan (KFA) Kemenkes RI.
 */
enum KfaProductType: string
{
    case POA = 'poa'; // Produk Obat Aktual (bermerek / kemasan spesifik)
    case POV = 'pov'; // Produk Obat Virtual (generik / bentuk & kekuatan sediaan)
    case BZA = 'bza'; // Bahan Zat Aktif (Active Ingredient)

    public function label(): string
    {
        return match ($this) {
            self::POA => 'Produk Obat Aktual (POA)',
            self::POV => 'Produk Obat Virtual (POV)',
            self::BZA => 'Bahan Zat Aktif (BZA)',
        };
    }
}
