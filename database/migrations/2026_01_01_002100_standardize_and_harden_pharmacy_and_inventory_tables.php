<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Standardisasi & Hardening Modul Farmasi & Gudang Farmasi (Kemenkes RI, BPOM, JKN/BPJS & SATUSEHAT):
 * - Fase 1: Tambah `drug_class`, `is_fornas`, `is_formularium_rs`, `default_route_snomed` + backfill pada `pharmacy.medications`
 * - Fase 2: Buat tabel multi-barcode 1-to-Many `procurement.inventory_item_barcodes`
 * - Fase 3: Hardening constraint, 3 index performa baru (tanpa duplikasi), & normalisasi `TIMESTAMPTZ NOT NULL DEFAULT NOW()`
 * - Fase 4: Aktivasi Multi-Tenant RLS (`ENABLE` + `FORCE`) pada `procurement.inventory_item_barcodes` & trigger auto-update `updated_at`
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $items = SchemaTable::name('procurement.inventory_items');
        $barcodes = SchemaTable::name('procurement.inventory_item_barcodes');
        $medications = SchemaTable::name('pharmacy.medications');

        // ------------------------------------------------------------------
        // Fase 1: Penambahan Atribut Regulasi & Klinis pada pharmacy.medications
        // ------------------------------------------------------------------
        Schema::table($medications, function (Blueprint $table) use ($medications): void {
            if (! Schema::hasColumn($medications, 'drug_class')) {
                $table->string('drug_class', 30)->default('KERAS')->after('is_psychotropic');
            }
            if (! Schema::hasColumn($medications, 'is_fornas')) {
                $table->boolean('is_fornas')->default(false)->after('drug_class');
            }
            if (! Schema::hasColumn($medications, 'is_formularium_rs')) {
                $table->boolean('is_formularium_rs')->default(true)->after('is_fornas');
            }
            if (! Schema::hasColumn($medications, 'default_route_snomed')) {
                $table->string('default_route_snomed', 20)->nullable()->after('is_formularium_rs');
            }
        });

        // Backfill drug_class dari flag eksisting is_narcotic / is_psychotropic
        DB::table($medications)
            ->where('is_narcotic', true)
            ->update(['drug_class' => 'NARKOTIKA']);

        DB::table($medications)
            ->where('is_narcotic', false)
            ->where('is_psychotropic', true)
            ->update(['drug_class' => 'PSIKOTROPIKA']);

        // ------------------------------------------------------------------
        // Fase 2: Buat Tabel Baru procurement.inventory_item_barcodes (1-to-Many)
        // ------------------------------------------------------------------
        if (! Schema::hasTable($barcodes)) {
            Schema::create($barcodes, function (Blueprint $table) use ($tenants, $items): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
                $table->foreignUuid('inventory_item_id')->constrained($items)->cascadeOnDelete();
                $table->string('barcode_value', 100);
                $table->string('barcode_type', 20)->default('EAN13'); // EAN13|GS1_GTIN|CODE128|INTERNAL
                $table->string('pack_uom', 30);
                $table->decimal('conversion_factor', 10, 2)->default(1);
                $table->boolean('is_active')->default(true);
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->unique(['tenant_id', 'barcode_value'], 'uq_item_barcodes_tenant_value');
                $table->index(['tenant_id', 'inventory_item_id'], 'idx_item_barcodes_tenant_item');
            });
        }

        // ------------------------------------------------------------------
        // Fase 3 & 4: Index Performa, Constraint, TIMESTAMPTZ, RLS & Trigger
        // ------------------------------------------------------------------
        if (! SchemaTable::isPostgres()) {
            Schema::table($items, function (Blueprint $table): void {
                $table->index(['tenant_id', 'supply_type', 'is_active'], 'idx_inventory_items_tenant_supply_active');
            });

            Schema::table($medications, function (Blueprint $table): void {
                $table->index(['tenant_id', 'inventory_item_id'], 'idx_medications_tenant_inv_item');
                $table->index(['tenant_id', 'drug_class'], 'idx_medications_tenant_drug_class');
            });

            return;
        }

        // PostgreSQL 16 Hardening: CHECK constraints, unique check, indexes, TIMESTAMPTZ, RLS, trigger updated_at
        DB::unprepared(<<<'SQL'
            -- 1. CHECK constraints (idempotent)
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'chk_medications_drug_class'
                ) THEN
                    ALTER TABLE pharmacy.medications
                        ADD CONSTRAINT chk_medications_drug_class
                        CHECK (drug_class IN (
                            'BEBAS', 'BEBAS_TERBATAS', 'KERAS',
                            'PSIKOTROPIKA', 'NARKOTIKA', 'OOT',
                            'OBAT_TRADISIONAL', 'SUPLEMEN'
                        ));
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'chk_item_barcodes_type'
                ) THEN
                    ALTER TABLE procurement.inventory_item_barcodes
                        ADD CONSTRAINT chk_item_barcodes_type
                        CHECK (barcode_type IN ('EAN13', 'GS1_GTIN', 'CODE128', 'INTERNAL'));
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'chk_item_barcodes_conversion'
                ) THEN
                    ALTER TABLE procurement.inventory_item_barcodes
                        ADD CONSTRAINT chk_item_barcodes_conversion
                        CHECK (conversion_factor > 0);
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'uq_inventory_items_tenant_sku'
                ) THEN
                    ALTER TABLE procurement.inventory_items
                        ADD CONSTRAINT uq_inventory_items_tenant_sku UNIQUE (tenant_id, sku);
                END IF;
            END $$;

            ALTER TABLE procurement.inventory_item_barcodes
                ALTER COLUMN id SET DEFAULT gen_random_uuid();

            -- 2. Index performa baru (index KFA & ingredients sudah ada di migrasi 001700)
            CREATE INDEX IF NOT EXISTS idx_inventory_items_tenant_supply_active
                ON procurement.inventory_items (tenant_id, supply_type, is_active);

            CREATE INDEX IF NOT EXISTS idx_medications_tenant_inv_item
                ON pharmacy.medications (tenant_id, inventory_item_id);

            CREATE INDEX IF NOT EXISTS idx_medications_tenant_drug_class
                ON pharmacy.medications (tenant_id, drug_class);

            -- 3. Normalisasi created_at & updated_at ke TIMESTAMPTZ NOT NULL DEFAULT NOW() (idempotent)
            DO $$
            DECLARE
                v_target RECORD;
                v_col TEXT;
                v_data_type TEXT;
            BEGIN
                FOR v_target IN
                    SELECT * FROM (VALUES
                        ('procurement', 'inventory_items'),
                        ('procurement', 'inventory_item_barcodes'),
                        ('pharmacy', 'medications'),
                        ('pharmacy', 'medication_ingredients')
                    ) AS t(schema_name, table_name)
                LOOP
                    FOREACH v_col IN ARRAY ARRAY['created_at', 'updated_at']
                    LOOP
                        EXECUTE format(
                            'UPDATE %I.%I SET %I = NOW() WHERE %I IS NULL;',
                            v_target.schema_name, v_target.table_name, v_col, v_col
                        );

                        SELECT data_type INTO v_data_type
                        FROM information_schema.columns
                        WHERE table_schema = v_target.schema_name
                          AND table_name = v_target.table_name
                          AND column_name = v_col;

                        IF v_data_type = 'timestamp without time zone' THEN
                            EXECUTE format(
                                'ALTER TABLE %I.%I ALTER COLUMN %I TYPE TIMESTAMPTZ USING %I AT TIME ZONE ''Asia/Jakarta'';',
                                v_target.schema_name, v_target.table_name, v_col, v_col
                            );
                        END IF;

                        EXECUTE format(
                            'ALTER TABLE %I.%I ALTER COLUMN %I SET NOT NULL, ALTER COLUMN %I SET DEFAULT NOW();',
                            v_target.schema_name, v_target.table_name, v_col, v_col
                        );
                    END LOOP;
                END LOOP;
            END $$;

            -- 4. Multi-Tenant RLS pada procurement.inventory_item_barcodes (identik dengan procurement.inventory_items)
            ALTER TABLE procurement.inventory_item_barcodes ENABLE ROW LEVEL SECURITY;
            ALTER TABLE procurement.inventory_item_barcodes FORCE ROW LEVEL SECURITY;
            DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.inventory_item_barcodes;
            CREATE POLICY tenant_isolation_policy ON procurement.inventory_item_barcodes
                USING (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID)
                WITH CHECK (tenant_id = NULLIF(current_setting('app.current_tenant_id', true), '')::UUID);

            -- 5. Fungsi & Trigger auto-update updated_at pada keempat tabel
            CREATE OR REPLACE FUNCTION public.fn_set_updated_at()
            RETURNS TRIGGER LANGUAGE plpgsql AS $$
            BEGIN
                NEW.updated_at := NOW();
                RETURN NEW;
            END;
            $$;

            DROP TRIGGER IF EXISTS trg_set_updated_at ON procurement.inventory_items;
            CREATE TRIGGER trg_set_updated_at
                BEFORE UPDATE ON procurement.inventory_items
                FOR EACH ROW EXECUTE FUNCTION public.fn_set_updated_at();

            DROP TRIGGER IF EXISTS trg_set_updated_at ON procurement.inventory_item_barcodes;
            CREATE TRIGGER trg_set_updated_at
                BEFORE UPDATE ON procurement.inventory_item_barcodes
                FOR EACH ROW EXECUTE FUNCTION public.fn_set_updated_at();

            DROP TRIGGER IF EXISTS trg_set_updated_at ON pharmacy.medications;
            CREATE TRIGGER trg_set_updated_at
                BEFORE UPDATE ON pharmacy.medications
                FOR EACH ROW EXECUTE FUNCTION public.fn_set_updated_at();

            DROP TRIGGER IF EXISTS trg_set_updated_at ON pharmacy.medication_ingredients;
            CREATE TRIGGER trg_set_updated_at
                BEFORE UPDATE ON pharmacy.medication_ingredients
                FOR EACH ROW EXECUTE FUNCTION public.fn_set_updated_at();
        SQL);
    }

    public function down(): void
    {
        $items = SchemaTable::name('procurement.inventory_items');
        $barcodes = SchemaTable::name('procurement.inventory_item_barcodes');
        $medications = SchemaTable::name('pharmacy.medications');

        if (SchemaTable::isPostgres()) {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS trg_set_updated_at ON procurement.inventory_items;
                DROP TRIGGER IF EXISTS trg_set_updated_at ON procurement.inventory_item_barcodes;
                DROP TRIGGER IF EXISTS trg_set_updated_at ON pharmacy.medications;
                DROP TRIGGER IF EXISTS trg_set_updated_at ON pharmacy.medication_ingredients;

                DROP POLICY IF EXISTS tenant_isolation_policy ON procurement.inventory_item_barcodes;

                DROP INDEX IF EXISTS procurement.idx_inventory_items_tenant_supply_active;
                DROP INDEX IF EXISTS pharmacy.idx_medications_tenant_inv_item;
                DROP INDEX IF EXISTS pharmacy.idx_medications_tenant_drug_class;

                ALTER TABLE pharmacy.medications DROP CONSTRAINT IF EXISTS chk_medications_drug_class;
            SQL);
        } else {
            Schema::table($items, function (Blueprint $table): void {
                $table->dropIndex('idx_inventory_items_tenant_supply_active');
            });

            Schema::table($medications, function (Blueprint $table): void {
                $table->dropIndex('idx_medications_tenant_inv_item');
                $table->dropIndex('idx_medications_tenant_drug_class');
            });
        }

        Schema::dropIfExists($barcodes);

        Schema::table($medications, function (Blueprint $table) use ($medications): void {
            $columns = array_values(array_filter(
                ['drug_class', 'is_fornas', 'is_formularium_rs', 'default_route_snomed'],
                static fn (string $col): bool => Schema::hasColumn($medications, $col),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
