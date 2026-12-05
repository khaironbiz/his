<?php

declare(strict_types=1);

namespace App\Shared\Models;

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base Eloquent model for the 4 global (non-tenant-scoped) tables:
 * - master.tenants
 * - master.code_systems
 * - master.terminology_concepts
 * - master.permissions
 *
 * Subclasses MUST declare an explicit PostgreSQL schema prefix on `$table`
 * (e.g., `protected $table = 'master.tenants';`).
 */
abstract class BaseGlobalModel extends Model
{
    use HasUuids;

    /**
     * Primary keys are UUID strings (`gen_random_uuid()`).
     */
    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * Resolve explicit schema-qualified table name safely across drivers.
     *
     * On PostgreSQL (prod), returns `schema.table`.
     * On MySQL/MariaDB/SQLite (dev/test), maps `schema.table` -> `schema__table`.
     */
    public function getTable(): string
    {
        return SchemaTable::name(parent::getTable(), $this->getConnectionName());
    }
}
