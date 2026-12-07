<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $encounters = SchemaTable::name('clinical.encounters');
        $appointments = SchemaTable::name('clinical.appointments');
        $encLocations = SchemaTable::name('clinical.encounter_locations');

        Schema::table($appointments, function (Blueprint $table): void {
            $table->uuid('practitioner_id')->nullable()->after('schedule_slot_id');
            $table->uuid('location_id')->nullable()->after('practitioner_id');
            $table->uuid('payer_id')->nullable()->after('location_id');
            $table->text('reason_text')->nullable()->after('status');
            $table->string('cancel_reason', 255)->nullable()->after('reason_text');
            $table->uuid('booked_by')->nullable()->after('cancel_reason');

            $table->index(['tenant_id', 'status', 'scheduled_at'], 'idx_appointments_tenant_status_date');
            $table->index(['tenant_id', 'schedule_slot_id'], 'idx_appointments_tenant_slot');
        });

        Schema::table($encounters, function (Blueprint $table) use ($appointments): void {
            $table->foreignUuid('appointment_id')->nullable()->after('patient_id')->constrained($appointments)->nullOnDelete();
            $table->uuid('service_provider_id')->nullable()->after('location_id');
            $table->uuid('payer_id')->nullable()->after('service_provider_id');
            $table->string('sep_number', 64)->nullable()->after('payer_id');
            $table->string('priority_code', 16)->default('R')->after('status');
            $table->string('care_stage', 32)->default('waiting_nurse')->after('priority_code');
            $table->string('admission_source', 32)->default('self')->after('care_stage');
            $table->string('discharge_disposition', 32)->nullable()->after('admission_source');
            $table->text('reason_text')->nullable()->after('discharge_disposition');
            $table->string('queue_number', 32)->nullable()->after('reason_text');
            $table->jsonb('status_history')->nullable()->after('queue_number');
            $table->string('cancel_reason', 255)->nullable()->after('status_history');
            $table->uuid('registered_by')->nullable()->after('cancel_reason');
            $table->string('fhir_id', 64)->nullable()->after('registered_by');
            $table->jsonb('fhir_payload')->nullable()->after('fhir_id');

            $table->index(['tenant_id', 'class', 'status'], 'idx_encounters_tenant_class_status');
            $table->index(['tenant_id', 'care_stage', 'admitted_at'], 'idx_encounters_tenant_stage_admitted');
        });

        Schema::table($encLocations, function (Blueprint $table): void {
            $table->string('status', 24)->default('active')->after('location_id');
        });
    }

    public function down(): void
    {
        $encounters = SchemaTable::name('clinical.encounters');
        $appointments = SchemaTable::name('clinical.appointments');
        $encLocations = SchemaTable::name('clinical.encounter_locations');

        Schema::table($encLocations, function (Blueprint $table): void {
            $table->dropColumn('status');
        });

        Schema::table($encounters, function (Blueprint $table): void {
            $table->dropIndex('idx_encounters_tenant_class_status');
            $table->dropIndex('idx_encounters_tenant_stage_admitted');
            $table->dropForeign(['appointment_id']);
            $table->dropColumn([
                'appointment_id',
                'service_provider_id',
                'payer_id',
                'sep_number',
                'priority_code',
                'care_stage',
                'admission_source',
                'discharge_disposition',
                'reason_text',
                'queue_number',
                'status_history',
                'cancel_reason',
                'registered_by',
                'fhir_id',
                'fhir_payload',
            ]);
        });

        Schema::table($appointments, function (Blueprint $table): void {
            $table->dropIndex('idx_appointments_tenant_status_date');
            $table->dropIndex('idx_appointments_tenant_slot');
            $table->dropColumn([
                'practitioner_id',
                'location_id',
                'payer_id',
                'reason_text',
                'cancel_reason',
                'booked_by',
            ]);
        });
    }
};
