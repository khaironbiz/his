<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

/**
 * Cross-module read contract for global KFA BZA (Bahan Zat Aktif) concepts
 * stored in `master.terminology_concepts`.
 */
interface KfaSubstanceCatalogInterface
{
    /**
     * @return list<array{
     *     id: string,
     *     code: string,
     *     display: string,
     *     substance_code: ?string,
     *     atc_code: ?string,
     *     default_uom: string
     * }>
     */
    public function listActive(?string $search = null, int $limit = 200): array;

    /**
     * @return array{
     *     id: string,
     *     code: string,
     *     display: string,
     *     substance_code: ?string,
     *     atc_code: ?string,
     *     default_uom: string
     * }|null
     */
    public function findById(string $id): ?array;

    /**
     * @return array{
     *     id: string,
     *     code: string,
     *     display: string,
     *     substance_code: ?string,
     *     atc_code: ?string,
     *     default_uom: string
     * }|null
     */
    public function findByCode(string $code): ?array;
}
