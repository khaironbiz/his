<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 9: Remaining 2 `audit` tables (`patient_consents`, `integration_logs`),
 * completing all 103 tables across 7 PostgreSQL schemas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $patients = SchemaTable::name('clinical.patients');

        Schema::create(SchemaTable::name('audit.patient_consents'), function (Blueprint $table) use ($tenants, $patients): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained($patients)->cascadeOnDelete();
            $table->string('consent_type', 48); // general|tindakan|SATUSEHAT
            $table->string('status', 24)->default('active');
            $table->timestamp('signed_at');
            $table->string('document_ref', 255)->nullable();
            $table->index(['tenant_id', 'patient_id'], 'idx_consents_patient');
        });

        Schema::create(SchemaTable::name('audit.integration_logs'), function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('channel', 48); // SATUSEHAT|BPJS_VCLAIM|ANTROL|LIS|PACS
            $table->string('endpoint', 255);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->jsonb('request_payload')->nullable();
            $table->jsonb('response_payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'channel', 'created_at'], 'idx_integration_logs_channel');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(SchemaTable::name('audit.integration_logs'));
        Schema::dropIfExists(SchemaTable::name('audit.patient_consents'));
    }
};
