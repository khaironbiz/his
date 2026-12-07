# 08 — Skrip Aktivasi RLS (Fase 10) & Query Laporan Keuangan

**External FKs / Cross-Schema:** RLS berlaku pada seluruh tabel tenant-scoped di 7 schemas (kecuali 4 tabel global), termasuk tabel tambahan pasca-Fase 10 (`pharmacy.medication_ingredients`, `procurement.stock_opname_items`, `procurement.manufacturers`, dan `procurement.inventory_item_barcodes`). Trigger auto-update `updated_at` (`public.fn_set_updated_at`) juga terpasang pada tabel inti farmasi & inventori. Query laporan mengakses `accounting.*`, `master.payers`, dan `procurement.vendors`.

## 1. Skrip PL/pgSQL Aktivasi RLS (Idempoten — Fase 10)
```sql
DO $$
DECLARE
  v_rec RECORD;
  v_policy_name CONSTANT TEXT := 'tenant_isolation_policy';
  v_excluded_tables CONSTANT TEXT[] := ARRAY['master.tenants','master.code_systems','master.terminology_concepts','master.permissions'];
BEGIN
  FOR v_rec IN
    SELECT n.nspname AS schema_name, c.relname AS table_name, n.nspname || '.' || c.relname AS full_table_name
    FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
    WHERE n.nspname IN ('master','clinical','pharmacy','billing','accounting','procurement','audit')
      AND c.relkind IN ('r','p') AND NOT c.relispartition
      AND (n.nspname || '.' || c.relname) <> ALL (v_excluded_tables)
    ORDER BY n.nspname, c.relname
  LOOP
    IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = v_rec.schema_name AND table_name = v_rec.table_name AND column_name = 'tenant_id') THEN
      EXECUTE format('ALTER TABLE %I.%I ENABLE ROW LEVEL SECURITY;', v_rec.schema_name, v_rec.table_name);
      EXECUTE format('ALTER TABLE %I.%I FORCE ROW LEVEL SECURITY;', v_rec.schema_name, v_rec.table_name);
      EXECUTE format('DROP POLICY IF EXISTS %I ON %I.%I;', v_policy_name, v_rec.schema_name, v_rec.table_name);
      EXECUTE format(
        'CREATE POLICY %I ON %I.%I USING (tenant_id = NULLIF(current_setting(''app.current_tenant_id'', true), '''')::UUID) WITH CHECK (tenant_id = NULLIF(current_setting(''app.current_tenant_id'', true), '''')::UUID);',
        v_policy_name, v_rec.schema_name, v_rec.table_name
      );
      RAISE NOTICE 'RLS aktif pada: %', v_rec.full_table_name;
    ELSE
      RAISE WARNING 'DILEWATI (kolom tenant_id tidak ditemukan): %', v_rec.full_table_name;
    END IF;
  END LOOP;
END $$;
```

### Verifikasi RLS
```sql
SELECT schemaname, tablename, rowsecurity FROM pg_tables
WHERE schemaname IN ('master','clinical','pharmacy','billing','accounting','procurement','audit')
ORDER BY rowsecurity ASC, schemaname, tablename;
```

## 2. Query Laporan Keuangan Lintas Schema (Auto-Scoped RLS)

### 2.1. Neraca Saldo (*Trial Balance*)
```sql
SELECT coa.account_code, coa.account_name, coa.account_type,
  COALESCE(SUM(jl.debit), 0) AS total_debit,
  COALESCE(SUM(jl.credit), 0) AS total_credit,
  COALESCE(SUM(jl.debit - jl.credit), 0) AS net_balance
FROM accounting.chart_of_accounts coa
LEFT JOIN accounting.journal_lines jl ON jl.account_id = coa.id
LEFT JOIN accounting.journal_entries je ON je.id = jl.journal_entry_id AND je.status = 'posted' AND je.entry_date BETWEEN :start_date AND :end_date
GROUP BY coa.account_code, coa.account_name, coa.account_type ORDER BY coa.account_code;
```

