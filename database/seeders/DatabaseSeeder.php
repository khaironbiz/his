<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantSeeder::class,
            CodeSystemSeeder::class,
            ProfessionSeeder::class,
            IamSeeder::class,
            InpatientTariffSeeder::class,
            ClinicalDemoSeeder::class,
            AccountingCoaSeeder::class,
        ]);
    }
}
