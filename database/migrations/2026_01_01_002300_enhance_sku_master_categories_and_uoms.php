<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penyempurnaan skema Manajemen Master SKU Lintas Gudang (Farmasi / Umum / Gizi):
 * - `procurement.item_categories`: tambah `warehouse_scope`, `sku_prefix`, `description`, `is_active`
 * - `procurement.inventory_items`: tambah `storage_condition`, `description`
 * - `procurement.item_uoms`: tambah `is_purchase_uom`, `is_dispense_uom`, `is_active`, unique `(tenant_id, inventory_item_id, uom_name)`
 */
return new class extends Migration
{
    public function up(): void
    {
        $categories = SchemaTable::name('procurement.item_categories');
        $items = SchemaTable::name('procurement.inventory_items');
        $uoms = SchemaTable::name('procurement.item_uoms');

        Schema::table($categories, function (Blueprint $table) use ($categories): void {
            if (! Schema::hasColumn($categories, 'warehouse_scope')) {
                $table->string('warehouse_scope', 24)->default('pharmacy')->after('name');
            }
            if (! Schema::hasColumn($categories, 'sku_prefix')) {
                $table->string('sku_prefix', 16)->nullable()->after('warehouse_scope');
            }
            if (! Schema::hasColumn($categories, 'description')) {
                $table->text('description')->nullable()->after('sku_prefix');
            }
            if (! Schema::hasColumn($categories, 'is_active')) {
                $table->boolean('is_active')->default(true)->after('description');
            }

            $table->index(['tenant_id', 'warehouse_scope', 'is_active'], 'idx_item_categories_tenant_scope_active');
        });

        Schema::table($items, function (Blueprint $table) use ($items): void {
            if (! Schema::hasColumn($items, 'storage_condition')) {
                $table->string('storage_condition', 32)->nullable()->after('base_uom');
            }
            if (! Schema::hasColumn($items, 'description')) {
                $table->text('description')->nullable()->after('storage_condition');
            }
        });

        Schema::table($uoms, function (Blueprint $table) use ($uoms): void {
            if (! Schema::hasColumn($uoms, 'is_purchase_uom')) {
                $table->boolean('is_purchase_uom')->default(false)->after('conversion_factor');
            }
            if (! Schema::hasColumn($uoms, 'is_dispense_uom')) {
                $table->boolean('is_dispense_uom')->default(false)->after('is_purchase_uom');
            }
            if (! Schema::hasColumn($uoms, 'is_active')) {
                $table->boolean('is_active')->default(true)->after('is_dispense_uom');
            }

            $table->unique(['tenant_id', 'inventory_item_id', 'uom_name'], 'uq_item_uoms_tenant_item_uom');
        });
    }

    public function down(): void
    {
        $categories = SchemaTable::name('procurement.item_categories');
        $items = SchemaTable::name('procurement.inventory_items');
        $uoms = SchemaTable::name('procurement.item_uoms');

        Schema::table($uoms, function (Blueprint $table): void {
            $table->dropUnique('uq_item_uoms_tenant_item_uom');
            $table->dropColumn(['is_purchase_uom', 'is_dispense_uom', 'is_active']);
        });

        Schema::table($items, function (Blueprint $table): void {
            $table->dropColumn(['storage_condition', 'description']);
        });

        Schema::table($categories, function (Blueprint $table): void {
            $table->dropIndex('idx_item_categories_tenant_scope_active');
            $table->dropColumn(['warehouse_scope', 'sku_prefix', 'description', 'is_active']);
        });
    }
};
