<?php

declare(strict_types=1);

use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Tenant;
use App\Shared\Services\LicenseService;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function createIamTestUser(Tenant $tenant, array $roleCodes, string $username, array $overrides = []): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCodes, $username, $overrides): User {
        /** @var User $user */
        $user = User::query()->create(array_merge([
            'username' => $username,
            'name' => ucfirst($username),
            'email' => $username.'@example.test',
            'pin_hash' => Hash::make('849201'),
            'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ], $overrides));

        foreach ($roleCodes as $code) {
            $role = Role::query()->firstOrCreate(
                ['code' => $code],
                ['name' => ucfirst($code), 'is_system' => true],
            );

            $user->roles()->attach($role->id, [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
            ]);
        }

        return $user->load('roles');
    });
}

it('allows admin to filter users and displays read-only practitioner badge when linked', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-USR-01',
        'name' => 'RS User Mgmt 01',
        'subdomain' => 'usr01',
        'is_active' => true,
    ]);

    $admin = createIamTestUser($tenant, ['admin'], 'admin.usr01');
    $doctor = createIamTestUser($tenant, ['dokter'], 'dr.budi', [
        'name' => 'dr. Budi Santoso',
        'email' => 'budi@rs01.test',
    ]);
    $lockedNurse = createIamTestUser($tenant, ['perawat'], 'ns.siti', [
        'name' => 'Ns. Siti Aminah',
        'locked_until' => now()->addMinutes(15),
        'failed_login_attempts' => 5,
    ]);

    TenantContext::run($tenant->id, function () use ($doctor): void {
        $profession = Profession::query()->firstOrCreate(
            ['code' => 'DOKTER_SP'],
            ['name' => 'Dokter Spesialis'],
        );

        Practitioner::query()->create([
            'user_id' => $doctor->id,
            'profession_id' => $profession->id,
            'full_name' => 'dr. Budi Santoso, Sp.PD',
            'specialty' => 'Penyakit Dalam',
            'is_active' => true,
        ]);
    });

    // Search by name & verify read-only Practitioner badge
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.index', ['q' => 'Budi']))
        ->assertOk()
        ->assertSee('dr. Budi Santoso')
        ->assertSee('PPA: Dokter Spesialis')
        ->assertSee('Penyakit Dalam')
        ->assertDontSee('Ns. Siti Aminah');

    // Filter locked status on index (clean table links to dedicated show page)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.index', ['status' => 'locked']))
        ->assertOk()
        ->assertSee('Ns. Siti Aminah')
        ->assertSee('Terkunci')
        ->assertSee(route('admin.iam.users.show', $lockedNurse))
        ->assertDontSee('Reset TOTP')
        ->assertDontSee('dr. Budi Santoso');

    // Dedicated user management page displays all admin actions & Practitioner badge
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.show', $lockedNurse))
        ->assertOk()
        ->assertSee('Ns. Siti Aminah')
        ->assertSee('Profil Akun Staf')
        ->assertSee('Kelola Role Staf')
        ->assertSee('Reset PIN Login')
        ->assertSee('Unlock Akun')
        ->assertSee('Reset TOTP');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.iam.users.show', $doctor))
        ->assertOk()
        ->assertSee('PPA: Dokter Spesialis')
        ->assertSee('Penyakit Dalam');
});

