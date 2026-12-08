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
            ['name' => 'master.organization_managers.manage', 'module' => 'master', 'description' => 'Tunjuk & kelola Manager / Penanggung Jawab Organisasi'],
            ['name' => 'org_manager.workspace.access', 'module' => 'master', 'description' => 'Akses workspace Manager Organisasi (scoped per unit kelolaan)'],
            ['name' => 'org_manager.requisitions.approve', 'module' => 'procurement', 'description' => 'Setujui atau tolak Usulan Pembelian (PR) pada unit organisasi kelolaan'],
            ['name' => 'patient.registrations.create', 'module' => 'patient', 'description' => 'Daftarkan pasien baru & generate No. RM (khusus Admisi)'],
            ['name' => 'patient.registrations.view', 'module' => 'patient', 'description' => 'Lihat & cari data induk pasien'],
            ['name' => 'clinical.observations.write', 'module' => 'clinical', 'description' => 'Input & baca catatan observasi klinis'],
            ['name' => 'clinical.soap.write', 'module' => 'clinical', 'description' => 'Tulis CPPT SOAP & diagnosis'],
            ['name' => 'pharmacy.dispense.execute', 'module' => 'pharmacy', 'description' => 'Telaah resep & dispensing FEFO'],
            ['name' => 'billing.invoices.manage', 'module' => 'billing', 'description' => 'Kelola tagihan & pembayaran kasir'],
            ['name' => 'accounting.journals.post', 'module' => 'accounting', 'description' => 'Posting jurnal & laporan keuangan'],
            ['name' => 'procurement.pharmacy.manage', 'module' => 'procurement', 'description' => 'Kelola Gudang Farmasi (Obat, Alkes Habis Pakai, BMHP)'],
            ['name' => 'procurement.general.manage', 'module' => 'procurement', 'description' => 'Kelola Gudang Umum & logistik non-medis'],
            ['name' => 'procurement.nutrition.manage', 'module' => 'procurement', 'description' => 'Kelola Gudang Gizi & bahan makanan'],
            ['name' => 'procurement.purchasing.manage', 'module' => 'procurement', 'description' => 'Kelola Unit Pengadaan (Purchasing) & konversi PR ke PO/SP'],
            ['name' => 'procurement.vendors.manage', 'module' => 'procurement', 'description' => 'Kelola Master Pemasok (PBF) & pemetaan Distributor-Manufacturer'],
            ['name' => 'procurement.requisitions.manage', 'module' => 'procurement', 'description' => 'Buat dan ajukan Usulan Pembelian (PR)'],
            ['name' => 'procurement.requisitions.approve', 'module' => 'procurement', 'description' => 'Review, setujui, atau tolak Usulan Pembelian (PR)'],
            ['name' => 'procurement.stock.manage', 'module' => 'procurement', 'description' => 'Kelola master barang, stok batch FEFO & kartu stok'],
            ['name' => 'procurement.orders.manage', 'module' => 'procurement', 'description' => 'Buat dan kelola Order Pembelian (PO / Surat Pesanan) — eksklusif Pengadaan'],
            ['name' => 'procurement.receipts.manage', 'module' => 'procurement', 'description' => 'Terima barang masuk (GRN) per batch & kedaluwarsa'],
            ['name' => 'procurement.opname.manage', 'module' => 'procurement', 'description' => 'Laksanakan Stock Opname & terbitkan Berita Acara'],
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
                'admin' => ['name' => 'Admin RS', 'perms' => ['iam.users.manage', 'iam.roles.view', 'master.organization_managers.manage']],
                'org_manager' => [
                    'name' => 'Manager Organisasi',
                    'perms' => [
                        'org_manager.workspace.access',
                        'org_manager.requisitions.approve',
                    ],
                ],
                'admission' => ['name' => 'Petugas Admisi', 'perms' => ['patient.registrations.create', 'patient.registrations.view']],
                'dokter' => ['name' => 'Dokter', 'perms' => ['clinical.observations.write', 'clinical.soap.write']],
                'perawat' => ['name' => 'Perawat', 'perms' => ['clinical.observations.write', 'clinical.soap.write']],
                'apoteker' => ['name' => 'Apoteker', 'perms' => ['pharmacy.dispense.execute']],
                'kasir' => ['name' => 'Kasir', 'perms' => ['billing.invoices.manage']],
                'akuntansi' => ['name' => 'Akuntansi', 'perms' => ['accounting.journals.post']],
                'gudang_farmasi' => [
                    'name' => 'Gudang Farmasi',
                    'perms' => [
                        'procurement.pharmacy.manage',
                        'procurement.vendors.manage',
                        'procurement.requisitions.manage',
                        'procurement.stock.manage',
                        'procurement.receipts.manage',
                        'procurement.opname.manage',
                    ],
                ],
                'pengadaan' => [
                    'name' => 'Unit Pengadaan',
                    'perms' => [
                        'procurement.purchasing.manage',
                        'procurement.vendors.manage',
                        'procurement.requisitions.approve',
                        'procurement.orders.manage',
                    ],
                ],
                'gudang_umum' => [
                    'name' => 'Gudang Umum',
                    'perms' => [
                        'procurement.general.manage',
                        'procurement.stock.manage',
                        'procurement.orders.manage',
                        'procurement.receipts.manage',
                        'procurement.opname.manage',
                    ],
                ],
                'gudang_gizi' => [
                    'name' => 'Gudang Gizi',
                    'perms' => [
                        'procurement.nutrition.manage',
                        'procurement.stock.manage',
                        'procurement.orders.manage',
                        'procurement.receipts.manage',
                        'procurement.opname.manage',
                    ],
                ],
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

            // Demo accounts for all 10 roles (local dev only — TOTP secret: JBSWY3DPEHPK3PXP)
            $demoAccounts = [
                ['username' => 'admin.rs', 'name' => 'Administrator RS Demo', 'email' => 'admin@rs-demo.local', 'pin' => '849201', 'role' => 'admin'],
                ['username' => 'admisi.rs', 'name' => 'Petugas Admisi RS Demo', 'email' => 'admisi@rs-demo.local', 'pin' => '741852', 'role' => 'admission'],
                ['username' => 'dokter.rs', 'name' => 'dr. Andi Pratama, Sp.PD', 'email' => 'dokter@rs-demo.local', 'pin' => '639258', 'role' => 'dokter'],
                ['username' => 'perawat.rs', 'name' => 'Ns. Rina Kartika', 'email' => 'perawat@rs-demo.local', 'pin' => '528147', 'role' => 'perawat'],
                ['username' => 'apoteker.rs', 'name' => 'apt. Dewi Lestari', 'email' => 'apoteker@rs-demo.local', 'pin' => '417963', 'role' => 'apoteker'],
                ['username' => 'kasir.rs', 'name' => 'Budi Kasir RS', 'email' => 'kasir@rs-demo.local', 'pin' => '369258', 'role' => 'kasir'],
                ['username' => 'akuntansi.rs', 'name' => 'Siti Akuntansi RS', 'email' => 'akuntansi@rs-demo.local', 'pin' => '258147', 'role' => 'akuntansi'],
                ['username' => 'gudang.farmasi', 'name' => 'Hendra Gudang Farmasi', 'email' => 'gudang.farmasi@rs-demo.local', 'pin' => '482916', 'role' => 'gudang_farmasi'],
                ['username' => 'pengadaan.rs', 'name' => 'Rizal Pengadaan RS', 'email' => 'pengadaan@rs-demo.local', 'pin' => '725914', 'role' => 'pengadaan'],
                ['username' => 'gudang.umum', 'name' => 'Rahmat Gudang Umum', 'email' => 'gudang.umum@rs-demo.local', 'pin' => '593827', 'role' => 'gudang_umum'],
                ['username' => 'gudang.gizi', 'name' => 'Lina Gudang Gizi', 'email' => 'gudang.gizi@rs-demo.local', 'pin' => '614938', 'role' => 'gudang_gizi'],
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
