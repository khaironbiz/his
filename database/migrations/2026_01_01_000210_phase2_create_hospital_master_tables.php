<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 (2/2): Tenant-scoped Hospital Master Tables (13 tables).
 * professions, organizations, locations, healthcare_services, healthcare_service_locations,
 * practitioners, practitioner_roles, schedules, schedule_slots, payers, payer_plans,
 * document_sequences, tenant_settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $users = SchemaTable::name('master.users');
        $professions = SchemaTable::name('master.professions');
        $organizations = SchemaTable::name('master.organizations');
        $locations = SchemaTable::name('master.locations');
        $services = SchemaTable::name('master.healthcare_services');
        $serviceLocations = SchemaTable::name('master.healthcare_service_locations');
        $practitioners = SchemaTable::name('master.practitioners');
        $practitionerRoles = SchemaTable::name('master.practitioner_roles');
        $schedules = SchemaTable::name('master.schedules');
        $scheduleSlots = SchemaTable::name('master.schedule_slots');
        $payers = SchemaTable::name('master.payers');
        $payerPlans = SchemaTable::name('master.payer_plans');
        $docSequences = SchemaTable::name('master.document_sequences');
        $tenantSettings = SchemaTable::name('master.tenant_settings');

        Schema::create($professions, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->boolean('is_clinical')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_professions_tenant_code');
        });

        Schema::create($organizations, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->string('fhir_id', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_organizations_tenant_code');
            $table->index(['tenant_id', 'parent_id'], 'idx_organizations_parent');
        });

        Schema::create($locations, function (Blueprint $table) use ($tenants, $organizations): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('parent_id')->nullable();
            $table->foreignUuid('organization_id')->nullable()->constrained($organizations)->nullOnDelete();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->string('physical_type', 32)->default('room'); // building|floor|ward|room|bed
            $table->string('status', 24)->default('available'); // available|occupied|cleaning|maintenance
            $table->string('fhir_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_locations_tenant_code');
            $table->index(['tenant_id', 'status'], 'idx_locations_tenant_status');
        });

        Schema::create($services, function (Blueprint $table) use ($tenants, $organizations): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained($organizations)->nullOnDelete();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->string('category', 48)->default('outpatient'); // emergency|outpatient|inpatient|icu|ibs|hemodialysis
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_services_tenant_code');
        });

        Schema::create($serviceLocations, function (Blueprint $table) use ($tenants, $services, $locations): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('healthcare_service_id')->constrained($services)->cascadeOnDelete();
            $table->foreignUuid('location_id')->constrained($locations)->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'healthcare_service_id', 'location_id'], 'uq_service_locations_tenant');
        });

        Schema::create($practitioners, function (Blueprint $table) use ($tenants, $users, $professions): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained($users)->nullOnDelete();
            $table->foreignUuid('profession_id')->constrained($professions)->restrictOnDelete();
            $table->string('full_name', 180);
            $table->string('str_number', 64)->nullable();
            $table->string('sip_number', 64)->nullable();
            $table->string('ihs_practitioner_id', 64)->nullable();
            $table->string('specialty', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'profession_id'], 'idx_practitioners_tenant_prof');
        });

        Schema::create($practitionerRoles, function (Blueprint $table) use ($tenants, $practitioners, $organizations, $services): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('practitioner_id')->constrained($practitioners)->cascadeOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained($organizations)->nullOnDelete();
            $table->foreignUuid('healthcare_service_id')->nullable()->constrained($services)->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'practitioner_id'], 'idx_practitioner_roles_practitioner');
        });

        Schema::create($schedules, function (Blueprint $table) use ($tenants, $practitionerRoles, $locations): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('practitioner_role_id')->constrained($practitionerRoles)->cascadeOnDelete();
            $table->foreignUuid('location_id')->nullable()->constrained($locations)->nullOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1=Mon .. 7=Sun
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('quota')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'day_of_week'], 'idx_schedules_tenant_day');
        });

        Schema::create($scheduleSlots, function (Blueprint $table) use ($tenants, $schedules): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('schedule_id')->constrained($schedules)->cascadeOnDelete();
            $table->timestamp('start_at');
            $table->timestamp('end_at');
            $table->string('status', 24)->default('free'); // free|busy|blocked
            $table->timestamps();

            $table->index(['tenant_id', 'schedule_id', 'start_at'], 'idx_slots_tenant_schedule');
        });

        Schema::create($payers, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->string('type', 32); // self_pay|bpjs|insurance|corporate
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_payers_tenant_code');
        });

        Schema::create($payerPlans, function (Blueprint $table) use ($tenants, $payers): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('payer_id')->constrained($payers)->cascadeOnDelete();
            $table->string('class_name', 64);
            $table->jsonb('coverage_rules')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'payer_id'], 'idx_payer_plans_tenant_payer');
        });

        Schema::create($docSequences, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('doc_type', 32); // MRN|SEP|RX|INV|JRN|PO
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month')->default(0);
            $table->string('prefix', 24)->default('');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'doc_type', 'year', 'month'], 'uq_doc_sequences_tenant');
        });

        Schema::create($tenantSettings, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('key', 120);
            $table->jsonb('value')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'key'], 'uq_tenant_settings_key');
        });
    }

    public function down(): void
    {
        foreach ([
            'master.tenant_settings',
            'master.document_sequences',
            'master.payer_plans',
            'master.payers',
            'master.schedule_slots',
            'master.schedules',
            'master.practitioner_roles',
            'master.practitioners',
            'master.healthcare_service_locations',
            'master.healthcare_services',
            'master.locations',
            'master.organizations',
            'master.professions',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
