<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tenant-scoped financial reporting queries (Trial Balance & Profit & Loss by Cost Center).
 */
final class FinancialReportService
{
    /**
     * @return Collection<int, object>
     */
    public function trialBalance(string $startDate, string $endDate): Collection
    {
        $tenantId = TenantContext::id();
        $coaTable = SchemaTable::name('accounting.chart_of_accounts');
        $linesTable = SchemaTable::name('accounting.journal_lines');
        $entriesTable = SchemaTable::name('accounting.journal_entries');

        return DB::table($coaTable.' as coa')
            ->leftJoin($linesTable.' as jl', function ($join) use ($tenantId): void {
                $join->on('jl.account_id', '=', 'coa.id')->where('jl.tenant_id', '=', $tenantId);
            })
            ->leftJoin($entriesTable.' as je', function ($join) use ($tenantId, $startDate, $endDate): void {
                $join->on('je.id', '=', 'jl.journal_entry_id')
                    ->where('je.tenant_id', '=', $tenantId)
                    ->where('je.status', '=', 'posted')
                    ->whereBetween('je.entry_date', [$startDate, $endDate]);
            })
            ->where('coa.tenant_id', $tenantId)
            ->groupBy('coa.account_code', 'coa.account_name', 'coa.account_type')
            ->orderBy('coa.account_code')
            ->selectRaw('coa.account_code, coa.account_name, coa.account_type,
                COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.debit ELSE 0 END), 0) AS total_debit,
                COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.credit ELSE 0 END), 0) AS total_credit,
                COALESCE(SUM(CASE WHEN je.id IS NOT NULL THEN jl.debit - jl.credit ELSE 0 END), 0) AS net_balance')
            ->get();
    }

    /**
     * @return Collection<int, object>
     */
    public function profitAndLoss(string $startDate, string $endDate): Collection
    {
        $tenantId = TenantContext::id();
        $coaTable = SchemaTable::name('accounting.chart_of_accounts');
        $linesTable = SchemaTable::name('accounting.journal_lines');
        $entriesTable = SchemaTable::name('accounting.journal_entries');
        $ccTable = SchemaTable::name('accounting.cost_centers');

        return DB::table($linesTable.' as jl')
            ->join($entriesTable.' as je', 'je.id', '=', 'jl.journal_entry_id')
            ->join($coaTable.' as coa', 'coa.id', '=', 'jl.account_id')
            ->leftJoin($ccTable.' as cc', 'cc.id', '=', 'jl.cost_center_id')
            ->where('jl.tenant_id', $tenantId)
            ->where('je.tenant_id', $tenantId)
            ->where('je.status', 'posted')
            ->whereBetween('je.entry_date', [$startDate, $endDate])
            ->whereIn('coa.account_type', ['REVENUE', 'COGS', 'EXPENSE'])
            ->groupBy('cc.code', 'cc.name', 'coa.account_type', 'coa.account_code', 'coa.account_name')
            ->orderBy('cc.code')
            ->orderBy('coa.account_type')
            ->orderBy('coa.account_code')
            ->selectRaw("cc.code AS cost_center_code, cc.name AS cost_center_name,
                coa.account_type, coa.account_code, coa.account_name,
                CASE WHEN coa.account_type = 'REVENUE' THEN COALESCE(SUM(jl.credit - jl.debit), 0)
                     ELSE COALESCE(SUM(jl.debit - jl.credit), 0) END AS amount")
            ->get();
    }
}
