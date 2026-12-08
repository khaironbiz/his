<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\ActiveRoleContext;
use App\Shared\Support\RoleNavigationBuilder;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Str;

/**
 * @param  array<int, string>  $roleCodes
 */
function createMultiRoleStaff(Tenant $tenant, array $roleCodes, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCodes, $username): User {
        $user = User::query()->create([
            'username' => $username,
            'name' => ucfirst($username),
            'email' => $username.'@example.test',
            'pin_hash' => bcrypt('849201'),
            'is_active' => true,
        ]);

        foreach ($roleCodes as $roleCode) {
            $role = Role::query()->firstOrCreate(
                ['code' => $roleCode],
                ['name' => ucwords(str_replace('_', ' ', $roleCode)), 'is_system' => true],
            );

            $user->roles()->attach($role->id, [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
            ]);
        }

        return $user->load('roles');
    });
}

it('restricts multi-role user navigation and route access strictly to the active role and allows switching roles', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SW-01',
        'name' => 'RS Role Switcher',
        'subdomain' => 'rs-sw-01',
        'is_active' => true,
    ]);

    $multiUser = createMultiRoleStaff($tenant, ['admin', 'gudang_farmasi', 'pengadaan'], 'budi.multi');

    // Default active role by priority: `admin`
    TenantContext::run($tenant->id, static function () use ($multiUser): void {
        expect(ActiveRoleContext::resolve($multiUser))->toBe('admin');

        $navGroups = array_column(RoleNavigationBuilder::forUser($multiUser), 'group');
        expect($navGroups)->toBe([
            'Umum',
            'IAM & Hak Akses',
            'Struktur & SDM RS',
            'Jadwal & Pembiayaan',
            'Terminologi & Sistem',
        ]);

        $palette = RoleNavigationBuilder::commandPaletteData($multiUser);
        expect($palette['roles'])->toHaveCount(3)
            ->and(collect($palette['menus'])->pluck('group')->unique()->values()->all())
            ->toBe([
                'Umum',
                'IAM & Hak Akses',
                'Struktur & SDM RS',
                'Jadwal & Pembiayaan',
                'Terminologi & Sistem',
            ]);
    });

    // Can access admin route when active role is admin
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.index'))
        ->assertOk()
        ->assertSee('data-testid="active-role-switcher"', false)
        ->assertSee('IAM &amp; Hak Akses', false)
        ->assertSee('Struktur &amp; SDM RS', false)
        ->assertDontSee('Stok Perbekalan Farmasi');

    // Blocked (403) from accessing inactive role's exclusive route (`pengadaan`) even though user holds it
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('pengadaan.procurement.orders.index'))
        ->assertForbidden();

    // Switch active role to `gudang_farmasi`
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('auth.active-role.switch'), [
            'role_code' => 'gudang_farmasi',
        ])
        ->assertRedirect(route('gudang_farmasi.procurement.stock.index'))
        ->assertSessionHas(ActiveRoleContext::SESSION_KEY, 'gudang_farmasi');

    // Now `gudang_farmasi` route is accessible and sidebar only shows Gudang Farmasi groups
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'gudang_farmasi'])
        ->get(route('gudang_farmasi.procurement.stock.index'))
        ->assertOk()
        ->assertSee('Stok &amp; Transaksi', false)
        ->assertSee('Master Logistik', false)
        ->assertDontSee('Staf &amp; Akun IAM', false);

    // Previous role (`admin`) route is now blocked (403)
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'gudang_farmasi'])
        ->get(route('admin.iam.users.index'))
        ->assertForbidden();

    // Switch active role to `pengadaan`
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'gudang_farmasi'])
        ->post(route('auth.active-role.switch'), [
            'role_code' => 'pengadaan',
        ])
        ->assertRedirect(route('pengadaan.procurement.orders.index'))
        ->assertSessionHas(ActiveRoleContext::SESSION_KEY, 'pengadaan');

    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'pengadaan'])
        ->get(route('pengadaan.procurement.orders.index'))
        ->assertOk()
        ->assertSee('Unit Pengadaan')
        ->assertDontSee('Stok Perbekalan Farmasi');

    // When active role is `pengadaan`, `gudang_farmasi` route is blocked (403)
    $this->actingAs($multiUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'pengadaan'])
        ->get(route('gudang_farmasi.procurement.stock.index'))
        ->assertForbidden();
});

it('forbids switching to an unassigned role or a role belonging to another tenant (RLS isolation)', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-SW-A',
        'name' => 'RS Switch A',
        'subdomain' => 'rs-sw-a',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-SW-B',
        'name' => 'RS Switch B',
        'subdomain' => 'rs-sw-b',
        'is_active' => true,
    ]);

    $userA = createMultiRoleStaff($tenantA, ['kasir', 'akuntansi'], 'kasir.a');
    createMultiRoleStaff($tenantB, ['admin', 'custom_tenant_b'], 'admin.b');

    // User A cannot switch to `admin` (not assigned)
    $this->actingAs($userA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('auth.active-role.switch'), [
            'role_code' => 'admin',
        ])
        ->assertForbidden();

    // User A cannot switch to Tenant B's custom role
    $this->actingAs($userA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('auth.active-role.switch'), [
            'role_code' => 'custom_tenant_b',
        ])
        ->assertForbidden();
});

it('falls back safely to a remaining assigned role when the session active role is revoked', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SW-REV',
        'name' => 'RS Switch Revoke',
        'subdomain' => 'rs-sw-rev',
        'is_active' => true,
    ]);

    $staff = createMultiRoleStaff($tenant, ['admin', 'kasir'], 'staff.rev');

    // Revoke `admin` role in database
    TenantContext::run($tenant->id, static function () use ($staff): void {
        $adminRole = Role::query()->where('code', 'admin')->firstOrFail();
        $staff->roles()->detach($adminRole->id);
        $staff->unsetRelation('roles');
    });

    // Even if session still holds `admin`, middleware/context discards revoked role and falls back to `kasir`
    $this->actingAs($staff)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'admin'])
        ->get(route('admin.iam.users.index'))
        ->assertForbidden();

    $this->actingAs($staff)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'admin'])
        ->get(route('kasir.billing.invoices.index'))
        ->assertOk();
});
