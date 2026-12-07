<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Contracts;

/**
 * Cross-module read contract for resolving Manufacturer metadata (including SATUSEHAT Organization ID)
 * without cross-module Eloquent coupling.
 */
interface ManufacturerReaderInterface
{
    /**
     * @return array{
     *     id: string,
     *     code: string,
     *     name: string,
     *     satusehat_org_id: ?string,
     *     country_code: string,
     *     country: string
     * }|null
     */
    public function findById(string $id): ?array;
}
