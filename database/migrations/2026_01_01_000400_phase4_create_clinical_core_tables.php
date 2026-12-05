<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4: Schema `clinical` Core (11 tenant-scoped tables).
 * Includes `clinical.observations` (RANGE partitioned by `effective_at` on PostgreSQL).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $patients = SchemaTable::name('clinical.patients');
        $patientIds = SchemaTable::name('clinical.patient_identifiers');
        $patientContacts = SchemaTable::name('clinical.patient_contacts');
        $appointments = SchemaTable::name('clinical.appointments');
        $encounters = SchemaTable::name('clinical.encounters');
        $encParticipants = SchemaTable::name('clinical.encounter_participants');
        $encLocations = SchemaTable::name('clinical.encounter_locations');
        $triages = SchemaTable::name('clinical.triage_assessments');
        $observations = SchemaTable::name('clinical.observations');
        $allergies = SchemaTable::name('clinical.allergy_intolerances');
        $conditions = SchemaTable::name('clinical.conditions');

        Schema::create($patients, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('mrn', 48);
            $table->string('full_name', 180);
            $table->string('gender', 16)->default('unknown'); // male|female|other|unknown
            $table->date('birth_date')->nullable();
            $table->text('nik_encrypted')->nullable();
            $table->string('nik_hash', 64)->nullable();
            $table->string('ihs_patient_id', 64)->nullable();
            $table->jsonb('fhir_payload')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'mrn'], 'uq_patients_tenant_mrn');
            $table->index(['tenant_id', 'nik_hash'], 'idx_patients_tenant_nik');
        });

        Schema::create($patientIds, function (Blueprint $table) use ($tenants, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->string('system', 64); // nik|bpjs|passport|legacy_mrn
            $table->string('value', 120);
            $table->timestamps();
            $table->index(['tenant_id', 'patient_id'], 'idx_patient_ids_patient');
        });

        Schema::create($patientContacts, function (Blueprint $table) use ($tenants, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->string('relationship', 48);
            $table->string('name', 160);
            $table->string('phone', 32)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'patient_id'], 'idx_patient_contacts_patient');
        });

        Schema::create($appointments, function (Blueprint $table) use ($tenants, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->uuid('schedule_slot_id')->nullable();
            $table->string('queue_number', 32)->nullable();
            $table->string('status', 24)->default('booked');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'scheduled_at'], 'idx_appointments_tenant_date');
        });

        Schema::create($encounters, function (Blueprint $table) use ($tenants, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->string('encounter_number', 64);
            $table->string('class', 24)->default('RJ'); // IGD|RJ|RI|PENUNJANG
            $table->string('status', 24)->default('in-progress'); // planned|arrived|in-progress|finished|cancelled
            $table->uuid('dpjp_practitioner_id')->nullable();
            $table->uuid('location_id')->nullable();
            $table->timestamp('admitted_at')->useCurrent();
            $table->timestamp('discharged_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'encounter_number'], 'uq_encounters_tenant_number');
            $table->index(['tenant_id', 'patient_id', 'status'], 'idx_encounters_tenant_patient');
        });

        Schema::create($encParticipants, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->uuid('practitioner_id');
            $table->string('role', 48); // dpjp|consultant|primary_nurse
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_enc_participants_enc');
        });

        Schema::create($encLocations, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->uuid('location_id');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_enc_locations_enc');
        });

        Schema::create($triages, function (Blueprint $table) use ($tenants, $encounters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->string('scale', 16)->default('ESI'); // ESI|ATS
            $table->unsignedTinyInteger('acuity_level')->default(3);
            $table->text('chief_complaint');
            $table->unsignedTinyInteger('gcs')->nullable();
            $table->unsignedTinyInteger('pain_score')->nullable();
            $table->uuid('assessed_by')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_triages_enc');
        });

        if (SchemaTable::isPostgres()) {
            DB::statement(<<<'SQL'
                CREATE TABLE clinical.observations (
                    id UUID NOT NULL,
                    tenant_id UUID NOT NULL REFERENCES master.tenants(id) ON DELETE CASCADE,
                    encounter_id UUID NOT NULL REFERENCES clinical.encounters(id) ON DELETE CASCADE,
                    patient_id UUID NOT NULL REFERENCES clinical.patients(id) ON DELETE CASCADE,
                    loinc_code VARCHAR(32) NOT NULL,
                    display_name VARCHAR(120) NOT NULL,
                    value_numeric NUMERIC(12,4),
                    value_string VARCHAR(255),
                    unit VARCHAR(32),
                    interpretation VARCHAR(24) DEFAULT 'normal',
                    recorded_by UUID,
                    effective_at TIMESTAMPTZ NOT NULL,
                    created_at TIMESTAMPTZ,
                    updated_at TIMESTAMPTZ,
                    PRIMARY KEY (id, effective_at)
                ) PARTITION BY RANGE (effective_at)
            SQL);
            DB::statement('CREATE TABLE clinical.observations_default PARTITION OF clinical.observations DEFAULT');
            DB::statement('CREATE INDEX idx_observations_tenant_enc ON clinical.observations (tenant_id, encounter_id, effective_at DESC)');
        } else {
            Schema::create($observations, function (Blueprint $table) use ($tenants, $encounters, $patients): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
                $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
                $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
                $table->string('loinc_code', 32);
                $table->string('display_name', 120);
                $table->decimal('value_numeric', 12, 4)->nullable();
                $table->string('value_string', 255)->nullable();
                $table->string('unit', 32)->nullable();
                $table->string('interpretation', 24)->default('normal'); // normal|high|low|critical
                $table->uuid('recorded_by')->nullable();
                $table->timestamp('effective_at');
                $table->timestamps();
                $table->index(['tenant_id', 'encounter_id', 'effective_at'], 'idx_observations_tenant_enc');
            });
        }

        Schema::create($allergies, function (Blueprint $table) use ($tenants, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->string('substance_code', 64);
            $table->string('substance_name', 180);
            $table->string('category', 24)->default('medication'); // medication|food|environment
            $table->string('criticality', 24)->default('high'); // low|high|unable-to-assess
            $table->string('reaction', 255)->nullable();
            $table->string('clinical_status', 24)->default('active'); // active|inactive|resolved
            $table->uuid('recorded_by')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'patient_id', 'clinical_status'], 'idx_allergies_patient_active');
        });

        Schema::create($conditions, function (Blueprint $table) use ($tenants, $encounters, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('encounter_id')->constrained($encounters)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->string('code', 32); // ICD-10/11 or SNOMED CT
            $table->string('display', 255);
            $table->string('type', 24)->default('working'); // admission|working|primary|secondary|discharge
            $table->uuid('recorded_by')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'encounter_id'], 'idx_conditions_enc');
        });
    }

    public function down(): void
    {
        foreach ([
            'clinical.conditions', 'clinical.allergy_intolerances', 'clinical.observations',
            'clinical.triage_assessments', 'clinical.encounter_locations', 'clinical.encounter_participants',
            'clinical.encounters', 'clinical.appointments', 'clinical.patient_contacts',
            'clinical.patient_identifiers', 'clinical.patients',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
