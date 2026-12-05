<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 0 (1/2): Initialize 7 explicit PostgreSQL schemas and required extensions.
 *
 * Schemas: master, clinical, pharmacy, billing, accounting, procurement, audit.
 * Extensions: pgcrypto (UUID/encryption), pg_trgm (terminology autocomplete).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! SchemaTable::isPostgres()) {
            return;
        }

        // Skip CREATE EXTENSION if already installed by docker/postgres/init.sql
        // (allows non-superuser `his_app_user` to run migrations safely).
        foreach (['pgcrypto', 'pg_trgm'] as $ext) {
            $installed = DB::selectOne('SELECT 1 FROM pg_extension WHERE extname = ?', [$ext]);
            if ($installed === null) {
                DB::statement(sprintf('CREATE EXTENSION IF NOT EXISTS "%s"', $ext));
            }
        }

        foreach (config('his.schemas', []) as $schema) {
            $exists = DB::selectOne('SELECT 1 FROM pg_namespace WHERE nspname = ?', [$schema]);
            if ($exists === null) {
                DB::statement(sprintf('CREATE SCHEMA IF NOT EXISTS "%s"', $schema));
            }
        }
    }

    public function down(): void
    {
        // Schemas are intentionally preserved on rollback to avoid accidental cross-domain data loss.
    }
};