it('allows admin to update user profile and sync user_roles atomically with audit logs', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-USR-02',
        'name' => 'RS User Mgmt 02',
        'subdomain' => 'usr02',
        'is_active' => true,
    ]);

    $admin = createIamTestUser($tenant, ['admin'], 'admin.usr02');
    $staff = createIamTestUser($tenant, ['perawat'], 'staf.awal', [
        'name' => 'Staf Awal',
        'email' => 'awal@rs02.test',
    ]);

    $dokterRole = TenantContext::run($tenant->id, fn () => Role::query()->firstOrCreate(['code' => 'dokter'], ['name' => 'Dokter']));
    $apotekerRole = TenantContext::run($tenant->id, fn () => Role::query()->firstOrCreate(['code' => 'apoteker'], ['name' => 'Apoteker']));

    // 1. Update profile
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.update', $staff), [
            'name' => 'Staf Diperbarui',
            'email' => 'baru@rs02.test',
            'username' => 'staf_baru',
        ])
        ->assertRedirect(route('admin.iam.users.show', $staff));

    $refreshed = TenantContext::run($tenant->id, fn () => User::query()->findOrFail($staff->id));
    expect($refreshed->name)->toBe('Staf Diperbarui')
        ->and($refreshed->email)->toBe('baru@rs02.test')
        ->and($refreshed->username)->toBe('staf_baru');

    // 2. Duplicate username within same tenant is rejected
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.update', $staff), [
            'name' => 'Staf Diperbarui',
            'email' => 'baru@rs02.test',
            'username' => $admin->username,
        ])
        ->assertSessionHasErrors('username');

    // 3. Sync user_roles: replace [perawat] with [dokter, apoteker]
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $staff), [
            'role_ids' => [$dokterRole->id, $apotekerRole->id],
        ])
        ->assertRedirect(route('admin.iam.users.show', $staff));

    $synced = TenantContext::run($tenant->id, fn () => User::query()->with('roles')->findOrFail($staff->id));
    expect($synced->hasRole('dokter'))->toBeTrue()
        ->and($synced->hasRole('apoteker'))->toBeTrue()
        ->and($synced->hasRole('perawat'))->toBeFalse();

    // Verify pivot rows carry tenant_id and UUID id
    $pivotRows = DB::table(SchemaTable::name('master.user_roles'))
        ->where('tenant_id', $tenant->id)
        ->where('user_id', $staff->id)
        ->get();

    expect($pivotRows)->toHaveCount(2);
    foreach ($pivotRows as $row) {
        expect(Str::isUuid((string) $row->id))->toBeTrue()
            ->and((string) $row->tenant_id)->toBe($tenant->id);
    }

    // Verify audit events logged
    $auditEvents = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->pluck('event_type')
        ->all();

    expect($auditEvents)->toContain(AuthEventType::USER_UPDATED->value)
        ->and($auditEvents)->toContain(AuthEventType::USER_ROLES_SYNCED->value);
});

it('enforces self-admin, self-deactivation, and last-active-admin safeguards', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-USR-03',
        'name' => 'RS User Mgmt 03',
        'subdomain' => 'usr03',
        'is_active' => true,
    ]);

    $admin = createIamTestUser($tenant, ['admin'], 'admin.utama');
    $kasirRole = TenantContext::run($tenant->id, fn () => Role::query()->firstOrCreate(['code' => 'kasir'], ['name' => 'Kasir']));

    // 1. Admin cannot revoke admin role from themselves
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $admin), [
            'role_ids' => [$kasirRole->id],
        ])
        ->assertSessionHasErrors('role_ids');

    // 2. Admin cannot deactivate themselves
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.iam.users.toggle-status', $admin))
        ->assertSessionHasErrors('status');

    // 3. Empty role_ids is rejected
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.iam.users.roles.sync', $admin), [
            'role_ids' => [],
        ])
        ->assertSessionHasErrors('role_ids');

    $stillAdmin = TenantContext::run($tenant->id, fn () => User::query()->with('roles')->findOrFail($admin->id));
    expect($stillAdmin->is_active)->toBeTrue()
        ->and($stillAdmin->hasRole('admin'))->toBeTrue();
});

it('toggles user active status, terminates deactivated sessions, and enforces license seat quota on reactivation', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-USR-04',
        'name' => 'RS User Mgmt 04',
        'subdomain' => 'usr04',
        'is_active' => true,
    ]);

    $admin = createIamTestUser($tenant, ['admin'], 'admin.usr04');
    $staff = createIamTestUser($tenant, ['kasir'], 'kasir.usr04');

    // 1. Deactivate staff
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.iam.users.toggle-status', $staff))
        ->assertRedirect(route('admin.iam.users.show', $staff));

    $deactivated = TenantContext::run($tenant->id, fn () => User::query()->findOrFail($staff->id));
    expect($deactivated->is_active)->toBeFalse();

    // 2. Deactivated user with an existing session is immediately logged out on next request
    $this->actingAs($deactivated)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('workspace.home'))
        ->assertRedirect(route('auth.login'));

    $this->assertGuest();

    // 3. Simulate full license quota (active_users = 1, max_users = 1) -> reactivation must fail
    $licenseService = app(LicenseService::class);
    Cache::put($licenseService->cacheKey($tenant->id), [
        'valid' => true,
        'expired' => false,
        'reason' => null,
        'payload' => ['max_user' => 1, 'valid_to' => now()->addYear()->toDateString()],
        'key_preview' => 'YNKP-TEST',
        'active_users' => 1,
        'max_users' => 1,
        'remaining_seats' => 0,
        'over_quota' => false,
        'valid_to' => now()->addYear()->toDateString(),
        'synced_at' => now()->toIso8601String(),
        'expires_cache_at' => now()->addHours(24)->toIso8601String(),
        'sync_error' => null,
    ], now()->addHours(24));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.iam.users.toggle-status', $staff))
        ->assertSessionHasErrors('username');

    // 4. Increase seat quota to 5 -> reactivation succeeds
    Cache::put($licenseService->cacheKey($tenant->id), [
        'valid' => true,
        'expired' => false,
        'reason' => null,
        'payload' => ['max_user' => 5, 'valid_to' => now()->addYear()->toDateString()],
        'key_preview' => 'YNKP-TEST',
        'active_users' => 1,
        'max_users' => 5,
        'remaining_seats' => 4,
        'over_quota' => false,
        'valid_to' => now()->addYear()->toDateString(),
        'synced_at' => now()->toIso8601String(),
        'expires_cache_at' => now()->addHours(24)->toIso8601String(),
        'sync_error' => null,
    ], now()->addHours(24));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.iam.users.toggle-status', $staff))
        ->assertRedirect(route('admin.iam.users.show', $staff));

    $reactivated = TenantContext::run($tenant->id, fn () => User::query()->findOrFail($staff->id));
    expect($reactivated->is_active)->toBeTrue();
});

