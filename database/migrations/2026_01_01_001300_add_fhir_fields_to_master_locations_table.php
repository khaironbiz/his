<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds HL7 FHIR R4 Location & SATUSEHAT profile columns to `master.locations`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(SchemaTable::name('master.locations'), function (Blueprint $table): void {
            $table->text('description')->nullable()->after('name');
            $table->string('mode', 24)->default('instance')->after('physical_type'); // instance|kind
            $table->string('fhir_status', 24)->default('active')->after('mode'); // active|suspended|inactive
            $table->string('operational_status', 16)->default('U')->after('fhir_status'); // U|O|H|C|K|I (HL7 v2-0116)
            $table->decimal('longitude', 11, 8)->nullable()->after('fhir_id');
            $table->decimal('latitude', 10, 8)->nullable()->after('longitude');
            $table->decimal('altitude', 10, 2)->nullable()->after('latitude');
            $table->string('phone', 32)->nullable()->after('altitude');
            $table->string('email', 180)->nullable()->after('phone');
            $table->jsonb('fhir_payload')->nullable()->after('email');

            $table->index(['tenant_id', 'physical_type'], 'idx_locations_tenant_type');
            $table->index(['tenant_id', 'organization_id'], 'idx_locations_tenant_org');
        });
    }

    public function down(): void
    {
        Schema::table(SchemaTable::name('master.locations'), function (Blueprint $table): void {
            $table->dropIndex('idx_locations_tenant_type');
            $table->dropIndex('idx_locations_tenant_org');
            $table->dropColumn([
                'description', 'mode', 'fhir_status', 'operational_status',
                'longitude', 'latitude', 'altitude', 'phone', 'email', 'fhir_payload',
            ]);
        });
    }
};