### 2.2. Laba-Rugi per Cost Center (*Profit & Loss*)
```sql
SELECT cc.code AS cost_center_code, cc.name AS cost_center_name, coa.account_type, coa.account_code, coa.account_name,
  CASE WHEN coa.account_type = 'REVENUE' THEN COALESCE(SUM(jl.credit - jl.debit), 0)
       ELSE COALESCE(SUM(jl.debit - jl.credit), 0) END AS amount
FROM accounting.journal_lines jl
JOIN accounting.journal_entries je ON je.id = jl.journal_entry_id
JOIN accounting.chart_of_accounts coa ON coa.id = jl.account_id
LEFT JOIN accounting.cost_centers cc ON cc.id = jl.cost_center_id
WHERE je.status = 'posted' AND je.entry_date BETWEEN :start_date AND :end_date AND coa.account_type IN ('REVENUE','COGS','EXPENSE')
GROUP BY cc.code, cc.name, coa.account_type, coa.account_code, coa.account_name ORDER BY cc.code, coa.account_type, coa.account_code;
```

### 2.3. AR Aging (BPJS, Asuransi, Pasien)
```sql
SELECT p.name AS payer_name,
  SUM(CASE WHEN CURRENT_DATE - ar.due_date <= 0 THEN ar.outstanding_amount ELSE 0 END) AS current_not_due,
  SUM(CASE WHEN CURRENT_DATE - ar.due_date BETWEEN 1 AND 30 THEN ar.outstanding_amount ELSE 0 END) AS days_1_30,
  SUM(CASE WHEN CURRENT_DATE - ar.due_date BETWEEN 31 AND 60 THEN ar.outstanding_amount ELSE 0 END) AS days_31_60,
  SUM(CASE WHEN CURRENT_DATE - ar.due_date BETWEEN 61 AND 90 THEN ar.outstanding_amount ELSE 0 END) AS days_61_90,
  SUM(CASE WHEN CURRENT_DATE - ar.due_date > 90 THEN ar.outstanding_amount ELSE 0 END) AS days_over_90,
  SUM(ar.outstanding_amount) AS total_ar
FROM accounting.accounts_receivable ar LEFT JOIN master.payers p ON p.id = ar.payer_id
WHERE ar.outstanding_amount > 0 GROUP BY p.name ORDER BY total_ar DESC;
```

### 2.4. AP Aging (PBF & Vendor)
```sql
SELECT v.name AS vendor_name,
  SUM(CASE WHEN CURRENT_DATE - ap.due_date <= 0 THEN ap.outstanding_amount ELSE 0 END) AS current_not_due,
  SUM(CASE WHEN CURRENT_DATE - ap.due_date BETWEEN 1 AND 30 THEN ap.outstanding_amount ELSE 0 END) AS days_1_30,
  SUM(CASE WHEN CURRENT_DATE - ap.due_date BETWEEN 31 AND 60 THEN ap.outstanding_amount ELSE 0 END) AS days_31_60,
  SUM(CASE WHEN CURRENT_DATE - ap.due_date > 60 THEN ap.outstanding_amount ELSE 0 END) AS days_over_60,
  SUM(ap.outstanding_amount) AS total_ap
FROM accounting.accounts_payable ap JOIN procurement.vendors v ON v.id = ap.vendor_id
WHERE ap.outstanding_amount > 0 GROUP BY v.name ORDER BY total_ap DESC;
```

### 2.5. Ringkasan Arus Kas (*Cash Flow* Langsung)
```sql
SELECT bt.cashflow_category, -- OPERATING, INVESTING, FINANCING
  SUM(CASE WHEN bt.direction = 'IN' THEN bt.amount ELSE 0 END) AS cash_in,
  SUM(CASE WHEN bt.direction = 'OUT' THEN bt.amount ELSE 0 END) AS cash_out,
  SUM(CASE WHEN bt.direction = 'IN' THEN bt.amount ELSE -bt.amount END) AS net_cash_flow
FROM accounting.bank_transactions bt
WHERE bt.transaction_date BETWEEN :start_date AND :end_date AND bt.status = 'cleared'
GROUP BY bt.cashflow_category ORDER BY bt.cashflow_category;
```
