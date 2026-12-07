<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Permission;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Str;

function createPermissionTestUser(Tenant $tenant, string $roleCode, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCode, $username): User {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);
        $user = User::query()->create([
            'username' => $username,
            'name' => ucfirst($username),
            'email' => $username.'@example.test',
            'pin_hash' => bcrypt('123456'),
            'is_active' => true,
        ]);

        $user->roles()->attach($role->id, [
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
        ]);

        return $user->load('roles');
    });
}

it('allows admin to create, update permissions and sync permissions to tenant roles', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PERM-01',
        'name' => 'RS Permission Demo',
        'subdomain' => 'perm01',
        'is_active' => true,
    ]);
    $admin = createPermissionTestUser($tenant, 'admin', 'admin.perm01');
    $kasir = createPermissionTestUser($tenant, 'kasir', 'kasir.perm01');
    $kasirRole = TenantContext::run($tenant->id, fn () => Role::query()->where('code', 'kasir')->firstOrFail());

    // 1. Tambah Permission (module otomatis terisi dari segmen pertama bila kosong)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.permissions.store'), [
            'name' => 'billing.invoice.approve',
            'description' => 'Menyetujui faktur tagihan pasien',
        ])
        ->assertRedirect(route('admin.iam.roles.index', ['module' => 'billing']));

    $perm1 = Permission::query()->where('name', 'billing.invoice.approve')->firstOrFail();
    expect($perm1->module)->toBe('billing')
        ->and($perm1->description)->toBe('Menyetujui faktur tagihan pasien');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.permissions.store'), [
            'name' => 'billing.payment.void',
            'module' => 'billing',
            'description' => 'Membatalkan pembayaran kasir',
        ])
        ->assertRedirect(route('admin.iam.roles.index', ['module' => 'billing']));

    $perm2 = Permission::query()->where('name', 'billing.payment.void')->firstOrFail();

    // 2. Format nama permission salah dan duplikat ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.permissions.store'), [
            'name' => 'invalidformat',
            'module' => 'billing',
        ])
        ->assertSessionHasErrors('name');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.permissions.store'), [
            'name' => 'billing.invoice.approve',
            'module' => 'billing',
        ])
        ->assertSessionHasErrors('name');

    // 3. Edit Permission
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.permissions.update', $perm1), [
            'name' => 'billing.invoice.approve',
            'module' => 'billing',
            'description' => 'Persetujuan faktur & diskon',
        ])
        ->assertRedirect(route('admin.iam.roles.index', ['module' => 'billing']));

    expect($perm1->refresh()->description)->toBe('Persetujuan faktur & diskon');

    // 4. Sync 2 permission ke role kasir
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.roles.permissions.sync', $kasirRole), [
            'permission_ids' => [$perm1->id, $perm2->id],
        ])
        ->assertRedirect(route('admin.iam.roles.index'));

    $kasirSynced = TenantContext::run($tenant->id, fn () => User::query()->with('roles.permissions')->findOrFail($kasir->id));
    expect($kasirSynced->hasPermission('billing.invoice.approve'))->toBeTrue()
        ->and($kasirSynced->hasPermission('billing.payment.void'))->toBeTrue();

    // 5. Sync ulang hanya 1 permission -> permission kedua otomatis ter-detach
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.roles.permissions.sync', $kasirRole), [
            'permission_ids' => [$perm1->id],
        ])
        ->assertRedirect(route('admin.iam.roles.index'));

    $kasirAfterDetach = TenantContext::run($tenant->id, fn () => User::query()->with('roles.permissions')->findOrFail($kasir->id));
    expect($kasirAfterDetach->hasPermission('billing.invoice.approve'))->toBeTrue()
        ->and($kasirAfterDetach->hasPermission('billing.payment.void'))->toBeFalse();

    // 6. Halaman index menampilkan filter modul & pencarian
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.roles.index', ['module' => 'billing', 'q' => 'approve']))
        ->assertOk()
        ->assertSee('billing.invoice.approve')
        ->assertSee('Atur Permission Role');
});

it('forbids non-admin roles from managing permissions or syncing role permissions', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PERM-RBAC-'.strtoupper($roleCode),
        'name' => 'RS Perm RBAC '.$roleCode,
        'subdomain' => 'permrbac'.$roleCode,
        'is_active' => true,
    ]);
    $user = createPermissionTestUser($tenant, $roleCode, 'perm.'.$roleCode);
    $role = TenantContext::run($tenant->id, fn () => Role::query()->where('code', $roleCode)->firstOrFail());

    $this->actingAs($user)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.permissions.store'), [
            'name' => 'billing.invoice.read',
            'module' => 'billing',
        ])
        ->assertForbidden();

    $this->actingAs($user)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.roles.permissions.sync', $role), [
            'permission_ids' => [],
        ])
        ->assertForbidden();
})->with(['dokter', 'perawat', 'admission', 'apoteker', 'kasir']);

it('enforces multi-tenant isolation when syncing permissions to roles', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-PERM-A', 'name' => 'RS Perm A', 'subdomain' => 'perma', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-PERM-B', 'name' => 'RS Perm B', 'subdomain' => 'permb', 'is_active' => true]);

    $adminA = createPermissionTestUser($tenantA, 'admin', 'admin.perma');
    $adminB = createPermissionTestUser($tenantB, 'admin', 'admin.permb');
    $dokterA = createPermissionTestUser($tenantA, 'dokter', 'dokter.perma');
    $dokterB = createPermissionTestUser($tenantB, 'dokter', 'dokter.permb');

    $roleDokterA = TenantContext::run($tenantA->id, fn () => Role::query()->where('code', 'dokter')->firstOrFail());

    $perm = Permission::query()->create([
        'name' => 'clinical.soap.verify_dpjp',
        'module' => 'clinical',
        'description' => 'Verifikasi CPPT SOAP oleh DPJP',
    ]);

    // Admin A sync permission ke role dokter Tenant A
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.iam.roles.permissions.sync', $roleDokterA), [
            'permission_ids' => [$perm->id],
        ])
        ->assertRedirect(route('admin.iam.roles.index'));

    // Dokter B di Tenant B tidak ikut mendapat permission tersebut
    $dokterBLoaded = TenantContext::run($tenantB->id, fn () => User::query()->with('roles.permissions')->findOrFail($dokterB->id));
    expect($dokterBLoaded->hasPermission('clinical.soap.verify_dpjp'))->toBeFalse();

    // Admin B tidak bisa mengubah permission role milik Tenant A (404 karena global tenant scope)
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->put(route('admin.iam.roles.permissions.sync', $roleDokterA), [
            'permission_ids' => [],
        ])
        ->assertNotFound();

    // Dokter A tetap memiliki permission miliknya
    $dokterALoaded = TenantContext::run($tenantA->id, fn () => User::query()->with('roles.permissions')->findOrFail($dokterA->id));
    expect($dokterALoaded->hasPermission('clinical.soap.verify_dpjp'))->toBeTrue();
});
