<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manajemen Pemasok (PBF) Multi-Manufacturer & Alur Pengadaan (PR -> PO/SP -> GRN):
 * - Perluasan `procurement.vendors` (legalitas PBF/IPAK, CDOB, APJ, kontak, TOP, rekening bank)
 * - Tabel pivot baru `procurement.vendor_manufacturers` (Many-to-Many PBF <-> Manufacturer + RLS)
 * - Perluasan `procurement.purchase_requisitions` & tabel baru `procurement.purchase_requisition_items` (+ RLS)
 * - Perluasan `procurement.purchase_orders` (PR link, order_type SP BPOM, TOP, tanggal) & `purchase_order_items` (`qty_received`)
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $vendors = SchemaTable::name('procurement.vendors');
        $manufacturers = SchemaTable::name('procurement.manufacturers');
        $vendorManufacturers = SchemaTable::name('procurement.vendor_manufacturers');
        $warehouses = SchemaTable::name('procurement.warehouses');
        $items = SchemaTable::name('procurement.inventory_items');
        $prs = SchemaTable::name('procurement.purchase_requisitions');
        $prItems = SchemaTable::name('procurement.purchase_requisition_items');
        $pos = SchemaTable::name('procurement.purchase_orders');
        $poItems = SchemaTable::name('procurement.purchase_order_items');

        // 1. Perluasan procurement.vendors
        Schema::table($vendors, function (Blueprint $table) use ($vendors): void {
            if (! Schema::hasColumn($vendors, 'nib')) {
                $table->string('nib', 32)->nullable()->after('npwp');
            }
            if (! Schema::hasColumn($vendors, 'pbf_license_number')) {
                $table->string('pbf_license_number', 80)->nullable()->after('nib');
            }
            if (! Schema::hasColumn($vendors, 'pbf_license_expired_at')) {
                $table->date('pbf_license_expired_at')->nullable()->after('pbf_license_number');
            }
            if (! Schema::hasColumn($vendors, 'cdob_certificate_number')) {
                $table->string('cdob_certificate_number', 80)->nullable()->after('pbf_license_expired_at');
            }
            if (! Schema::hasColumn($vendors, 'cdob_expired_at')) {
                $table->date('cdob_expired_at')->nullable()->after('cdob_certificate_number');
            }
            if (! Schema::hasColumn($vendors, 'pharmacist_name')) {
                $table->string('pharmacist_name', 150)->nullable()->after('cdob_expired_at');
            }
            if (! Schema::hasColumn($vendors, 'pharmacist_sipa')) {
                $table->string('pharmacist_sipa', 80)->nullable()->after('pharmacist_name');
            }
            if (! Schema::hasColumn($vendors, 'address')) {
                $table->text('address')->nullable()->after('pharmacist_sipa');
            }
            if (! Schema::hasColumn($vendors, 'city')) {
                $table->string('city', 100)->nullable()->after('address');
            }
            if (! Schema::hasColumn($vendors, 'province')) {
                $table->string('province', 100)->nullable()->after('city');
            }
            if (! Schema::hasColumn($vendors, 'phone')) {
                $table->string('phone', 32)->nullable()->after('province');
            }
            if (! Schema::hasColumn($vendors, 'email')) {
                $table->string('email', 120)->nullable()->after('phone');
            }
            if (! Schema::hasColumn($vendors, 'contact_person_name')) {
                $table->string('contact_person_name', 120)->nullable()->after('email');
            }
            if (! Schema::hasColumn($vendors, 'contact_person_phone')) {
                $table->string('contact_person_phone', 32)->nullable()->after('contact_person_name');
            }
            if (! Schema::hasColumn($vendors, 'payment_term_days')) {
                $table->unsignedSmallInteger('payment_term_days')->default(30)->after('contact_person_phone');
            }
            if (! Schema::hasColumn($vendors, 'bank_name')) {
                $table->string('bank_name', 100)->nullable()->after('payment_term_days');
            }
            if (! Schema::hasColumn($vendors, 'bank_account_number')) {
                $table->string('bank_account_number', 64)->nullable()->after('bank_name');
            }
            if (! Schema::hasColumn($vendors, 'bank_account_holder')) {
                $table->string('bank_account_holder', 150)->nullable()->after('bank_account_number');
            }
            if (! Schema::hasColumn($vendors, 'notes')) {
                $table->text('notes')->nullable()->after('bank_account_holder');
            }

            $table->index(['tenant_id', 'type', 'is_active'], 'idx_vendors_tenant_type_active');
            $table->index(['tenant_id', 'name'], 'idx_vendors_tenant_name');
        });

        // 2. Tabel baru procurement.vendor_manufacturers (Many-to-Many PBF <-> Manufacturer)
        if (! Schema::hasTable($vendorManufacturers)) {
            Schema::create($vendorManufacturers, function (Blueprint $table) use ($tenants, $vendors, $manufacturers): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
                $table->foreignUuid('vendor_id')->constrained($vendors)->cascadeOnDelete();
                $table->foreignUuid('manufacturer_id')->constrained($manufacturers)->cascadeOnDelete();
                $table->string('distribution_type', 24)->default('authorized'); // principal|authorized|sub_distributor
                $table->string('appointment_letter_number', 100)->nullable();
                $table->date('valid_from')->nullable();
                $table->date('valid_until')->nullable();
                $table->decimal('default_discount_pct', 5, 2)->default(0);
                $table->unsignedSmallInteger('lead_time_days')->nullable();
                $table->boolean('is_primary')->default(false);
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'vendor_id', 'manufacturer_id'], 'uq_vendor_manufacturers_tenant_pair');
                $table->index(['tenant_id', 'vendor_id', 'is_active'], 'idx_vendor_mfr_tenant_vendor_active');
                $table->index(['tenant_id', 'manufacturer_id', 'is_active'], 'idx_vendor_mfr_tenant_mfr_active');
            });
        }

        // 3. Perluasan procurement.purchase_requisitions
        Schema::table($prs, function (Blueprint $table) use ($prs, $warehouses): void {
            if (! Schema::hasColumn($prs, 'warehouse_id')) {
                $table->foreignUuid('warehouse_id')->nullable()->after('organization_id')->constrained($warehouses)->nullOnDelete();
            }
            if (! Schema::hasColumn($prs, 'supply_scope')) {
                $table->string('supply_scope', 24)->default('pharmacy')->after('pr_number');
            }
            if (! Schema::hasColumn($prs, 'priority')) {
                $table->string('priority', 16)->default('normal')->after('status'); // normal|urgent|cito
            }
            if (! Schema::hasColumn($prs, 'needed_by_date')) {
                $table->date('needed_by_date')->nullable()->after('priority');
            }
            if (! Schema::hasColumn($prs, 'approved_by')) {
                $table->uuid('approved_by')->nullable()->after('requested_by');
            }
            if (! Schema::hasColumn($prs, 'approved_at')) {
                $table->timestampTz('approved_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn($prs, 'rejected_reason')) {
                $table->text('rejected_reason')->nullable()->after('approved_at');
            }
            if (! Schema::hasColumn($prs, 'notes')) {
                $table->text('notes')->nullable()->after('rejected_reason');
            }

            $table->index(['tenant_id', 'status', 'created_at'], 'idx_prs_tenant_status_created');
        });

        // 4. Tabel baru procurement.purchase_requisition_items
        if (! Schema::hasTable($prItems)) {
            Schema::create($prItems, function (Blueprint $table) use ($tenants, $prs, $items, $vendors): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
                $table->foreignUuid('purchase_requisition_id')->constrained($prs)->cascadeOnDelete();
                $table->foreignUuid('inventory_item_id')->constrained($items)->restrictOnDelete();
                $table->foreignUuid('preferred_vendor_id')->nullable()->constrained($vendors)->nullOnDelete();
                $table->decimal('qty_requested', 14, 4);
                $table->decimal('qty_approved', 14, 4)->nullable();
                $table->string('uom', 32)->default('unit');
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'purchase_requisition_id'], 'idx_pr_items_tenant_pr');
                $table->index(['tenant_id', 'inventory_item_id'], 'idx_pr_items_tenant_item');
            });
        }

        // 5. Perluasan procurement.purchase_orders & purchase_order_items
        Schema::table($pos, function (Blueprint $table) use ($pos, $prs, $warehouses): void {
            if (! Schema::hasColumn($pos, 'purchase_requisition_id')) {
                $table->foreignUuid('purchase_requisition_id')->nullable()->after('vendor_id')->constrained($prs)->nullOnDelete();
            }
            if (! Schema::hasColumn($pos, 'warehouse_id')) {
                $table->foreignUuid('warehouse_id')->nullable()->after('purchase_requisition_id')->constrained($warehouses)->nullOnDelete();
            }
            if (! Schema::hasColumn($pos, 'order_type')) {
                $table->string('order_type', 24)->default('regular')->after('po_number'); // regular|oot|precursor|psychotropic|narcotic
            }
            if (! Schema::hasColumn($pos, 'order_date')) {
                $table->date('order_date')->nullable()->after('order_type');
            }
            if (! Schema::hasColumn($pos, 'expected_delivery_date')) {
                $table->date('expected_delivery_date')->nullable()->after('order_date');
            }
            if (! Schema::hasColumn($pos, 'payment_term_days')) {
                $table->unsignedSmallInteger('payment_term_days')->default(30)->after('total_amount');
            }
            if (! Schema::hasColumn($pos, 'created_by')) {
                $table->uuid('created_by')->nullable()->after('payment_term_days');
            }
            if (! Schema::hasColumn($pos, 'approved_by')) {
                $table->uuid('approved_by')->nullable()->after('created_by');
            }
            if (! Schema::hasColumn($pos, 'approved_at')) {
                $table->timestampTz('approved_at')->nullable()->after('approved_by');
            }
            if (! Schema::hasColumn($pos, 'notes')) {
                $table->text('notes')->nullable()->after('approved_at');
            }

            $table->index(['tenant_id', 'status', 'created_at'], 'idx_pos_tenant_status_created');
            $table->index(['tenant_id', 'purchase_requisition_id'], 'idx_pos_tenant_pr');
        });

        Schema::table($poItems, function (Blueprint $table) use ($poItems): void {
            if (! Schema::hasColumn($poItems, 'qty_received')) {
                $table->decimal('qty_received', 14, 4)->default(0)->after('qty');
            }
        });

        // 6. Aktivasi Multi-Tenant RLS (PostgreSQL) pada 2 tabel tenant baru
        if (SchemaTable::isPostgres()) {
            foreach (['procurement.vendor_manufacturers', 'procurement.purchase_requisition_items'] as $pgTable) {
                DB::unprepared(<<<SQL
                    ALTER TABLE {$pgTable} ENABLE ROW LEVEL SECURITY;
                    ALTER TABLE {$pgTable} FORCE ROW LEVEL SECURITY;
                    DROP POLICY IF EXISTS tenant_isolation_policy ON {$pgTable};
                    CREATE POLICY tenant_isolation_policy ON {$pgTable}
                        USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID)
                        WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID);
                SQL);
            }
        }
    }

    public function down(): void
    {
        $vendors = SchemaTable::name('procurement.vendors');
        $vendorManufacturers = SchemaTable::name('procurement.vendor_manufacturers');
        $prs = SchemaTable::name('procurement.purchase_requisitions');
        $prItems = SchemaTable::name('procurement.purchase_requisition_items');
        $pos = SchemaTable::name('procurement.purchase_orders');
        $poItems = SchemaTable::name('procurement.purchase_order_items');

        if (SchemaTable::isPostgres()) {
            DB::unprepared('DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.purchase_requisition_items;');
            DB::unprepared('DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.vendor_manufacturers;');
        }

        Schema::table($poItems, function (Blueprint $table) use ($poItems): void {
            if (Schema::hasColumn($poItems, 'qty_received')) {
                $table->dropColumn('qty_received');
            }
        });

        Schema::table($pos, function (Blueprint $table): void {
            $table->dropIndex('idx_pos_tenant_status_created');
            $table->dropIndex('idx_pos_tenant_pr');
            $table->dropConstrainedForeignId('purchase_requisition_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropColumn([
                'order_type', 'order_date', 'expected_delivery_date',
                'payment_term_days', 'created_by', 'approved_by', 'approved_at', 'notes',
            ]);
        });

        Schema::dropIfExists($prItems);

        Schema::table($prs, function (Blueprint $table): void {
            $table->dropIndex('idx_prs_tenant_status_created');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropColumn([
                'supply_scope', 'priority', 'needed_by_date',
                'approved_by', 'approved_at', 'rejected_reason', 'notes',
            ]);
        });

        Schema::dropIfExists($vendorManufacturers);

        Schema::table($vendors, function (Blueprint $table): void {
            $table->dropIndex('idx_vendors_tenant_type_active');
            $table->dropIndex('idx_vendors_tenant_name');
            $table->dropColumn([
                'nib', 'pbf_license_number', 'pbf_license_expired_at',
                'cdob_certificate_number', 'cdob_expired_at',
                'pharmacist_name', 'pharmacist_sipa',
                'address', 'city', 'province', 'phone', 'email',
                'contact_person_name', 'contact_person_phone',
                'payment_term_days', 'bank_name', 'bank_account_number', 'bank_account_holder', 'notes',
            ]);
        });
    }
};
