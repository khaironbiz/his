<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5: Schema `clinical` Care & Diagnostics (15 tenant-scoped tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $encounters = SchemaTable::name('clinical.encounters');
        $carePlans = SchemaTable::name('clinical.care_plans');
        $serviceReqs = SchemaTable::name('clinical.service_requests');
        $diagReports = SchemaTable::name('clinical.diagnostic_reports');
        $surgSchedules = SchemaTable::name('clinical.surgical_schedules');

        Schema::create(SchemaTable::name('clinical.clinical_notes'), function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->uuid('author_id');
            $table->uuid('profession_id')->nullable();
            $table->text('subjective')->nullable();
            $table->text('objective')->nullable();
            $table->text('assessment')->nullable();
            $table->text('plan')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->uuid('verified_by_dpjp_id')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id', 'created_at'], 'idx_clinical_notes_enc');
        });

        Schema::create($carePlans, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->uuid('profession_id')->nullable();
            $table->string('standard', 32)->default('SDKI'); // SDKI|ADIME|PHYSIO
            $table->text('goal');
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_care_plans_enc');
        });

        Schema::create(SchemaTable::name('clinical.care_plan_activities'), function (Blueprint $table) use ($tenants, $carePlans): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('care_plan_id')->constrained($carePlans)->cascadeOnDelete();
            $table->text('description');
            $table->string('status', 24)->default('scheduled');
            $table->timestamp('performed_at')->nullable();
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.procedures'), function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('display', 255);
            $table->uuid('performer_id')->nullable();
            $table->uuid('assistant_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_procedures_enc');
        });

        Schema::create($serviceReqs, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->string('category', 32); // lab|radiology|consult|rehab
            $table->uuid('requester_id')->nullable();
            $table->string('status', 24)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_service_requests_enc');
        });

        Schema::create(SchemaTable::name('clinical.specimens'), function (Blueprint $table) use ($tenants, $serviceReqs): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('service_request_id')->constrained($serviceReqs)->cascadeOnDelete();
            $table->string('barcode', 64);
            $table->string('sample_type', 64);
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'barcode'], 'uq_specimens_tenant_barcode');
        });

        Schema::create($diagReports, function (Blueprint $table) use ($tenants, $serviceReqs, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('service_request_id')->constrained($serviceReqs)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->string('dicom_study_uid', 128)->nullable();
            $table->text('conclusion')->nullable();
            $table->string('status', 24)->default('preliminary');
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.diagnostic_report_observations'), function (Blueprint $table) use ($tenants, $diagReports): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('diagnostic_report_id')->constrained($diagReports)->cascadeOnDelete();
            $table->uuid('observation_id');
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.imaging_studies'), function (Blueprint $table) use ($tenants, $diagReports): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('diagnostic_report_id')->constrained($diagReports)->cascadeOnDelete();
            $table->string('dicom_study_uid', 128);
            $table->string('modality', 24);
            $table->unsignedInteger('series_count')->default(1);
            $table->string('pacs_viewer_url', 255)->nullable();
            $table->timestamps();
        });

        Schema::create($surgSchedules, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->uuid('operating_room_id')->nullable();
            $table->uuid('surgeon_id')->nullable();
            $table->uuid('anesthesiologist_id')->nullable();
            $table->timestamp('scheduled_at');
            $table->string('status', 24)->default('scheduled');
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.surgical_records'), function (Blueprint $table) use ($tenants, $surgSchedules): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('surgical_schedule_id')->constrained($surgSchedules)->cascadeOnDelete();
            $table->jsonb('who_checklist')->nullable();
            $table->text('operation_notes')->nullable();
            $table->text('anesthesia_notes')->nullable();
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.nursing_assessments'), function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->unsignedTinyInteger('fall_risk_score')->nullable();
            $table->unsignedTinyInteger('braden_score')->nullable();
            $table->unsignedTinyInteger('nutrition_score')->nullable();
            $table->uuid('assessed_by')->nullable();
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.fluid_balances'), function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->decimal('intake_ml', 10, 2)->default(0);
            $table->decimal('output_ml', 10, 2)->default(0);
            $table->timestamp('recorded_at');
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.discharge_summaries'), function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->string('discharge_condition', 64);
            $table->text('followup_instructions')->nullable();
            $table->text('discharge_medications')->nullable();
            $table->timestamps();
        });

        Schema::create(SchemaTable::name('clinical.referrals'), function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->string('direction', 24)->default('external'); // internal|external
            $table->string('target_facility', 180)->nullable();
            $table->string('channel', 32)->nullable(); // SISRUTE|P-Care|VClaim
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'clinical.referrals', 'clinical.discharge_summaries', 'clinical.fluid_balances',
            'clinical.nursing_assessments', 'clinical.surgical_records', 'clinical.surgical_schedules',
            'clinical.imaging_studies', 'clinical.diagnostic_report_observations', 'clinical.diagnostic_reports',
            'clinical.specimens', 'clinical.service_requests', 'clinical.procedures',
            'clinical.care_plan_activities', 'clinical.care_plans', 'clinical.clinical_notes',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
