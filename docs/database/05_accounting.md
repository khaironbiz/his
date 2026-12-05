# 05 — Schema `accounting` (11 Tabel — Tenant-Scoped, RLS Active)

**External FKs:**
- `tenant_id -> master.tenants(id)` (semua 11 tabel)
- `master.payers` (`accounts_receivable.payer_id`)
- `master.organizations` (pemetaan `cost_centers`)
- `procurement.vendors` (`accounts_payable.vendor_id`), `procurement.goods_receipts` (pemicu AP & jurnal persediaan)
- `billing.invoices`, `billing.payments`, `pharmacy.medication_dispenses` (`journal_entries.source_module` / `source_id`)

## 1. Skema Ringkas (11 Tabel)

| Tabel | Kolom Kunci, Constraint & Catatan Teknis | Fungsi |
| :--- | :--- | :--- |
| `accounting.chart_of_accounts` | `id UUID PK`, `tenant_id`, `account_code`, `account_name`, `account_type` (`ASSET\|LIABILITY\|EQUITY\|REVENUE\|EXPENSE\|COGS`), `normal_balance` (`DEBIT\|CREDIT`); **`UNIQUE (tenant_id, account_code)`** | Bagan Akun Standar RS (COA) |
| `accounting.cost_centers` | `id UUID PK`, `tenant_id`, `code`, `name`, `organization_id FK` | Pusat biaya & pendapatan per unit (IGD, Poli, RI, Farmasi, Lab, Rad, Manajemen) |
| `accounting.fiscal_periods` | `id UUID PK`, `tenant_id`, `start_date`, `end_date`, `status` (`open\|soft_closed\|hard_closed`) | Periode akuntansi bulanan/tahunan (kunci mutasi periode lalu) |
| `accounting.journal_entries` | `id UUID PK`, `tenant_id`, `fiscal_period_id FK`, `journal_number`, `entry_date`, `source_module`, `source_id`, `status` (`draft\|posted\|reversed`); **`UNIQUE (tenant_id, journal_number)`** | Header jurnal umum / otomatis |
| `accounting.journal_lines` | `id UUID PK`, `tenant_id`, `journal_entry_id FK`, `account_id FK`, `cost_center_id FK`, `debit NUMERIC(18,2)`, `credit NUMERIC(18,2)`, `description` | Baris jurnal — dijaga **Deferred Constraint Trigger** |
| `accounting.accounts_receivable` | `id UUID PK`, `tenant_id`, `payer_id FK -> master.payers`, `invoice_id`, `due_date`, `total_amount`, `outstanding_amount` | Buku pembantu Piutang (BPJS, Asuransi, Perusahaan, Pasien) untuk *AR Aging* |
| `accounting.accounts_payable` | `id UUID PK`, `tenant_id`, `vendor_id FK -> procurement.vendors`, `goods_receipt_id`, `due_date`, `total_amount`, `outstanding_amount` | Buku pembantu Utang Usaha ke vendor/PBF untuk *AP Aging* |
| `accounting.bank_accounts` | `id UUID PK`, `tenant_id`, `coa_account_id FK`, `bank_name`, `account_number` | Master rekening bank & kas kecil RS |
| `accounting.bank_transactions` | `id UUID PK`, `tenant_id`, `bank_account_id FK`, `transaction_date`, `direction` (`IN\|OUT`), `amount`, `cashflow_category` (`OPERATING\|INVESTING\|FINANCING`), `status` (`cleared\|pending`) | Mutasi kas/bank & rekonsiliasi bank |
| `accounting.fixed_assets` | `id UUID PK`, `tenant_id`, `asset_code`, `name`, `category` (Alkes/Gedung/IT), `acquisition_cost`, `depreciation_method`, `useful_life_months` | Daftar aset tetap RS |
| `accounting.asset_depreciations` | `id UUID PK`, `tenant_id`, `fixed_asset_id FK`, `period_date`, `depreciation_amount`, `journal_entry_id FK` | Jadwal & realisasi penyusutan bulanan |

## 2. Deferred Constraint Trigger Keseimbangan Jurnal
Menjamin tidak ada jurnal `posted` yang tidak seimbang (`SUM(debit) <> SUM(credit)` atau `<= 0`) berhasil di-`COMMIT`:

```sql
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

CREATE CONSTRAINT TRIGGER trg_validate_journal_lines_balance
AFTER INSERT OR UPDATE OR DELETE ON accounting.journal_lines
DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW EXECUTE FUNCTION accounting.fn_validate_journal_balance();
```
