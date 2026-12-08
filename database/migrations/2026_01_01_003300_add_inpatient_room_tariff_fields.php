<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds inpatient room tariff metadata (`code`, `is_active`) to `billing.tariffs`
 * and links each room (`master.locations` with `physical_type = 'ro'`) to at most
 * ONE room tariff (`room_tariff_id`), which child beds (`physical_type = 'bd'`) inherit.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tariffs = SchemaTable::name('billing.tariffs');
        $locations = SchemaTable::name('master.locations');

        Schema::table($tariffs, function (Blueprint $table): void {
            $table->string('code', 48)->nullable()->after('payer_plan_id');
            $table->boolean('is_active')->default(true)->after('effective_to');

            $table->unique(['tenant_id', 'code'], 'uq_tariffs_tenant_code');
            $table->index(['tenant_id', 'care_class', 'is_active'], 'idx_tariffs_tenant_care_class');
        });

        Schema::table($locations, function (Blueprint $table) use ($tariffs): void {
            $table->foreignUuid('room_tariff_id')
                ->nullable()
                ->after('organization_id')
                ->constrained($tariffs)
                ->nullOnDelete();

            $table->index(['tenant_id', 'room_tariff_id'], 'idx_locations_tenant_room_tariff');
        });
    }

    public function down(): void
    {
        $tariffs = SchemaTable::name('billing.tariffs');
        $locations = SchemaTable::name('master.locations');

        Schema::table($locations, function (Blueprint $table): void {
            $table->dropIndex('idx_locations_tenant_room_tariff');
            $table->dropConstrainedForeignId('room_tariff_id');
        });

        Schema::table($tariffs, function (Blueprint $table): void {
            $table->dropIndex('idx_tariffs_tenant_care_class');
            $table->dropUnique('uq_tariffs_tenant_code');
            $table->dropColumn(['code', 'is_active']);
        });
    }
};
