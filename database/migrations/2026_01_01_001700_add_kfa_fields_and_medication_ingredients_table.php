<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penyempurnaan KFA Kemenkes RI (POA / POV / BZA) pada `pharmacy.medications`
 * dan penambahan tabel multi-kandungan `pharmacy.medication_ingredients` (FHIR Medication.ingredient)
 * lengkap dengan aktivasi PostgreSQL Multi-Tenant RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $medications = SchemaTable::name('pharmacy.medications');
        $ingredients = SchemaTable::name('pharmacy.medication_ingredients');

        Schema::table($medications, function (Blueprint $table): void {
            $table->string('kfa_type', 16)->nullable()->after('kfa_code'); // poa|pov|bza
            $table->string('kfa_pov_code', 64)->nullable()->after('kfa_type');
            $table->string('kfa_display', 255)->nullable()->after('kfa_pov_code');
            $table->string('kfa_dosage_form_code', 32)->nullable()->after('dosage_form'); // e.g. BS066, BS019
            $table->string('kfa_dosage_form_name', 120)->nullable()->after('kfa_dosage_form_code');
            $table->string('nie_bpom', 64)->nullable()->after('kfa_dosage_form_name');
            $table->string('manufacturer_name', 180)->nullable()->after('nie_bpom');
            $table->boolean('is_generic')->default(true)->after('manufacturer_name');
            $table->boolean('is_active')->default(true)->after('is_psychotropic');

            $table->index(['tenant_id', 'kfa_code'], 'idx_medications_tenant_kfa');
            $table->index(['tenant_id', 'kfa_pov_code'], 'idx_medications_tenant_kfa_pov');
        });

        Schema::create($ingredients, function (Blueprint $table) use ($tenants, $medications): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('medication_id')->constrained($medications)->cascadeOnDelete();
            $table->string('kfa_substance_code', 64)->nullable(); // Kode KFA BZA (Bahan Zat Aktif)
            $table->string('substance_code', 64)->nullable(); // Kode zat aktif internal (Allergy CDS & DDI)
            $table->string('substance_name', 200);
            $table->boolean('is_active')->default(true); // FHIR Medication.ingredient.isActive
            $table->decimal('strength_numerator_value', 14, 4)->nullable();
            $table->string('strength_numerator_uom', 32)->nullable(); // UCUM (mg, mcg, IU, mL, %)
            $table->decimal('strength_denominator_value', 14, 4)->default(1);
            $table->string('strength_denominator_uom', 32)->nullable(); // UCUM / v3-orderableDrugForm (TAB, CAP, mL)
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['tenant_id', 'medication_id', 'sort_order'], 'idx_med_ingredients_tenant_med');
            $table->index(['tenant_id', 'kfa_substance_code'], 'idx_med_ingredients_tenant_kfa');
            $table->index(['tenant_id', 'substance_code'], 'idx_med_ingredients_tenant_substance');
        });

        if (SchemaTable::isPostgres()) {
            DB::unprepared(<<<'SQL'
                ALTER TABLE pharmacy.medication_ingredients ENABLE ROW LEVEL SECURITY;
                ALTER TABLE pharmacy.medication_ingredients FORCE ROW LEVEL SECURITY;
                DROP POLICY IF EXISTS tenant_isolation_policy ON pharmacy.medication_ingredients;
                CREATE POLICY tenant_isolation_policy ON pharmacy.medication_ingredients
                    USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID)
                    WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID);
            SQL);
        }
    }

    public function down(): void
    {
        $medications = SchemaTable::name('pharmacy.medications');
        $ingredients = SchemaTable::name('pharmacy.medication_ingredients');

        if (SchemaTable::isPostgres()) {
            DB::unprepared('DROP POLICY IF EXISTS tenant_isolation_policy ON pharmacy.medication_ingredients;');
        }

        Schema::dropIfExists($ingredients);

        Schema::table($medications, function (Blueprint $table): void {
            $table->dropIndex('idx_medications_tenant_kfa');
            $table->dropIndex('idx_medications_tenant_kfa_pov');
            $table->dropColumn([
                'kfa_type',
                'kfa_pov_code',
                'kfa_display',
                'kfa_dosage_form_code',
                'kfa_dosage_form_name',
                'nie_bpom',
                'manufacturer_name',
                'is_generic',
                'is_active',
            ]);
        });
    }
};
