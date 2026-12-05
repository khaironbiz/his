<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds HL7 FHIR R4 Organization & SATUSEHAT profile columns to `master.organizations`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table(SchemaTable::name('master.organizations'), function (Blueprint $table): void {
            $table->string('type_code', 32)->default('dept')->after('code'); // prov|dept|team|govt|ins|edu|other
            $table->string('alias', 180)->nullable()->after('name');
            $table->string('phone', 32)->nullable()->after('fhir_id');
            $table->string('email', 180)->nullable()->after('phone');
            $table->string('website', 180)->nullable()->after('email');
            $table->string('address_line', 255)->nullable()->after('website');
            $table->string('province_code', 16)->nullable()->after('address_line');
            $table->string('city_code', 16)->nullable()->after('province_code');
            $table->string('district_code', 16)->nullable()->after('city_code');
            $table->string('village_code', 16)->nullable()->after('district_code');
            $table->string('postal_code', 10)->nullable()->after('village_code');
            $table->jsonb('fhir_payload')->nullable()->after('postal_code');
        });
    }

    public function down(): void
    {
        Schema::table(SchemaTable::name('master.organizations'), function (Blueprint $table): void {
            $table->dropColumn([
                'type_code', 'alias', 'phone', 'email', 'website',
                'address_line', 'province_code', 'city_code', 'district_code',
                'village_code', 'postal_code', 'fhir_payload',
            ]);
        });
    }
};
