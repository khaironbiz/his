<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: Schema `procurement` (13 tenant-scoped tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $vendors = SchemaTable::name('procurement.vendors');
        $categories = SchemaTable::name('procurement.item_categories');
        $items = SchemaTable::name('procurement.inventory_items');
        $uoms = SchemaTable::name('procurement.item_uoms');
        $warehouses = SchemaTable::name('procurement.warehouses');
        $batches = SchemaTable::name('procurement.stock_batches');
        $movements = SchemaTable::name('procurement.stock_movements');
        $prs = SchemaTable::name('procurement.purchase_requisitions');
        $pos = SchemaTable::name('procurement.purchase_orders');
        $poItems = SchemaTable::name('procurement.purchase_order_items');
        $grns = SchemaTable::name('procurement.goods_receipts');
        $grnItems = SchemaTable::name('procurement.goods_receipt_items');
        $opnames = SchemaTable::name('procurement.stock_opnames');

        Schema::create($vendors, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->string('type', 32)->default('pbf'); // pbf|alkes|general
            $table->string('npwp', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code'], 'uq_vendors_tenant_code');
        });

        Schema::create($categories, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['tenant_id', 'code'], 'uq_item_categories_tenant_code');
        });

        Schema::create($items, function (Blueprint $table) use ($tenants, $categories): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('item_category_id')->nullable()->constrained($categories)->nullOnDelete();
            $table->string('sku', 64);
            $table->string('name', 200);
            $table->string('base_uom', 32)->default('unit');
            $table->decimal('min_stock', 14, 4)->default(0);
            $table->decimal('reorder_point', 14, 4)->default(0);
            $table->decimal('avg_cost', 18, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'sku'], 'uq_inventory_items_tenant_sku');
        });

        Schema::create($uoms, function (Blueprint $table) use ($tenants, $items): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained($items)->cascadeOnDelete();
            $table->string('uom_name', 32);
            $table->decimal('conversion_factor', 14, 4)->default(1);
            $table->timestamps();
            $table->index(['tenant_id', 'inventory_item_id'], 'idx_item_uoms_tenant_item');
        });

        Schema::create($warehouses, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('name', 160);
            $table->string('type', 32)->default('pharmacy_depot');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code'], 'uq_warehouses_tenant_code');
        });

        Schema::create($batches, function (Blueprint $table) use ($tenants, $warehouses, $items): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')->constrained($warehouses)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained($items)->cascadeOnDelete();
            $table->string('batch_number', 64);
            $table->date('expired_date')->nullable();
            $table->decimal('qty_on_hand', 14, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'warehouse_id', 'inventory_item_id', 'expired_date'], 'idx_stock_batches_fefo');
        });

        Schema::create($movements, function (Blueprint $table) use ($tenants, $warehouses, $items, $batches): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')->constrained($warehouses)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained($items)->cascadeOnDelete();
            $table->foreignUuid('stock_batch_id')->nullable()->constrained($batches)->nullOnDelete();
            $table->string('movement_type', 32); // IN_GRN|OUT_DISPENSE|TRANSFER|OPNAME|RETURN
            $table->decimal('qty_change', 14, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->string('reference_type', 64)->nullable();
            $table->uuid('reference_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_id', 'inventory_item_id', 'created_at'], 'idx_stock_movements_ledger');
        });

        Schema::create($prs, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->uuid('organization_id')->nullable();
            $table->string('pr_number', 64);
            $table->string('status', 24)->default('draft');
            $table->uuid('requested_by')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'pr_number'], 'uq_prs_tenant_number');
        });

        Schema::create($pos, function (Blueprint $table) use ($tenants, $vendors): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('vendor_id')->constrained($vendors)->restrictOnDelete();
            $table->string('po_number', 64);
            $table->string('status', 24)->default('draft');
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'po_number'], 'uq_pos_tenant_number');
        });

        Schema::create($poItems, function (Blueprint $table) use ($tenants, $pos, $items): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained($pos)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained($items)->restrictOnDelete();
            $table->decimal('qty', 14, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('tax_ppn', 18, 2)->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'purchase_order_id'], 'idx_po_items_po');
        });

        Schema::create($grns, function (Blueprint $table) use ($tenants, $pos, $vendors, $warehouses): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->nullable()->constrained($pos)->nullOnDelete();
            $table->foreignUuid('vendor_id')->constrained($vendors)->restrictOnDelete();
            $table->foreignUuid('warehouse_id')->constrained($warehouses)->restrictOnDelete();
            $table->string('grn_number', 64);
            $table->string('vendor_invoice_number', 64)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'grn_number'], 'uq_grns_tenant_number');
        });

        Schema::create($grnItems, function (Blueprint $table) use ($tenants, $grns, $items): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('goods_receipt_id')->constrained($grns)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained($items)->restrictOnDelete();
            $table->string('batch_number', 64);
            $table->date('expired_date')->nullable();
            $table->decimal('qty_received', 14, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->timestamps();
            $table->index(['tenant_id', 'goods_receipt_id'], 'idx_grn_items_grn');
        });

        Schema::create($opnames, function (Blueprint $table) use ($tenants, $warehouses): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('warehouse_id')->constrained($warehouses)->restrictOnDelete();
            $table->date('opname_date');
            $table->string('status', 24)->default('draft');
            $table->text('adjustment_notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'warehouse_id', 'opname_date'], 'idx_stock_opnames_wh');
        });
    }

    public function down(): void
    {
        foreach ([
            'procurement.stock_opnames', 'procurement.goods_receipt_items', 'procurement.goods_receipts',
            'procurement.purchase_order_items', 'procurement.purchase_orders', 'procurement.purchase_requisitions',
            'procurement.stock_movements', 'procurement.stock_batches', 'procurement.warehouses',
            'procurement.item_uoms', 'procurement.inventory_items', 'procurement.item_categories', 'procurement.vendors',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
