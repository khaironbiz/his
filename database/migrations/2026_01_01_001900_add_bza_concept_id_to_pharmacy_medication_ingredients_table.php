<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan foreign key `bza_concept_id` pada `pharmacy.medication_ingredients`
 * yang mereferensikan katalog global KFA BZA di `master.terminology_concepts`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ingredients = SchemaTable::name('pharmacy.medication_ingredients');
        $concepts = SchemaTable::name('master.terminology_concepts');

        Schema::table($ingredients, function (Blueprint $table) use ($concepts): void {
            $table->foreignUuid('bza_concept_id')
                ->nullable()
                ->after('medication_id')
                ->constrained($concepts)
                ->nullOnDelete();

            $table->index(['tenant_id', 'bza_concept_id'], 'idx_med_ingredients_tenant_bza');
        });
    }

    public function down(): void
    {
        $ingredients = SchemaTable::name('pharmacy.medication_ingredients');

        Schema::table($ingredients, function (Blueprint $table): void {
            $table->dropIndex('idx_med_ingredients_tenant_bza');
            $table->dropConstrainedForeignId('bza_concept_id');
        });
    }
};
