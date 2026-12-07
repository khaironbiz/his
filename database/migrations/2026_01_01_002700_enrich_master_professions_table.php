<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enrich `master.professions` with non-destructive operational & SATUSEHAT/SISDMK metadata:
 * - `is_active` for safe soft-deactivation without violating `master.practitioners` FK (`restrictOnDelete`).
 * - `fhir_code` for optional HL7 practitioner-role / SNOMED-CT / SISDMK reference code.
 * - `description` for concise PPA clinical scope description.
 */
return new class extends Migration
{
    public function up(): void
    {
        $professions = SchemaTable::name('master.professions');

        Schema::table($professions, function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('is_clinical');
            $table->string('fhir_code', 64)->nullable()->after('is_active');
            $table->string('description', 255)->nullable()->after('fhir_code');

            $table->index(['tenant_id', 'is_active', 'is_clinical'], 'idx_professions_tenant_active');
        });
    }

    public function down(): void
    {
        $professions = SchemaTable::name('master.professions');

        Schema::table($professions, function (Blueprint $table): void {
            $table->dropIndex('idx_professions_tenant_active');
            $table->dropColumn(['is_active', 'fhir_code', 'description']);
        });
    }
};
