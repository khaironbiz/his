<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only FHIR Provenance tables (`audit.provenances`, `provenance_targets`, `provenance_agents`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $provenances = SchemaTable::name('audit.provenances');

        if (SchemaTable::isPostgres()) {
            DB::statement(<<<'SQL'
                CREATE TABLE audit.provenances (
                    id UUID NOT NULL,
                    tenant_id UUID NOT NULL REFERENCES master.tenants(id) ON DELETE CASCADE,
                    activity_code VARCHAR(64) NOT NULL,
                    reason TEXT,
                    recorded_at TIMESTAMPTZ NOT NULL,
                    PRIMARY KEY (id, recorded_at)
                ) PARTITION BY RANGE (recorded_at)
            SQL);
            DB::statement('CREATE TABLE audit.provenances_default PARTITION OF audit.provenances DEFAULT');
        } else {
            Schema::create($provenances, function (Blueprint $table) use ($tenants): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
                $table->string('activity_code', 64);
                $table->text('reason')->nullable();
                $table->timestamp('recorded_at');
                $table->index(['tenant_id', 'recorded_at'], 'idx_provenances_tenant_time');
            });
        }

        Schema::create(SchemaTable::name('audit.provenance_targets'), function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('provenance_id')->index();
            $table->string('target_schema', 32);
            $table->string('target_table', 64);
            $table->uuid('target_id');
            $table->index(['tenant_id', 'target_schema', 'target_table', 'target_id'], 'idx_prov_targets_lookup');
        });

        Schema::create(SchemaTable::name('audit.provenance_agents'), function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('provenance_id')->index();
            $table->string('agent_type', 24);
            $table->uuid('agent_id')->nullable();
            $table->text('digital_signature')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SchemaTable::name('audit.provenance_agents'));
        Schema::dropIfExists(SchemaTable::name('audit.provenance_targets'));
        Schema::dropIfExists(SchemaTable::name('audit.provenances'));
    }
};
