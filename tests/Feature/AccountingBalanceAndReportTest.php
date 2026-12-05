<?php

declare(strict_types=1);

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\CostCenter;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\JournalService;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Validation\ValidationException;

it('rejects unbalanced journal entries and renders accurate Trial Balance & P&L for accounting role', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-ACC', 'name' => 'RS Akuntansi', 'subdomain' => 'acc', 'is_active' => true]);
    $accountant = setupClinicalActor($tenant, 'akuntansi', 'acc.siti');
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.noacc');

    TenantContext::run($tenant->id, function (): void {
        $cash = ChartOfAccount::query()->create(['account_code' => '1101', 'account_name' => 'Kas RS', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT']);
        $rev = ChartOfAccount::query()->create(['account_code' => '4101', 'account_name' => 'Pendapatan Layanan', 'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT']);
        $cc = CostCenter::query()->create(['code' => 'RJ', 'name' => 'Rawat Jalan']);

        // Unbalanced journal MUST fail
        expect(fn () => app(JournalService::class)->post(
            now()->toDateString(),
            'Jurnal Tidak Seimbang',
            [
                ['account_id' => $cash->id, 'debit' => 100000, 'credit' => 0],
                ['account_id' => $rev->id, 'debit' => 0, 'credit' => 90000],
            ],
        ))->toThrow(ValidationException::class);

        // Balanced journal succeeds
        app(JournalService::class)->post(
            now()->toDateString(),
            'Penerimaan Kas Poli RJ',
            [
                ['account_id' => $cash->id, 'cost_center_id' => $cc->id, 'debit' => 250000, 'credit' => 0],
                ['account_id' => $rev->id, 'cost_center_id' => $cc->id, 'debit' => 0, 'credit' => 250000],
            ],
        );

        $reports = app(FinancialReportService::class);
        $tb = $reports->trialBalance(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        expect((float) $tb->sum('total_debit'))->toBe(250000.0)
            ->and((float) $tb->sum('total_credit'))->toBe(250000.0);

        $pnl = $reports->profitAndLoss(now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString());
        expect($pnl)->toHaveCount(1)
            ->and((float) $pnl->first()->amount)->toBe(250000.0);
    });

    // Accountant can view reports
    $this->actingAs($accountant)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('akuntansi.accounting.reports.index'))
        ->assertOk()
        ->assertSee('Pendapatan Layanan')
        ->assertSee('250.000,00');

    // Doctor is forbidden (403)
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('akuntansi.accounting.reports.index'))
        ->assertForbidden();
});
