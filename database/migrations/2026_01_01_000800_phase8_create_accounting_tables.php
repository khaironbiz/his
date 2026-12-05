<?php

declare(strict_types=1);

use App\Shared\Support\SchemaTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 8: Schema `accounting` (11 tenant-scoped tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tenants = SchemaTable::name('master.tenants');
        $payers = SchemaTable::name('master.payers');
        $vendors = SchemaTable::name('procurement.vendors');

        $coa = SchemaTable::name('accounting.chart_of_accounts');
        $costCenters = SchemaTable::name('accounting.cost_centers');
        $periods = SchemaTable::name('accounting.fiscal_periods');
        $journals = SchemaTable::name('accounting.journal_entries');
        $lines = SchemaTable::name('accounting.journal_lines');
        $ar = SchemaTable::name('accounting.accounts_receivable');
        $ap = SchemaTable::name('accounting.accounts_payable');
        $bankAccts = SchemaTable::name('accounting.bank_accounts');
        $bankTxs = SchemaTable::name('accounting.bank_transactions');
        $assets = SchemaTable::name('accounting.fixed_assets');
        $deprs = SchemaTable::name('accounting.asset_depreciations');

        Schema::create($coa, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('account_code', 32);
            $table->string('account_name', 180);
            $table->string('account_type', 24); // ASSET|LIABILITY|EQUITY|REVENUE|EXPENSE|COGS
            $table->string('normal_balance', 16)->default('DEBIT'); // DEBIT|CREDIT
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'account_code'], 'uq_coa_tenant_code');
        });

        Schema::create($costCenters, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 160);
            $table->uuid('organization_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'code'], 'uq_cost_centers_tenant_code');
        });

        Schema::create($periods, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('name', 64);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 24)->default('open'); // open|soft_closed|hard_closed
            $table->timestamps();
            $table->index(['tenant_id', 'start_date', 'end_date'], 'idx_fiscal_periods_range');
        });

        Schema::create($journals, function (Blueprint $table) use ($tenants, $periods): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('fiscal_period_id')->nullable()->constrained($periods)->nullOnDelete();
            $table->string('journal_number', 64);
            $table->date('entry_date');
            $table->string('source_module', 48)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('description', 255)->nullable();
            $table->string('status', 24)->default('posted'); // draft|posted|reversed
            $table->timestamps();
            $table->unique(['tenant_id', 'journal_number'], 'uq_journal_entries_num');
            $table->index(['tenant_id', 'entry_date', 'status'], 'idx_journal_entries_date');
        });

        Schema::create($lines, function (Blueprint $table) use ($tenants, $journals, $coa, $costCenters): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('journal_entry_id')->constrained($journals)->cascadeOnDelete();
            $table->foreignUuid('account_id')->constrained($coa)->restrictOnDelete();
            $table->foreignUuid('cost_center_id')->nullable()->constrained($costCenters)->nullOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('description', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'journal_entry_id'], 'idx_journal_lines_entry');
        });

        Schema::create($ar, function (Blueprint $table) use ($tenants, $payers): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('payer_id')->nullable()->constrained($payers)->nullOnDelete();
            $table->uuid('invoice_id')->nullable();
            $table->date('due_date');
            $table->decimal('total_amount', 18, 2);
            $table->decimal('outstanding_amount', 18, 2);
            $table->timestamps();
            $table->index(['tenant_id', 'due_date'], 'idx_ar_tenant_due');
        });

        Schema::create($ap, function (Blueprint $table) use ($tenants, $vendors): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('vendor_id')->constrained($vendors)->restrictOnDelete();
            $table->uuid('goods_receipt_id')->nullable();
            $table->date('due_date');
            $table->decimal('total_amount', 18, 2);
            $table->decimal('outstanding_amount', 18, 2);
            $table->timestamps();
            $table->index(['tenant_id', 'due_date'], 'idx_ap_tenant_due');
        });

        Schema::create($bankAccts, function (Blueprint $table) use ($tenants, $coa): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('coa_account_id')->constrained($coa)->restrictOnDelete();
            $table->string('bank_name', 120);
            $table->string('account_number', 64);
            $table->timestamps();
        });

        Schema::create($bankTxs, function (Blueprint $table) use ($tenants, $bankAccts): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('bank_account_id')->constrained($bankAccts)->cascadeOnDelete();
            $table->date('transaction_date');
            $table->string('direction', 8); // IN|OUT
            $table->decimal('amount', 18, 2);
            $table->string('cashflow_category', 24)->default('OPERATING'); // OPERATING|INVESTING|FINANCING
            $table->string('status', 24)->default('cleared');
            $table->timestamps();
        });

        Schema::create($assets, function (Blueprint $table) use ($tenants): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->string('asset_code', 48);
            $table->string('name', 180);
            $table->string('category', 48);
            $table->decimal('acquisition_cost', 18, 2);
            $table->string('depreciation_method', 32)->default('straight_line');
            $table->unsignedInteger('useful_life_months')->default(60);
            $table->timestamps();
            $table->unique(['tenant_id', 'asset_code'], 'uq_fixed_assets_code');
        });

        Schema::create($deprs, function (Blueprint $table) use ($tenants, $assets, $journals): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained($tenants)->cascadeOnDelete();
            $table->foreignUuid('fixed_asset_id')->constrained($assets)->cascadeOnDelete();
            $table->date('period_date');
            $table->decimal('depreciation_amount', 18, 2);
            $table->foreignUuid('journal_entry_id')->nullable()->constrained($journals)->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'accounting.asset_depreciations', 'accounting.fixed_assets', 'accounting.bank_transactions',
            'accounting.bank_accounts', 'accounting.accounts_payable', 'accounting.accounts_receivable',
            'accounting.journal_lines', 'accounting.journal_entries', 'accounting.fiscal_periods',
            'accounting.cost_centers', 'accounting.chart_of_accounts',
        ] as $table) {
            Schema::dropIfExists(SchemaTable::name($table));
        }
    }
};
