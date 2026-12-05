<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class IamSeeder extends Seeder
{
    public function run(): void
    {
        $permissionDefinitions = [
            ['name' => 'iam.users.manage', 'module' => 'iam', 'description' => 'Kelola akun staf RS & reset TOTP'],
            ['name' => 'iam.roles.view', 'module' => 'iam', 'description' => 'Lihat matriks role & hak akses'],
            ['name' => 'patient.registrations.create', 'module' => 'patient', 'description' => 'Daftarkan pasien baru & generate No. RM (khusus Admisi)'],
            ['name' => 'patient.registrations.view', 'module' => 'patient', 'description' => 'Lihat & cari data induk pasien'],
            ['name' => 'clinical.observations.write', 'module' => 'clinical', 'description' => 'Input & baca catatan observasi klinis'],
            ['name' => 'clinical.soap.write', 'module' => 'clinical', 'description' => 'Tulis CPPT SOAP & diagnosis'],
            ['name' => 'pharmacy.dispense.execute', 'module' => 'pharmacy', 'description' => 'Telaah resep & dispensing FEFO'],
            ['name' => 'billing.invoices.manage', 'module' => 'billing', 'description' => 'Kelola tagihan & pembayaran kasir'],
            ['name' => 'accounting.journals.post', 'module' => 'accounting', 'description' => 'Posting jurnal & laporan keuangan'],
        ];

        $permissions = [];
        foreach ($permissionDefinitions as $def) {
            $permissions[$def['name']] = Permission::query()->updateOrCreate(['name' => $def['name']], $def);
        }

        $tenant = Tenant::query()->where('code', config('his.default_tenant_code', 'RS-DEMO'))->first();
        if ($tenant === null) {
            return;
        }

        TenantContext::run($tenant->id, function () use ($tenant, $permissions): void {
            $roleMap = [
                'admin' => ['name' => 'Admin RS', 'perms' => ['iam.users.manage', 'iam.roles.view']],
                'admission' => ['name' => 'Petugas Admisi', 'perms' => ['patient.registrations.create', 'patient.registrations.view']],
                'dokter' => ['name' => 'Dokter', 'perms' => ['clinical.observations.write', 'clinical.soap.write']],
                'perawat' => ['name' => 'Perawat', 'perms' => ['clinical.observations.write', 'clinical.soap.write']],
                'apoteker' => ['name' => 'Apoteker', 'perms' => ['pharmacy.dispense.execute']],
                'kasir' => ['name' => 'Kasir', 'perms' => ['billing.invoices.manage']],
                'akuntansi' => ['name' => 'Akuntansi', 'perms' => ['accounting.journals.post']],
            ];

            $roles = [];
            foreach ($roleMap as $code => $meta) {
                $role = Role::query()->updateOrCreate(
                    ['code' => $code],
                    ['name' => $meta['name'], 'is_system' => true],
                );
                $roles[$code] = $role;

                $sync = [];
                foreach ($meta['perms'] as $permName) {
                    $sync[$permissions[$permName]->id] = [
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $tenant->id,
                    ];
                }
                $role->permissions()->sync($sync);
            }

            // Demo accounts for all 7 roles (local dev only — TOTP secret: JBSWY3DPEHPK3PXP)
            $demoAccounts = [
                ['username' => 'admin.rs', 'name' => 'Administrator RS Demo', 'email' => 'admin@rs-demo.local', 'pin' => '849201', 'role' => 'admin'],
                ['username' => 'admisi.rs', 'name' => 'Petugas Admisi RS Demo', 'email' => 'admisi@rs-demo.local', 'pin' => '741852', 'role' => 'admission'],
                ['username' => 'dokter.rs', 'name' => 'dr. Andi Pratama, Sp.PD', 'email' => 'dokter@rs-demo.local', 'pin' => '639258', 'role' => 'dokter'],
                ['username' => 'perawat.rs', 'name' => 'Ns. Rina Kartika', 'email' => 'perawat@rs-demo.local', 'pin' => '528147', 'role' => 'perawat'],
                ['username' => 'apoteker.rs', 'name' => 'apt. Dewi Lestari', 'email' => 'apoteker@rs-demo.local', 'pin' => '417963', 'role' => 'apoteker'],
                ['username' => 'kasir.rs', 'name' => 'Budi Kasir RS', 'email' => 'kasir@rs-demo.local', 'pin' => '369258', 'role' => 'kasir'],
                ['username' => 'akuntansi.rs', 'name' => 'Siti Akuntansi RS', 'email' => 'akuntansi@rs-demo.local', 'pin' => '258147', 'role' => 'akuntansi'],
            ];

            foreach ($demoAccounts as $acc) {
                $user = User::query()->updateOrCreate(
                    ['username' => $acc['username']],
                    [
                        'name' => $acc['name'],
                        'email' => $acc['email'],
                        'pin_hash' => Hash::make($acc['pin']),
                        'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
                        'totp_confirmed_at' => now(),
                        'is_active' => true,
                    ],
                );

                $user->roles()->sync([
                    $roles[$acc['role']]->id => ['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id],
                ]);
            }
        });
    }
}
