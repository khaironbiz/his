<?php

declare(strict_types=1);

namespace App\Modules\Master\Contracts;

interface DocumentSequenceGeneratorInterface
{
    /**
     * Atomically increment and return the next formatted document number for the current tenant.
     */
    public function next(
        string $docType,
        string $defaultPrefix = '',
        int $padding = 4,
        ?int $year = null,
        ?int $month = null,
    ): string;

    /**
     * Atomically increment and return raw sequence components for custom formatting (e.g. MRN).
     *
     * @return array{number: int, prefix: string, year: int, month: int}
     */
    public function nextNumber(
        string $docType,
        string $defaultPrefix = '',
        ?int $year = null,
        ?int $month = null,
    ): array;
}
