<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1: Global Master Tables (without `tenant_id`, excluded from RLS).
 * - master.code_systems
 * - master.terminology_concepts
 * - master.permissions
 */
return new class extends Migration
{
    public function up(): void
    {
        $codeSystemsTable = SchemaTable::name('master.code_systems');
        $conceptsTable = SchemaTable::name('master.terminology_concepts');
        $permissionsTable = SchemaTable::name('master.permissions');

        Schema::create($codeSystemsTable, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 64)->unique();
            $table->string('uri', 255)->unique();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create($conceptsTable, function (Blueprint $table) use ($codeSystemsTable): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('code_system_id')->constrained($codeSystemsTable)->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('display', 255);
            $table->text('definition')->nullable();
            $table->string('parent_code', 64)->nullable();
            $table->jsonb('attributes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['code_system_id', 'code'], 'uq_terminology_system_code');
            $table->index(['code_system_id', 'parent_code'], 'idx_terminology_parent');
        });

        if (SchemaTable::isPostgres()) {
            DB::statement(
                'CREATE INDEX IF NOT EXISTS idx_terminology_display_trgm ON master.terminology_concepts USING gin (display gin_trgm_ops)'
            );
        }

        Schema::create($permissionsTable, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120)->unique(); // Format: module.resource.action
            $table->string('module', 64)->index();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SchemaTable::name('master.permissions'));
        Schema::dropIfExists(SchemaTable::name('master.terminology_concepts'));
        Schema::dropIfExists(SchemaTable::name('master.code_systems'));
    }
};
