<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Billing\Services\InpatientTariffService;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Seeder;

final class InpatientTariffSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('code', config('his.default_tenant_code', 'RS-DEMO'))->first();
        if ($tenant === null) {
            return;
        }

        /** @var InpatientTariffService $service */
        $service = app(InpatientTariffService::class);

        TenantContext::run($tenant->id, static function () use ($service): void {
            $service->seedDefaultClassTariffs();
        });
    }
}
