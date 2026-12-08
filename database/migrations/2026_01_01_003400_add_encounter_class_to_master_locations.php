<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds single-encounter-class classification (`RJ` | `RI` | `IGD`) to Ward locations
 * (`master.locations` with `physical_type = 'wa'`). Child rooms (`ro`) and beds (`bd`)
 * inherit the encounter class from their enclosing Ward.
 */
return new class extends Migration
{
    public function up(): void
    {
        $locations = SchemaTable::name('master.locations');

        Schema::table($locations, function (Blueprint $table): void {
            $table->string('encounter_class', 24)->nullable()->after('physical_type');
            $table->index(['tenant_id', 'physical_type', 'encounter_class'], 'idx_locations_tenant_encounter_class');
        });
    }

    public function down(): void
    {
        $locations = SchemaTable::name('master.locations');

        Schema::table($locations, function (Blueprint $table): void {
            $table->dropIndex('idx_locations_tenant_encounter_class');
            $table->dropColumn('encounter_class');
        });
    }
};
