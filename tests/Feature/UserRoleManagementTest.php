<?php

declare(strict_types=1);

use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function createUserRoleTestStaff(Tenant $tenant, string $roleCode, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCode, $username): User {
        $role = Role::query()->firstOrCreate(
            ['code' => $roleCode],
            ['name' => ucfirst($roleCode), 'is_system' => true],
        );

        $user = User::query()->create([
            'username' => $username,
            'name' => ucfirst($username),
            'email' => $username.'@example.test',
            'pin_hash' => bcrypt('849201'),
            'is_active' => true,
        ]);

        $user->roles()->attach($role->id, [
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
        ]);

        return $user->load('roles');
    });
}

it('allows admin to edit and sync multiple roles for an existing user and logs audit event', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-UROLE-01',
        'name' => 'RS User Role Demo',
        'subdomain' => 'urole01',
        'is_active' => true,
    ]);

    $admin = createUserRoleTestStaff($tenant, 'admin', 'admin.urole01');
    $staff = createUserRoleTestStaff($tenant, 'perawat', 'perawat.urole01');

    [$rolePerawat, $roleDokter, $roleKasir] = TenantContext::run($tenant->id, function (): array {
        return [
            Role::query()->where('code', 'perawat')->firstOrFail(),
            Role::query()->firstOrCreate(['code' => 'dokter'], ['name' => 'Dokter', 'is_system' => true]),
            Role::query()->firstOrCreate(['code' => 'kasir'], ['name' => 'Kasir', 'is_system' => true]),
        ];
    });

    // Halaman Daftar User menautkan ke halaman kelola terpisah, dan halaman kelola menampilkan form Kelola Role Staf
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.index'))
        ->assertOk()
        ->assertSee('Kelola')
        ->assertSee(route('admin.iam.users.show', $staff));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.show', $staff))
        ->assertOk()
        ->assertSee('Kelola Role Staf');

    // 1. Tambah multi-role (perawat + kasir) ke user eksisting
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $staff), [
            'role_ids' => [$rolePerawat->id, $roleKasir->id],
        ])
        ->assertRedirect(route('admin.iam.users.show', $staff))
        ->assertSessionHas('status');

    $reloaded = TenantContext::run($tenant->id, fn () => User::query()->with('roles')->findOrFail($staff->id));
    expect($reloaded->hasRole('perawat'))->toBeTrue()
        ->and($reloaded->hasRole('kasir'))->toBeTrue()
        ->and($reloaded->hasRole('dokter'))->toBeFalse();

    // 2. Ganti role menjadi dokter saja -> perawat & kasir ter-detach
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $staff), [
            'role_ids' => [$roleDokter->id],
        ])
        ->assertRedirect(route('admin.iam.users.show', $staff));

    $reloadedAfterReplace = TenantContext::run($tenant->id, fn () => User::query()->with('roles')->findOrFail($staff->id));
    expect($reloadedAfterReplace->hasRole('dokter'))->toBeTrue()
        ->and($reloadedAfterReplace->hasRole('perawat'))->toBeFalse()
        ->and($reloadedAfterReplace->hasRole('kasir'))->toBeFalse();

    // 3. Audit event tercatat
    $auditExists = TenantContext::run($tenant->id, fn (): bool => DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->where('event_type', AuthEventType::USER_ROLES_SYNCED->value)
        ->where('actor_user_id', $admin->id)
        ->exists());

    expect($auditExists)->toBeTrue();
});

it('rejects empty role list and prevents removing self-admin or last-active-admin role', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-UROLE-SAFE',
        'name' => 'RS Safeguard Demo',
        'subdomain' => 'urolesafe',
        'is_active' => true,
    ]);

    $admin = createUserRoleTestStaff($tenant, 'admin', 'admin.safe01');
    $rolePerawat = TenantContext::run($tenant->id, fn () => Role::query()->firstOrCreate(
        ['code' => 'perawat'],
        ['name' => 'Perawat', 'is_system' => true],
    ));

    // 1. role_ids kosong ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $admin), [
            'role_ids' => [],
        ])
        ->assertSessionHasErrors('role_ids');

    // 2. Admin tidak boleh mencabut role admin dari akunnya sendiri
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $admin), [
            'role_ids' => [$rolePerawat->id],
        ])
        ->assertSessionHasErrors('role_ids');

    $stillAdmin = TenantContext::run($tenant->id, fn () => User::query()->with('roles')->findOrFail($admin->id));
    expect($stillAdmin->hasRole('admin'))->toBeTrue();
});

it('forbids non-admin roles from editing user roles', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-UROLE-RBAC-'.strtoupper($roleCode),
        'name' => 'RS User Role RBAC '.$roleCode,
        'subdomain' => 'urolerbac'.$roleCode,
        'is_active' => true,
    ]);

    $actor = createUserRoleTestStaff($tenant, $roleCode, 'actor.'.$roleCode);
    $target = createUserRoleTestStaff($tenant, 'perawat', 'target.'.$roleCode);
    $role = TenantContext::run($tenant->id, fn () => Role::query()->where('code', $roleCode)->firstOrFail());

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $target), [
            'role_ids' => [$role->id],
        ])
        ->assertForbidden();
})->with(['dokter', 'perawat', 'admission', 'apoteker', 'kasir']);

it('enforces multi-tenant isolation when syncing user roles', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-UROLE-A', 'name' => 'RS URole A', 'subdomain' => 'urolea', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-UROLE-B', 'name' => 'RS URole B', 'subdomain' => 'uroleb', 'is_active' => true]);

    $adminA = createUserRoleTestStaff($tenantA, 'admin', 'admin.urolea');
    $adminB = createUserRoleTestStaff($tenantB, 'admin', 'admin.uroleb');
    $staffA = createUserRoleTestStaff($tenantA, 'perawat', 'perawat.urolea');

    $roleDokterB = TenantContext::run($tenantB->id, fn () => Role::query()->firstOrCreate(
        ['code' => 'dokter'],
        ['name' => 'Dokter', 'is_system' => true],
    ));

    // 1. Admin Tenant B tidak bisa mengubah role user milik Tenant A (404 karena tenant scope)
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->put(route('admin.iam.users.roles.sync', $staffA), [
            'role_ids' => [$roleDokterB->id],
        ])
        ->assertNotFound();

    // 2. Admin Tenant A tidak bisa menempelkan Role milik Tenant B ke user Tenant A
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.iam.users.roles.sync', $staffA), [
            'role_ids' => [$roleDokterB->id],
        ])
        ->assertSessionHasErrors('role_ids.0');

    // Role staffA tetap tidak berubah
    $staffALoaded = TenantContext::run($tenantA->id, fn () => User::query()->with('roles')->findOrFail($staffA->id));
    expect($staffALoaded->hasRole('perawat'))->toBeTrue()
        ->and($staffALoaded->hasRole('dokter'))->toBeFalse();
});
