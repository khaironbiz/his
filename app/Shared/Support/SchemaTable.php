<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Illuminate\Support\Facades\DB;

/**
 * Resolves explicit PostgreSQL `schema.table` identifiers safely across drivers.
 *
 * - PostgreSQL (production): preserves explicit 7-schema prefix (`master.tenants`).
 * - MySQL / MariaDB / SQLite (local dev & tests): maps `schema.table` -> `schema__table`.
 */
final class SchemaTable
{
    public static function name(string $qualifiedTable, ?string $connection = null): string
    {
        if (! self::isPostgres($connection) && str_contains($qualifiedTable, '.')) {
            return str_replace('.', '__', $qualifiedTable);
        }

        return $qualifiedTable;
    }

    public static function isPostgres(?string $connection = null): bool
    {
        return DB::connection($connection)->getDriverName() === 'pgsql';
    }
}
