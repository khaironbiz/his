<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membuat tabel `procurement.manufacturers` (Tenant-Scoped + PostgreSQL RLS)
 * sesuai standar SATUSEHAT Kemenkes (`satusehat_org_id`, ISO 3166-1 `country_code`, `bpom_code`)
 * serta menambahkan FK `manufacturer_id` pada `procurement.inventory_items` dan `pharmacy.medications`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $manufacturers = SchemaTable::name('procurement.manufacturers');
        $items = SchemaTable::name('procurement.inventory_items');
        $medications = SchemaTable::name('pharmacy.medications');

        Schema::create($manufacturers, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->string('type', 32)->default('pharma'); // pharma|alkes|both
            $table->string('satusehat_org_id', 64)->nullable();
            $table->char('country_code', 2)->default('ID');
            $table->string('country', 64)->default('Indonesia');
            $table->string('bpom_code', 64)->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code'], 'uq_manufacturers_tenant_code');
            $table->index(['tenant_id', 'name'], 'idx_manufacturers_tenant_name');
            $table->index(['tenant_id', 'satusehat_org_id'], 'idx_manufacturers_tenant_satusehat');
        });

        Schema::table($items, function (Blueprint $table) use ($manufacturers): void {
            $table->foreignUuid('manufacturer_id')
                ->nullable()
                ->after('item_category_id')
                ->constrained($manufacturers)
                ->nullOnDelete();

            $table->index(['tenant_id', 'manufacturer_id'], 'idx_inventory_items_tenant_manufacturer');
        });

        Schema::table($medications, function (Blueprint $table) use ($manufacturers): void {
            $table->foreignUuid('manufacturer_id')
                ->nullable()
                ->after('nie_bpom')
                ->constrained($manufacturers)
                ->nullOnDelete();

            $table->index(['tenant_id', 'manufacturer_id'], 'idx_medications_tenant_manufacturer');
        });

        if (SchemaTable::isPostgres()) {
            DB::unprepared(<<<'SQL'
                ALTER TABLE procurement.manufacturers ENABLE ROW LEVEL SECURITY;
                ALTER TABLE procurement.manufacturers FORCE ROW LEVEL SECURITY;
                DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.manufacturers;
                CREATE POLICY tenant_isolation_policy ON procurement.manufacturers
                    USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID)
                    WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID);
            SQL);
        }
    }

    public function down(): void
    {
        $manufacturers = SchemaTable::name('procurement.manufacturers');
        $items = SchemaTable::name('procurement.inventory_items');
        $medications = SchemaTable::name('pharmacy.medications');

        if (SchemaTable::isPostgres()) {
            DB::unprepared('DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.manufacturers;');
        }

        Schema::table($medications, function (Blueprint $table): void {
            $table->dropIndex('idx_medications_tenant_manufacturer');
            $table->dropConstrainedForeignId('manufacturer_id');
        });

        Schema::table($items, function (Blueprint $table): void {
            $table->dropIndex('idx_inventory_items_tenant_manufacturer');
            $table->dropConstrainedForeignId('manufacturer_id');
        });

        Schema::dropIfExists($manufacturers);
    }
};
