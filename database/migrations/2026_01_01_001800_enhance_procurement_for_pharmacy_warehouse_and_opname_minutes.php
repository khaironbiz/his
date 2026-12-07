<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penyempurnaan modul `procurement` untuk Gudang Farmasi (Obat, Alkes Habis Pakai, BMHP),
 * Gudang Umum, Gudang Gizi, serta detail item & Berita Acara Stock Opname (`procurement.stock_opname_items`)
 * dengan aktivasi PostgreSQL Multi-Tenant RLS.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $items = SchemaTable::name('procurement.inventory_items');
        $batches = SchemaTable::name('procurement.stock_batches');
        $opnames = SchemaTable::name('procurement.stock_opnames');
        $opnameItems = SchemaTable::name('procurement.stock_opname_items');

        Schema::table($items, function (Blueprint $table): void {
            $table->string('supply_type', 32)->default('obat')->after('item_category_id'); // obat|alkes_habis_pakai|bmhp|umum|gizi
            $table->string('warehouse_scope', 32)->default('pharmacy')->after('supply_type'); // pharmacy|general|nutrition
            $table->string('kfa_code', 64)->nullable()->after('sku');

            $table->index(['tenant_id', 'warehouse_scope', 'supply_type'], 'idx_inventory_items_tenant_scope_type');
        });

        Schema::table($opnames, function (Blueprint $table): void {
            $table->string('opname_number', 64)->nullable()->after('warehouse_id');
            $table->string('ba_number', 64)->nullable()->after('opname_number'); // Nomor Berita Acara Stock Opname
            $table->string('ba_title', 200)->nullable()->after('ba_number');
            $table->uuid('conducted_by')->nullable()->after('status');
            $table->string('witness_1_name', 120)->nullable()->after('conducted_by');
            $table->string('witness_2_name', 120)->nullable()->after('witness_1_name');
            $table->string('supervisor_name', 120)->nullable()->after('witness_2_name');
            $table->uuid('finalized_by')->nullable()->after('supervisor_name');
            $table->timestampTz('finalized_at')->nullable()->after('finalized_by');

            $table->unique(['tenant_id', 'ba_number'], 'uq_stock_opnames_tenant_ba_number');
        });

        Schema::create($opnameItems, function (Blueprint $table) use ($tenants, $opnames, $items, $batches): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('stock_opname_id')->constrained($opnames)->cascadeOnDelete();
            $table->foreignUuid('inventory_item_id')->constrained($items)->restrictOnDelete();
            $table->foreignUuid('stock_batch_id')->nullable()->constrained($batches)->nullOnDelete();
            $table->string('batch_number', 64)->nullable();
            $table->date('expired_date')->nullable();
            $table->decimal('system_qty', 14, 4)->default(0);
            $table->decimal('physical_qty', 14, 4)->default(0);
            $table->decimal('variance_qty', 14, 4)->default(0);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('variance_value', 18, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'stock_opname_id'], 'idx_stock_opname_items_tenant_opname');
        });

        if (SchemaTable::isPostgres()) {
            DB::unprepared(<<<'SQL'
                ALTER TABLE procurement.stock_opname_items ENABLE ROW LEVEL SECURITY;
                ALTER TABLE procurement.stock_opname_items FORCE ROW LEVEL SECURITY;
                DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.stock_opname_items;
                CREATE POLICY tenant_isolation_policy ON procurement.stock_opname_items
                    USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID)
                    WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID);
            SQL);
        }
    }

    public function down(): void
    {
        $items = SchemaTable::name('procurement.inventory_items');
        $opnames = SchemaTable::name('procurement.stock_opnames');
        $opnameItems = SchemaTable::name('procurement.stock_opname_items');

        if (SchemaTable::isPostgres()) {
            DB::unprepared('DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.stock_opname_items;');
        }

        Schema::dropIfExists($opnameItems);

        Schema::table($opnames, function (Blueprint $table): void {
            $table->dropUnique('uq_stock_opnames_tenant_ba_number');
            $table->dropColumn([
                'opname_number',
                'ba_number',
                'ba_title',
                'conducted_by',
                'witness_1_name',
                'witness_2_name',
                'supervisor_name',
                'finalized_by',
                'finalized_at',
            ]);
        });

        Schema::table($items, function (Blueprint $table): void {
            $table->dropIndex('idx_inventory_items_tenant_scope_type');
            $table->dropColumn(['supply_type', 'warehouse_scope', 'kfa_code']);
        });
    }
};
