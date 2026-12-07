<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function createProfessionTestUser(Tenant $tenant, string $roleCode, string $username): User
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

it('allows admin to create, filter, update, toggle, and delete unused professions with audit trail', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PRF-01',
        'name' => 'RS Profesi Demo',
        'subdomain' => 'prf01',
        'is_active' => true,
    ]);
    $admin = createProfessionTestUser($tenant, 'admin', 'admin.prf01');

    // 1. Create profession (auto uppercase code)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.professions.store'), [
            'code' => 'dr-sp',
            'name' => 'Dokter Spesialis',
            'is_clinical' => '1',
            'is_active' => '1',
            'fhir_code' => 'doctor',
            'description' => 'Dokter Penanggung Jawab Pelayanan (DPJP)',
        ])
        ->assertRedirect(route('admin.master.professions.index'));

    $profession = TenantContext::run($tenant->id, fn () => Profession::query()->where('code', 'DR-SP')->firstOrFail());
    expect($profession->name)->toBe('Dokter Spesialis')
        ->and($profession->is_clinical)->toBeTrue()
        ->and($profession->is_active)->toBeTrue()
        ->and($profession->fhir_code)->toBe('doctor')
        ->and($profession->description)->toBe('Dokter Penanggung Jawab Pelayanan (DPJP)');

    // 2. Duplicate code within same tenant is rejected
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.professions.store'), [
            'code' => 'DR-SP',
            'name' => 'Duplikat Spesialis',
            'is_clinical' => '1',
        ])
        ->assertSessionHasErrors('code');

    // 3. Create non-clinical profession & verify filtering on index
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.professions.store'), [
            'code' => 'adm',
            'name' => 'Administrasi RS',
            'is_clinical' => '0',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.professions.index'));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.professions.index', ['type' => 'clinical', 'q' => 'DR-SP']))
        ->assertOk()
        ->assertSee('Dokter Spesialis')
        ->assertViewHas('professions', static fn ($rows): bool => $rows->pluck('code')->all() === ['DR-SP']);

    // 4. Update profession
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.professions.update', $profession), [
            'code' => 'DR-SP-INT',
            'name' => 'Dokter Spesialis Penyakit Dalam',
            'is_clinical' => '1',
            'is_active' => '1',
            'fhir_code' => 'doctor',
            'description' => 'DPJP Penyakit Dalam',
        ])
        ->assertRedirect(route('admin.master.professions.index'));

    $profession = TenantContext::run($tenant->id, fn () => Profession::query()->findOrFail($profession->id));
    expect($profession->code)->toBe('DR-SP-INT')
        ->and($profession->name)->toBe('Dokter Spesialis Penyakit Dalam');

    // 5. Toggle active status (soft deactivation)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.professions.toggle', $profession))
        ->assertRedirect(route('admin.master.professions.index'));

    $profession = TenantContext::run($tenant->id, fn () => Profession::query()->findOrFail($profession->id));
    expect($profession->is_active)->toBeFalse();

    // 6. Delete unused profession
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.professions.destroy', $profession))
        ->assertRedirect(route('admin.master.professions.index'));

    $exists = TenantContext::run($tenant->id, fn () => Profession::query()->whereKey($profession->id)->exists());
    expect($exists)->toBeFalse();

    // 7. Verify audit trail recorded all 4 lifecycle events
    $events = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->whereIn('event_type', [
            'master.profession.created',
            'master.profession.updated',
            'master.profession.toggled',
            'master.profession.deleted',
        ])
        ->pluck('event_type')
        ->all();

    expect($events)->toContain(
        'master.profession.created',
        'master.profession.updated',
        'master.profession.toggled',
        'master.profession.deleted',
    );
});

it('blocks deletion when profession is still referenced by a practitioner (ACID hard guard)', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PRF-02',
        'name' => 'RS Guard Profesi',
        'subdomain' => 'prf02',
        'is_active' => true,
    ]);
    $admin = createProfessionTestUser($tenant, 'admin', 'admin.prf02');

    $profession = TenantContext::run($tenant->id, function (): Profession {
        /** @var Profession $prof */
        $prof = Profession::query()->create([
            'code' => 'PRW',
            'name' => 'Perawat',
            'is_clinical' => true,
            'is_active' => true,
        ]);

        Practitioner::query()->create([
            'profession_id' => $prof->id,
            'full_name' => 'Ns. Siti Aminah',
            'str_number' => 'STR-PRW-001',
            'is_active' => true,
        ]);

        return $prof;
    });

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.professions.destroy', $profession))
        ->assertSessionHasErrors('profession');

    $stillExists = TenantContext::run($tenant->id, fn () => Profession::query()->whereKey($profession->id)->exists());
    expect($stillExists)->toBeTrue();

    // Soft toggle still works safely
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.professions.toggle', $profession))
        ->assertRedirect(route('admin.master.professions.index'));

    $toggled = TenantContext::run($tenant->id, fn () => Profession::query()->findOrFail($profession->id));
    expect($toggled->is_active)->toBeFalse();
});

it('enforces role authorization and multi-tenant RLS isolation on professions management', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-PRF-A',
        'name' => 'RS Profesi A',
        'subdomain' => 'prfa',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-PRF-B',
        'name' => 'RS Profesi B',
        'subdomain' => 'prfb',
        'is_active' => true,
    ]);

    $adminA = createProfessionTestUser($tenantA, 'admin', 'admin.prfa');
    $dokterA = createProfessionTestUser($tenantA, 'dokter', 'dokter.prfa');
    $adminB = createProfessionTestUser($tenantB, 'admin', 'admin.prfb');

    // Non-admin role is forbidden
    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.professions.index'))
        ->assertForbidden();

    // Both tenants can use identical code independently
    $profA = TenantContext::run($tenantA->id, fn () => Profession::query()->create([
        'code' => 'APT',
        'name' => 'Apoteker RS A',
        'is_clinical' => true,
        'is_active' => true,
    ]));

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.professions.store'), [
            'code' => 'APT',
            'name' => 'Apoteker RS B',
            'is_clinical' => '1',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.professions.index'));

    // Tenant B cannot see Tenant A's profession on index
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.professions.index'))
        ->assertOk()
        ->assertSee('Apoteker RS B')
        ->assertDontSee('Apoteker RS A');

    // Tenant B cannot update, toggle, or delete Tenant A's profession (404 via tenant scope / RLS)
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->put(route('admin.master.professions.update', $profA), [
            'code' => 'HACKED',
            'name' => 'Hacked',
            'is_clinical' => '1',
        ])
        ->assertNotFound();

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->patch(route('admin.master.professions.toggle', $profA))
        ->assertNotFound();

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->delete(route('admin.master.professions.destroy', $profA))
        ->assertNotFound();
});
