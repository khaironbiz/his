<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\CostCenter;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Seeder;

final class AccountingCoaSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('code', config('his.default_tenant_code', 'RS-DEMO'))->first();
        if ($tenant === null) {
            return;
        }

        TenantContext::run($tenant->id, function (): void {
            $accounts = [
                ['account_code' => '1101', 'account_name' => 'Kas Kasir RS', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT'],
                ['account_code' => '1102', 'account_name' => 'Bank Operasional RS', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT'],
                ['account_code' => '1201', 'account_name' => 'Piutang Pasien & BPJS', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT'],
                ['account_code' => '1301', 'account_name' => 'Persediaan Obat & BHP', 'account_type' => 'ASSET', 'normal_balance' => 'DEBIT'],
                ['account_code' => '2101', 'account_name' => 'Utang Usaha PBF / Vendor', 'account_type' => 'LIABILITY', 'normal_balance' => 'CREDIT'],
                ['account_code' => '4101', 'account_name' => 'Pendapatan Farmasi & Layanan', 'account_type' => 'REVENUE', 'normal_balance' => 'CREDIT'],
                ['account_code' => '5101', 'account_name' => 'HPP (COGS) Farmasi', 'account_type' => 'COGS', 'normal_balance' => 'DEBIT'],
                ['account_code' => '6101', 'account_name' => 'Beban Operasional RS', 'account_type' => 'EXPENSE', 'normal_balance' => 'DEBIT'],
            ];

            foreach ($accounts as $acct) {
                ChartOfAccount::query()->updateOrCreate(['account_code' => $acct['account_code']], $acct);
            }

            foreach ([
                ['code' => 'IGD', 'name' => 'Instalasi Gawat Darurat'],
                ['code' => 'RJ', 'name' => 'Instalasi Rawat Jalan'],
                ['code' => 'RI', 'name' => 'Instalasi Rawat Inap'],
                ['code' => 'FARM', 'name' => 'Instalasi Farmasi'],
            ] as $cc) {
                CostCenter::query()->updateOrCreate(['code' => $cc['code']], $cc);
            }

            FiscalPeriod::query()->updateOrCreate(
                ['name' => now()->format('Y-m')],
                [
                    'start_date' => now()->startOfMonth()->toDateString(),
                    'end_date' => now()->endOfMonth()->toDateString(),
                    'status' => 'open',
                ],
            );
        });
    }
}
