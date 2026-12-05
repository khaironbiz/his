<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

it('allows admin role to access IAM user management and blocks non-admin roles with 403', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-RBAC',
        'name' => 'RS RBAC Test',
        'subdomain' => 'rbac',
        'is_active' => true,
    ]);

    [$adminUser, $doctorUser] = TenantContext::run($tenant->id, function () use ($tenant): array {
        $adminRole = Role::query()->create(['code' => 'admin', 'name' => 'Admin RS', 'is_system' => true]);
        $doctorRole = Role::query()->create(['code' => 'dokter', 'name' => 'Dokter', 'is_system' => true]);

        $admin = User::query()->create([
            'name' => 'Admin RS',
            'email' => 'admin@rbac.local',
            'username' => 'admin.rbac',
            'pin_hash' => Hash::make('849201'),
            'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
        $admin->roles()->attach($adminRole->id, ['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id]);

        $doctor = User::query()->create([
            'name' => 'dr. Budi',
            'email' => 'budi@rbac.local',
            'username' => 'dr.budi',
            'pin_hash' => Hash::make('739152'),
            'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
        $doctor->roles()->attach($doctorRole->id, ['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id]);

        return [$admin->load('roles'), $doctor->load('roles')];
    });

    // Admin can access
    $this->actingAs($adminUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/admin/iam/users')
        ->assertOk()
        ->assertSee('dr. Budi');

    // Doctor is forbidden (403)
    $this->actingAs($doctorUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/admin/iam/users')
        ->assertForbidden();
});

it('isolates IAM users strictly between Tenant A and Tenant B', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-ISO-A', 'name' => 'RS A', 'subdomain' => 'iso-a', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-ISO-B', 'name' => 'RS B', 'subdomain' => 'iso-b', 'is_active' => true]);

    $adminA = TenantContext::run($tenantA->id, function () use ($tenantA): User {
        $role = Role::query()->create(['code' => 'admin', 'name' => 'Admin', 'is_system' => true]);
        $user = User::query()->create([
            'name' => 'Admin Tenant A',
            'email' => 'admin@a.local',
            'username' => 'admin.a',
            'pin_hash' => Hash::make('849201'),
            'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id, ['id' => (string) Str::uuid(), 'tenant_id' => $tenantA->id]);

        return $user->load('roles');
    });

    TenantContext::run($tenantB->id, function (): void {
        User::query()->create([
            'name' => 'Secret Staff Tenant B',
            'email' => 'secret@b.local',
            'username' => 'staff.b',
            'pin_hash' => Hash::make('849201'),
            'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
    });

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get('/admin/iam/users')
        ->assertOk()
        ->assertSee('Admin Tenant A')
        ->assertDontSee('Secret Staff Tenant B');
});
