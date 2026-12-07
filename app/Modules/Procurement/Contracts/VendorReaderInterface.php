<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Contracts;

/**
 * Kontrak lintas modul untuk pembacaan data Pemasok (PBF) & daftar Manufacturer yang didistribusikan.
 */
interface VendorReaderInterface
{
    /**
     * @return array{
     *     id: string,
     *     code: string,
     *     name: string,
     *     type: string,
     *     payment_term_days: int,
     *     is_active: bool
     * }|null
     */
    public function findById(string $id): ?array;

    public function isActiveDistributorFor(string $vendorId, string $manufacturerId): bool;
}
