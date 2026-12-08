<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enriches `master.healthcare_services` (queue prefix, BPJS poli codes, FHIR notAvailable/availabilityExceptions)
 * and `master.healthcare_service_locations` (location_role, is_primary, is_active, sort_order, effective dates, notes).
 */
return new class extends Migration
{
    public function up(): void
    {
        $servicesTable = SchemaTable::name('master.healthcare_services');
        $serviceLocationsTable = SchemaTable::name('master.healthcare_service_locations');

        Schema::table($servicesTable, function (Blueprint $table): void {
            $table->string('queue_prefix', 12)->nullable()->after('category');
            $table->string('bpjs_poli_code', 16)->nullable()->after('queue_prefix');
            $table->string('bpjs_subspesialis_code', 16)->nullable()->after('bpjs_poli_code');
            $table->jsonb('not_available')->nullable()->after('available_times');
            $table->text('availability_exceptions')->nullable()->after('not_available');

            $table->index(['tenant_id', 'organization_id', 'is_active'], 'idx_services_tenant_org_active');
            $table->index(['tenant_id', 'category', 'is_active'], 'idx_services_tenant_cat_active');
            $table->index(['tenant_id', 'bpjs_poli_code'], 'idx_services_tenant_bpjs_poli');
        });

        Schema::table($serviceLocationsTable, function (Blueprint $table): void {
            $table->string('location_role', 32)->default('primary_service')->after('location_id');
            $table->boolean('is_primary')->default(false)->after('location_role');
            $table->boolean('is_active')->default(true)->after('is_primary');
            $table->smallInteger('sort_order')->default(0)->after('is_active');
            $table->date('effective_from')->nullable()->after('sort_order');
            $table->date('effective_to')->nullable()->after('effective_from');
            $table->text('notes')->nullable()->after('effective_to');

            $table->index(['tenant_id', 'location_id', 'is_active'], 'idx_hsl_tenant_location_active');
            $table->index(['tenant_id', 'healthcare_service_id', 'is_active'], 'idx_hsl_tenant_service_active');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE UNIQUE INDEX uq_hsl_single_primary_per_service '
                .'ON master.healthcare_service_locations (tenant_id, healthcare_service_id) '
                .'WHERE is_primary = true AND is_active = true'
            );
        }
    }

    public function down(): void
    {
        $servicesTable = SchemaTable::name('master.healthcare_services');
        $serviceLocationsTable = SchemaTable::name('master.healthcare_service_locations');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS master.uq_hsl_single_primary_per_service');
        }

        Schema::table($serviceLocationsTable, function (Blueprint $table): void {
            $table->dropIndex('idx_hsl_tenant_location_active');
            $table->dropIndex('idx_hsl_tenant_service_active');
            $table->dropColumn([
                'location_role',
                'is_primary',
                'is_active',
                'sort_order',
                'effective_from',
                'effective_to',
                'notes',
            ]);
        });

        Schema::table($servicesTable, function (Blueprint $table): void {
            $table->dropIndex('idx_services_tenant_org_active');
            $table->dropIndex('idx_services_tenant_cat_active');
            $table->dropIndex('idx_services_tenant_bpjs_poli');
            $table->dropColumn([
                'queue_prefix',
                'bpjs_poli_code',
                'bpjs_subspesialis_code',
                'not_available',
                'availability_exceptions',
            ]);
        });
    }
};