it('allows admin to reset PIN with policy enforcement and unlock account without resetting TOTP', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-USR-05',
        'name' => 'RS User Mgmt 05',
        'subdomain' => 'usr05',
        'is_active' => true,
    ]);

    $admin = createIamTestUser($tenant, ['admin'], 'admin.usr05');
    $lockedStaff = createIamTestUser($tenant, ['perawat'], 'perawat.usr05', [
        'failed_login_attempts' => 5,
        'locked_until' => now()->addMinutes(15),
    ]);
    $originalTotpSecret = $lockedStaff->totp_secret_encrypted;
    $originalTotpConfirmedAt = $lockedStaff->totp_confirmed_at;

    // 1. Unlock without touching TOTP
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.users.unlock', $lockedStaff))
        ->assertRedirect(route('admin.iam.users.show', $lockedStaff));

    $unlocked = TenantContext::run($tenant->id, fn () => User::query()->findOrFail($lockedStaff->id));
    expect($unlocked->isLocked())->toBeFalse()
        ->and($unlocked->failed_login_attempts)->toBe(0)
        ->and($unlocked->totp_secret_encrypted)->toBe($originalTotpSecret)
        ->and($unlocked->totp_confirmed_at?->toIso8601String())->toBe($originalTotpConfirmedAt?->toIso8601String());

    // 2. Weak PIN rejected by PinPolicyService
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.users.reset-pin', $lockedStaff), [
            'pin' => '123456',
            'pin_confirmation' => '123456',
        ])
        ->assertSessionHasErrors('pin');

    // 3. Strong PIN accepted & stored hashed
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.iam.users.reset-pin', $lockedStaff), [
            'pin' => '739154',
            'pin_confirmation' => '739154',
        ])
        ->assertRedirect(route('admin.iam.users.show', $lockedStaff));

    $pinUpdated = TenantContext::run($tenant->id, fn () => User::query()->findOrFail($lockedStaff->id));
    expect(Hash::check('739154', $pinUpdated->pin_hash))->toBeTrue();
});

it('blocks non-admin roles and enforces strict multi-tenant RLS isolation on user & role management', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-USR-A',
        'name' => 'RS Tenant A',
        'subdomain' => 'usra',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-USR-B',
        'name' => 'RS Tenant B',
        'subdomain' => 'usrb',
        'is_active' => true,
    ]);

    $adminA = createIamTestUser($tenantA, ['admin'], 'admin.a');
    $doctorA = createIamTestUser($tenantA, ['dokter'], 'dokter.a');
    $staffB = createIamTestUser($tenantB, ['perawat'], 'perawat.b');
    $roleB = TenantContext::run($tenantB->id, fn () => Role::query()->where('code', 'perawat')->firstOrFail());

    // 1. Non-admin receives 403 Forbidden
    $this->actingAs($doctorA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.iam.users.show', $doctorA))
        ->assertForbidden();

    $this->actingAs($doctorA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.iam.users.update', $doctorA), [
            'name' => 'Hack',
            'email' => 'hack@a.test',
            'username' => 'hack',
        ])
        ->assertForbidden();

    $this->actingAs($doctorA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->patch(route('admin.iam.users.toggle-status', $adminA))
        ->assertForbidden();

    // 2. Admin Tenant A cannot access or mutate Tenant B's user (404 via tenant scope / RLS)
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.iam.users.show', $staffB))
        ->assertNotFound();

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.iam.users.update', $staffB), [
            'name' => 'Cross Tenant',
            'email' => 'cross@a.test',
            'username' => 'cross_tenant',
        ])
        ->assertNotFound();

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->patch(route('admin.iam.users.toggle-status', $staffB))
        ->assertNotFound();

    // 3. Admin Tenant A cannot assign Tenant B's role_id to Tenant A's user
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.iam.users.roles.sync', $doctorA), [
            'role_ids' => [$roleB->id],
        ])
        ->assertSessionHasErrors('role_ids.0');
});
