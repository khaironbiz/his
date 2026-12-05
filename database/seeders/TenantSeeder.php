<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Master\Models\Tenant;
use Illuminate\Database\Seeder;

final class TenantSeeder extends Seeder
{
    public function run(): void
    {
        Tenant::query()->updateOrCreate(
            ['code' => (string) config('his.default_tenant_code', 'RS-DEMO')],
            [
                'name' => 'RS Umum Nusantara (Demo)',
                'subdomain' => 'demo',
                'db_status' => 'active',
                'timezone' => 'Asia/Jakarta',
                'settings' => [
                    'ui' => [
                        'default_theme' => config('his.ui.default_theme', 'light'),
                        'allow_user_theme_toggle' => config('his.ui.allow_user_theme_toggle', true),
                    ],
                ],
                'is_active' => true,
            ],
        );
    }
}
