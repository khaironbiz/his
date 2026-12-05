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
        $medications = SchemaTable::name('pharmacy.medications');
        $items = SchemaTable::name('pharmacy.medication_request_items');

        Schema::table($medications, function (Blueprint $table): void {
            $table->string('dosage_form', 24)->nullable()->after('atc_code');
        });

        Schema::table($items, function (Blueprint $table): void {
            $table->string('dosage_form', 24)->nullable()->after('qty');
        });
    }

    public function down(): void
    {
        $medications = SchemaTable::name('pharmacy.medications');
        $items = SchemaTable::name('pharmacy.medication_request_items');

        Schema::table($items, function (Blueprint $table): void {
            $table->dropColumn('dosage_form');
        });

        Schema::table($medications, function (Blueprint $table): void {
            $table->dropColumn('dosage_form');
        });
    }
};
