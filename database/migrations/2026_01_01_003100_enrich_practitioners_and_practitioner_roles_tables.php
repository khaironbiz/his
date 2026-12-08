<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enriches `master.practitioners` (structured titles, encrypted NIK + blind index, gender, birth date,
 * telecom, BPJS DPJP code, specialty code, STR/SIP issue & expiry dates with UU 17/2023 lifetime STR,
 * employment type, HL7 FHIR R4 payload) and `master.practitioner_roles` (FHIR role_code, specialty,
 * default non-bed location, SIP override, is_primary, effective dates, telecom, notes, FHIR payload).
 */
return new class extends Migration
{
    public function up(): void
    {
        $practitioners = SchemaTable::name('master.practitioners');
        $practitionerRoles = SchemaTable::name('master.practitioner_roles');
        $locations = SchemaTable::name('master.locations');

        Schema::table($practitioners, function (Blueprint $table): void {
            $table->string('prefix_title', 32)->nullable()->after('full_name');
            $table->string('suffix_title', 64)->nullable()->after('prefix_title');
            $table->text('nik_encrypted')->nullable()->after('suffix_title');
            $table->string('nik_hash', 64)->nullable()->after('nik_encrypted');
            $table->string('gender', 16)->nullable()->after('nik_hash');
            $table->date('birth_date')->nullable()->after('gender');
            $table->string('phone', 32)->nullable()->after('birth_date');
            $table->string('email', 180)->nullable()->after('phone');
            $table->string('bpjs_dpjp_code', 32)->nullable()->after('ihs_practitioner_id');
            $table->string('specialty_code', 64)->nullable()->after('specialty');
            $table->date('str_issued_at')->nullable()->after('str_number');
            $table->date('str_valid_until')->nullable()->after('str_issued_at');
            $table->boolean('str_is_lifetime')->default(false)->after('str_valid_until');
            $table->date('sip_issued_at')->nullable()->after('sip_number');
            $table->date('sip_valid_until')->nullable()->after('sip_issued_at');
            $table->string('employment_type', 32)->default('permanent')->after('specialty_code');
            $table->string('fhir_id', 64)->nullable()->after('is_active');
            $table->jsonb('fhir_payload')->nullable()->after('fhir_id');

            $table->index(['tenant_id', 'is_active', 'profession_id'], 'idx_practitioners_tenant_active_prof');
            $table->index(['tenant_id', 'is_active', 'sip_valid_until'], 'idx_practitioners_tenant_sip_expiry');
        });

        Schema::table($practitionerRoles, function (Blueprint $table) use ($locations): void {
            $table->string('role_code', 48)->default('doctor')->after('healthcare_service_id');
            $table->string('specialty_code', 64)->nullable()->after('role_code');
            $table->string('specialty_display', 160)->nullable()->after('specialty_code');
            $table->foreignUuid('location_id')->nullable()->after('specialty_display')->constrained($locations)->nullOnDelete();
            $table->string('sip_number', 64)->nullable()->after('location_id');
            $table->date('sip_valid_until')->nullable()->after('sip_number');
            $table->boolean('is_primary')->default(false)->after('sip_valid_until');
            $table->date('effective_from')->nullable()->after('is_primary');
            $table->date('effective_to')->nullable()->after('effective_from');
            $table->string('phone', 32)->nullable()->after('effective_to');
            $table->string('email', 180)->nullable()->after('phone');
            $table->text('notes')->nullable()->after('email');
            $table->string('fhir_id', 64)->nullable()->after('is_active');
            $table->jsonb('fhir_payload')->nullable()->after('fhir_id');

            $table->index(['tenant_id', 'organization_id', 'is_active'], 'idx_pr_tenant_org_active');
            $table->index(['tenant_id', 'healthcare_service_id', 'is_active'], 'idx_pr_tenant_service_active');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'CREATE UNIQUE INDEX uq_practitioners_tenant_user '
                .'ON master.practitioners (tenant_id, user_id) '
                .'WHERE user_id IS NOT NULL'
            );
            DB::statement(
                'CREATE UNIQUE INDEX uq_practitioners_tenant_ihs '
                .'ON master.practitioners (tenant_id, ihs_practitioner_id) '
                .'WHERE ihs_practitioner_id IS NOT NULL'
            );
            DB::statement(
                'CREATE UNIQUE INDEX uq_practitioners_tenant_bpjs '
                .'ON master.practitioners (tenant_id, bpjs_dpjp_code) '
                .'WHERE bpjs_dpjp_code IS NOT NULL'
            );
            DB::statement(
                'CREATE UNIQUE INDEX uq_practitioners_tenant_str '
                .'ON master.practitioners (tenant_id, str_number) '
                .'WHERE str_number IS NOT NULL'
            );
            DB::statement(
                'CREATE UNIQUE INDEX uq_practitioners_tenant_nik_hash '
                .'ON master.practitioners (tenant_id, nik_hash) '
                .'WHERE nik_hash IS NOT NULL'
            );

            DB::statement(
                'CREATE UNIQUE INDEX uq_pr_tenant_assignment '
                .'ON master.practitioner_roles ('
                .'tenant_id, practitioner_id, '
                ."COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), "
                ."COALESCE(healthcare_service_id, '00000000-0000-0000-0000-000000000000'::uuid), "
                .'role_code)'
            );
            DB::statement(
                'CREATE UNIQUE INDEX uq_pr_single_primary_per_practitioner '
                .'ON master.practitioner_roles (tenant_id, practitioner_id) '
                .'WHERE is_primary = true AND is_active = true'
            );
        }
    }

    public function down(): void
    {
        $practitioners = SchemaTable::name('master.practitioners');
        $practitionerRoles = SchemaTable::name('master.practitioner_roles');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS master.uq_pr_single_primary_per_practitioner');
            DB::statement('DROP INDEX IF EXISTS master.uq_pr_tenant_assignment');
            DB::statement('DROP INDEX IF EXISTS master.uq_practitioners_tenant_nik_hash');
            DB::statement('DROP INDEX IF EXISTS master.uq_practitioners_tenant_str');
            DB::statement('DROP INDEX IF EXISTS master.uq_practitioners_tenant_bpjs');
            DB::statement('DROP INDEX IF EXISTS master.uq_practitioners_tenant_ihs');
            DB::statement('DROP INDEX IF EXISTS master.uq_practitioners_tenant_user');
        }

        Schema::table($practitionerRoles, function (Blueprint $table): void {
            $table->dropIndex('idx_pr_tenant_org_active');
            $table->dropIndex('idx_pr_tenant_service_active');
            $table->dropConstrainedForeignId('location_id');
            $table->dropColumn([
                'role_code',
                'specialty_code',
                'specialty_display',
                'sip_number',
                'sip_valid_until',
                'is_primary',
                'effective_from',
                'effective_to',
                'phone',
                'email',
                'notes',
                'fhir_id',
                'fhir_payload',
            ]);
        });

        Schema::table($practitioners, function (Blueprint $table): void {
            $table->dropIndex('idx_practitioners_tenant_active_prof');
            $table->dropIndex('idx_practitioners_tenant_sip_expiry');
            $table->dropColumn([
                'prefix_title',
                'suffix_title',
                'nik_encrypted',
                'nik_hash',
                'gender',
                'birth_date',
                'phone',
                'email',
                'bpjs_dpjp_code',
                'specialty_code',
                'str_issued_at',
                'str_valid_until',
                'str_is_lifetime',
                'sip_issued_at',
                'sip_valid_until',
                'employment_type',
                'fhir_id',
                'fhir_payload',
            ]);
        });
    }
};
