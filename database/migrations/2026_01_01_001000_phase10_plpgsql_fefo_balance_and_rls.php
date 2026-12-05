<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 10 (PostgreSQL 16):
 * 1. `procurement.fn_deduct_stock_fefo` (FEFO row-locking stock deduction)
 * 2. `accounting.fn_validate_journal_balance` + Deferred Constraint Trigger
 * 3. Idempotent PL/pgSQL script activating ENABLE + FORCE ROW LEVEL SECURITY
 *    on all 99 tenant-scoped tables (excluding 4 global tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! SchemaTable::isPostgres()) {
            return;
        }

        // 1. FEFO Stock Deduction PL/pgSQL Function
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION procurement.fn_deduct_stock_fefo(
                p_tenant_id UUID, p_warehouse_id UUID, p_item_id UUID,
                p_qty_needed NUMERIC(14,4), p_ref_type VARCHAR, p_ref_id UUID, p_actor_id UUID
            )
            RETURNS TABLE (batch_id UUID, qty_deducted NUMERIC(14,4), unit_cost NUMERIC(18,4))
            LANGUAGE plpgsql AS $$
            DECLARE
                v_remaining NUMERIC(14,4) := p_qty_needed;
                v_take NUMERIC(14,4);
                v_batch RECORD;
            BEGIN
                IF p_qty_needed <= 0 THEN
                    RAISE EXCEPTION 'Quantity needed must be greater than zero';
                END IF;

                FOR v_batch IN
                    SELECT id, qty_on_hand, sb.unit_cost
                    FROM procurement.stock_batches sb
                    WHERE sb.tenant_id = p_tenant_id
                      AND sb.warehouse_id = p_warehouse_id
                      AND sb.inventory_item_id = p_item_id
                      AND sb.qty_on_hand > 0
                      AND (sb.expired_date IS NULL OR sb.expired_date >= CURRENT_DATE)
                    ORDER BY sb.expired_date ASC NULLS LAST, sb.created_at ASC
                    FOR UPDATE
                LOOP
                    EXIT WHEN v_remaining <= 0;
                    v_take := LEAST(v_batch.qty_on_hand, v_remaining);

                    UPDATE procurement.stock_batches
                    SET qty_on_hand = qty_on_hand - v_take, updated_at = NOW()
                    WHERE id = v_batch.id;

                    INSERT INTO procurement.stock_movements (
                        id, tenant_id, warehouse_id, inventory_item_id, stock_batch_id,
                        movement_type, qty_change, unit_cost, reference_type, reference_id,
                        created_by, created_at
                    ) VALUES (
                        gen_random_uuid(), p_tenant_id, p_warehouse_id, p_item_id, v_batch.id,
                        'OUT_DISPENSE', -v_take, v_batch.unit_cost, p_ref_type, p_ref_id,
                        p_actor_id, NOW()
                    );

                    v_remaining := v_remaining - v_take;
                    batch_id := v_batch.id; qty_deducted := v_take; unit_cost := v_batch.unit_cost;
                    RETURN NEXT;
                END LOOP;

                IF v_remaining > 0 THEN
                    RAISE EXCEPTION 'Insufficient non-expired stock for item %, short by %', p_item_id, v_remaining;
                END IF;
            END;
            $$;
        SQL);

        // 2. Deferred Constraint Trigger for Journal Balance
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION accounting.fn_validate_journal_balance()
            RETURNS TRIGGER LANGUAGE plpgsql AS $$
            DECLARE
                v_journal_id UUID;
                v_total_debit NUMERIC(18,2);
                v_total_credit NUMERIC(18,2);
                v_status VARCHAR;
            BEGIN
                v_journal_id := COALESCE(NEW.journal_entry_id, OLD.journal_entry_id);
                SELECT status INTO v_status FROM accounting.journal_entries WHERE id = v_journal_id;

                IF v_status = 'posted' THEN
                    SELECT COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0)
                    INTO v_total_debit, v_total_credit
                    FROM accounting.journal_lines
                    WHERE journal_entry_id = v_journal_id;

                    IF v_total_debit <> v_total_credit OR v_total_debit <= 0 THEN
                        RAISE EXCEPTION 'Journal % is unbalanced: debit=%, credit=%',
                            v_journal_id, v_total_debit, v_total_credit;
                    END IF;
                END IF;
                RETURN NULL;
            END;
            $$;

            DROP TRIGGER IF EXISTS trg_validate_journal_lines_balance ON accounting.journal_lines;
            CREATE CONSTRAINT TRIGGER trg_validate_journal_lines_balance
            AFTER INSERT OR UPDATE OR DELETE ON accounting.journal_lines
            DEFERRABLE INITIALLY DEFERRED
            FOR EACH ROW EXECUTE FUNCTION accounting.fn_validate_journal_balance();
        SQL);

        // 3. Automated Idempotent RLS Activation on all 99 Tenant-Scoped Tables
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE
                v_rec RECORD;
                v_policy_name CONSTANT TEXT := 'tenant_isolation_policy';
                v_excluded_tables CONSTANT TEXT[] := ARRAY[
                    'master.tenants', 'master.code_systems',
                    'master.terminology_concepts', 'master.permissions'
                ];
            BEGIN
                FOR v_rec IN
                    SELECT n.nspname AS schema_name, c.relname AS table_name
                    FROM pg_class c
                    JOIN pg_namespace n ON n.oid = c.relnamespace
                    WHERE n.nspname IN ('master','clinical','pharmacy','billing','accounting','procurement','audit')
                      AND c.relkind IN ('r', 'p')
                      AND NOT c.relispartition
                      AND (n.nspname || '.' || c.relname) <> ALL (v_excluded_tables)
                    ORDER BY n.nspname, c.relname
                LOOP
                    IF EXISTS (
                        SELECT 1 FROM information_schema.columns
                        WHERE table_schema = v_rec.schema_name
                          AND table_name = v_rec.table_name
                          AND column_name = 'tenant_id'
                    ) THEN
                        EXECUTE format('ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY;', v_rec.schema_name, v_rec.table_name);
                        EXECUTE format('ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY;', v_rec.schema_name, v_rec.table_name);
                        EXECUTE format('DROP POLICY IF EXISTS %I ON %I.%I;', v_policy_name, v_rec.schema_name, v_rec.table_name);
                        EXECUTE format(
                            'CREATE POLICY %I ON %I.%I
                             USING (tenant_id = NULLIF(current_setting(''app.current_tenant_id'', true), '''')::UUID)
                             WITH CHECK (tenant_id = NULLIF(current_setting(''app.current_tenant_id'', true), '''')::UUID);',
                            v_policy_name, v_rec.schema_name, v_rec.table_name
                        );
                    END IF;
                END LOOP;
            END $$;
        SQL);
    }

    public function down(): void
    {
        if (! SchemaTable::isPostgres()) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS trg_validate_journal_lines_balance ON accounting.journal_lines');
        DB::unprepared('DROP FUNCTION IF EXISTS accounting.fn_validate_journal_balance()');
        DB::unprepared('DROP FUNCTION IF EXISTS procurement.fn_deduct_stock_fefo(UUID, UUID, UUID, NUMERIC, VARCHAR, UUID, UUID)');
    }
};
