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
        $requests = SchemaTable::name('pharmacy.medication_requests');
        $items = SchemaTable::name('pharmacy.medication_request_items');

        Schema::table($requests, function (Blueprint $table): void {
            $table->string('category', 32)->nullable()->after('priority');
        });

        Schema::table($items, function (Blueprint $table): void {
            $table->string('compound_code', 64)->nullable()->after('compound_name');
            $table->string('medication_type', 16)->nullable()->after('is_compound');
            $table->string('timing_when', 16)->nullable()->after('frequency');
            $table->boolean('until_finished')->default(false)->after('timing_when');
            $table->unsignedSmallInteger('dispense_interval_days')->default(1)->after('instructions');
            $table->unsignedSmallInteger('repeats_allowed')->default(0)->after('dispense_interval_days');
            $table->timestampTz('validity_start')->nullable()->after('repeats_allowed');
            $table->timestampTz('validity_end')->nullable()->after('validity_start');
        });
    }

    public function down(): void
    {
        $requests = SchemaTable::name('pharmacy.medication_requests');
        $items = SchemaTable::name('pharmacy.medication_request_items');

        Schema::table($items, function (Blueprint $table): void {
            $table->dropColumn([
                'compound_code',
                'medication_type',
                'timing_when',
                'until_finished',
                'dispense_interval_days',
                'repeats_allowed',
                'validity_start',
                'validity_end',
            ]);
        });

        Schema::table($requests, function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }
};
