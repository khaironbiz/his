<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds HL7 FHIR R4 / SATUSEHAT HealthcareService profile columns to `master.healthcare_services`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(SchemaTable::name('master.healthcare_services'), function (Blueprint $table): void {
            $table->string('fhir_id', 64)->nullable()->after('category');
            $table->string('service_type_code', 32)->nullable()->after('fhir_id');
            $table->string('service_type_display', 180)->nullable()->after('service_type_code');
            $table->string('specialty_code', 32)->nullable()->after('service_type_display');
            $table->string('specialty_display', 180)->nullable()->after('specialty_code');
            $table->text('comment')->nullable()->after('specialty_display');
            $table->text('extra_details')->nullable()->after('comment');
            $table->string('phone', 32)->nullable()->after('extra_details');
            $table->string('email', 180)->nullable()->after('phone');
            $table->boolean('appointment_required')->default(false)->after('email');
            $table->jsonb('available_times')->nullable()->after('appointment_required');
            $table->jsonb('fhir_payload')->nullable()->after('available_times');
        });
    }

    public function down(): void
    {
        Schema::table(SchemaTable::name('master.healthcare_services'), function (Blueprint $table): void {
            $table->dropColumn([
                'fhir_id',
                'service_type_code',
                'service_type_display',
                'specialty_code',
                'specialty_display',
                'comment',
                'extra_details',
                'phone',
                'email',
                'appointment_required',
                'available_times',
                'fhir_payload',
            ]);
        });
    }
};
