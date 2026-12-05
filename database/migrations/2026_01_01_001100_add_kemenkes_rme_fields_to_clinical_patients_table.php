<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds full Kamus Data RME Kemenkes RI (KMK HK.01.07/MENKES/1423/2022) &
 * SATUSEHAT FHIR R4 Patient fields + optional `user_id` link to `clinical.patients`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $patients = SchemaTable::name('clinical.patients');

        Schema::table($patients, function (Blueprint $table): void {
            // Optional link to staff/portal account in `master.users`
            $table->uuid('user_id')->nullable()->after('tenant_id');

            // Kemenkes Demographic Identity
            $table->string('mother_name', 180)->nullable()->after('full_name');
            $table->text('mother_nik_encrypted')->nullable()->after('nik_hash');
            $table->string('mother_nik_hash', 64)->nullable()->after('mother_nik_encrypted');
            $table->string('birth_place', 120)->nullable()->after('gender');
            $table->string('religion_code', 16)->nullable()->after('birth_date');
            $table->string('marital_status_code', 16)->nullable()->after('religion_code');
            $table->string('education_code', 16)->nullable()->after('marital_status_code');
            $table->string('occupation_code', 16)->nullable()->after('education_code');
            $table->string('ethnicity', 64)->nullable()->after('occupation_code');
            $table->string('language_code', 16)->default('id')->after('ethnicity');
            $table->string('citizenship', 8)->default('WNI')->after('language_code');
            $table->string('country_code', 8)->default('ID')->after('citizenship');

            // Structured KTP Address (Kemendagri Administrative Codes for SATUSEHAT)
            $table->string('ktp_address_line', 255)->nullable();
            $table->string('ktp_rt', 8)->nullable();
            $table->string('ktp_rw', 8)->nullable();
            $table->string('ktp_village_code', 16)->nullable();
            $table->string('ktp_district_code', 16)->nullable();
            $table->string('ktp_city_code', 16)->nullable();
            $table->string('ktp_province_code', 16)->nullable();
            $table->string('ktp_postal_code', 10)->nullable();

            // Structured Domicile Address
            $table->boolean('domicile_same_as_ktp')->default(true);
            $table->string('domicile_address_line', 255)->nullable();
            $table->string('domicile_rt', 8)->nullable();
            $table->string('domicile_rw', 8)->nullable();
            $table->string('domicile_village_code', 16)->nullable();
            $table->string('domicile_district_code', 16)->nullable();
            $table->string('domicile_city_code', 16)->nullable();
            $table->string('domicile_province_code', 16)->nullable();
            $table->string('domicile_postal_code', 10)->nullable();

            // Direct Patient Contacts
            $table->string('mobile_phone', 32)->nullable();
            $table->string('home_phone', 32)->nullable();
            $table->string('email', 180)->nullable();

            // Special Status (Newborn / Multiple Birth / Unknown IGD / Deceased)
            $table->boolean('is_newborn')->default(false);
            $table->unsignedTinyInteger('multiple_birth_order')->nullable();
            $table->boolean('is_unknown_identity')->default(false);
            $table->boolean('is_deceased')->default(false);
            $table->timestamp('deceased_at')->nullable();

            $table->index(['tenant_id', 'user_id'], 'idx_patients_tenant_user');
            $table->index(['tenant_id', 'mother_nik_hash'], 'idx_patients_tenant_mother_nik');
        });
    }

    public function down(): void
    {
        $patients = SchemaTable::name('clinical.patients');

        Schema::table($patients, function (Blueprint $table): void {
            $table->dropIndex('idx_patients_tenant_user');
            $table->dropIndex('idx_patients_tenant_mother_nik');
            $table->dropColumn([
                'user_id', 'mother_name', 'mother_nik_encrypted', 'mother_nik_hash',
                'birth_place', 'religion_code', 'marital_status_code', 'education_code',
                'occupation_code', 'ethnicity', 'language_code', 'citizenship', 'country_code',
                'ktp_address_line', 'ktp_rt', 'ktp_rw', 'ktp_village_code', 'ktp_district_code',
                'ktp_city_code', 'ktp_province_code', 'ktp_postal_code',
                'domicile_same_as_ktp', 'domicile_address_line', 'domicile_rt', 'domicile_rw',
                'domicile_village_code', 'domicile_district_code', 'domicile_city_code',
                'domicile_province_code', 'domicile_postal_code',
                'mobile_phone', 'home_phone', 'email',
                'is_newborn', 'multiple_birth_order', 'is_unknown_identity', 'is_deceased', 'deceased_at',
            ]);
        });
    }
};
