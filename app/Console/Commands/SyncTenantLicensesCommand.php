<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Master\Models\Tenant;
use App\Shared\Jobs\RefreshTenantLicenseJob;
use App\Shared\Services\LicenseService;
use App\Shared\Support\TenantContext;
use Illuminate\Console\Command;

final class SyncTenantLicensesCommand extends Command
{
    protected $signature = 'license:sync
        {--sync : Jalankan sinkronisasi langsung tanpa melalui antrean (queue)}';

    protected $description = 'Perbarui status lisensi yankep.or.id dan jumlah user aktif di Redis (TTL 24 jam) untuk semua tenant aktif';

    public function handle(LicenseService $licenseService): int
    {
        $tenants = Tenant::query()
            ->where('is_active', true)
            ->get(['id', 'code', 'name']);

        if ($tenants->isEmpty()) {
            $this->info('Tidak ada tenant aktif yang perlu disinkronkan.');

            return self::SUCCESS;
        }

        $runSync = (bool) $this->option('sync');

        foreach ($tenants as $tenant) {
            if ($runSync) {
                TenantContext::set($tenant->id);
                try {
                    $state = $licenseService->refreshTenantLicense($tenant->id, forceOnline: true);
                    $quotaLabel = $state['max_users'] !== null
                        ? "{$state['active_users']}/{$state['max_users']}"
                        : "{$state['active_users']}/∞";
                    $statusLabel = $state['valid'] ? 'VALID' : 'INVALID';
                    $this->line("[{$tenant->code}] {$statusLabel} — Active Users: {$quotaLabel}");
                } finally {
                    TenantContext::clear();
                }
            } else {
                RefreshTenantLicenseJob::dispatch($tenant->id, forceOnline: true);
            }
        }

        $mode = $runSync ? 'disinkronkan langsung' : 'dimasukkan ke antrean background';
        $this->info("{$tenants->count()} tenant aktif berhasil {$mode}.");

        return self::SUCCESS;
    }
}
