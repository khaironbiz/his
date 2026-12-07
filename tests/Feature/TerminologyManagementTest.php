<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\CodeSystem;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TerminologyConcept;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Str;

function createTerminologyTestUser(Tenant $tenant, string $roleCode, string $username): User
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

it('allows admin to manage code systems and terminology concepts with duplicate and JSON validation guards', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-TERM-01',
        'name' => 'RS Terminologi Demo',
        'subdomain' => 'term01',
        'is_active' => true,
    ]);
    $admin = createTerminologyTestUser($tenant, 'admin', 'admin.term01');

    // 1. Tambah CodeSystem
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.code_systems.store'), [
            'code' => 'icd-10-test',
            'uri' => 'http://hl7.org/fhir/sid/icd-10-test',
            'name' => 'ICD-10 Uji Coba',
            'description' => 'Sistem kode diagnosis uji coba',
        ])
        ->assertRedirect(route('admin.master.code_systems.index'));

    $system = CodeSystem::query()->where('code', 'ICD-10-TEST')->firstOrFail();
    expect($system->uri)->toBe('http://hl7.org/fhir/sid/icd-10-test')
        ->and($system->name)->toBe('ICD-10 Uji Coba');

    // 2. Duplikat kode atau URI ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.code_systems.store'), [
            'code' => 'ICD-10-TEST',
            'uri' => 'http://hl7.org/fhir/sid/icd-10-other',
            'name' => 'Duplikat',
        ])
        ->assertSessionHasErrors('code');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.code_systems.store'), [
            'code' => 'ICD-10-OTHER',
            'uri' => 'http://hl7.org/fhir/sid/icd-10-test',
            'name' => 'Duplikat URI',
        ])
        ->assertSessionHasErrors('uri');

    // 3. Edit CodeSystem
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.code_systems.update', $system), [
            'code' => 'ICD-10-TEST',
            'uri' => 'http://hl7.org/fhir/sid/icd-10-test',
            'name' => 'ICD-10 Diagnosis Global',
            'description' => 'Diperbarui',
        ])
        ->assertRedirect(route('admin.master.code_systems.index'));

    expect($system->refresh()->name)->toBe('ICD-10 Diagnosis Global');

    // 4. Tambah TerminologyConcept dengan attributes JSON valid
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.terminology_concepts.store'), [
            'code_system_id' => $system->id,
            'code' => 'I10',
            'display' => 'Essential (primary) hypertension',
            'parent_code' => 'I10-I15',
            'definition' => 'Hipertensi esensial primer',
            'attributes_json' => '{"chapter":"IX","billable":true}',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.code_systems.index', ['code_system_id' => $system->id]));

    $concept = TerminologyConcept::query()
        ->where('code_system_id', $system->id)
        ->where('code', 'I10')
        ->firstOrFail();

    expect($concept->display)->toBe('Essential (primary) hypertension')
        ->and($concept->parent_code)->toBe('I10-I15')
        ->and($concept->attributes)->toMatchArray(['chapter' => 'IX', 'billable' => true])
        ->and($concept->is_active)->toBeTrue();

    // 5. Duplikat code pada CodeSystem sama ditolak & attributes_json tidak valid ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.terminology_concepts.store'), [
            'code_system_id' => $system->id,
            'code' => 'I10',
            'display' => 'Duplikat I10',
        ])
        ->assertSessionHasErrors('code');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.terminology_concepts.store'), [
            'code_system_id' => $system->id,
            'code' => 'I11',
            'display' => 'Hypertensive heart disease',
            'attributes_json' => '{invalid-json',
        ])
        ->assertSessionHasErrors('attributes_json');

    // 6. Edit & Toggle TerminologyConcept
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.terminology_concepts.update', $concept), [
            'code_system_id' => $system->id,
            'code' => 'I10',
            'display' => 'Essential Hypertension',
            'parent_code' => 'I10-I15',
            'attributes_json' => '{"chapter":"IX","chronic":true}',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.code_systems.index', ['code_system_id' => $system->id]));

    expect($concept->refresh()->display)->toBe('Essential Hypertension')
        ->and($concept->attributes['chronic'])->toBeTrue();

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.terminology_concepts.toggle', $concept))
        ->assertRedirect(route('admin.master.code_systems.index', ['code_system_id' => $system->id]));

    expect($concept->refresh()->is_active)->toBeFalse();

    // 7. Filter index berdasarkan code_system_id & search q
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.code_systems.index', [
            'code_system_id' => $system->id,
            'status' => 'inactive',
            'q' => 'Hypertension',
        ]))
        ->assertOk()
        ->assertSee('ICD-10-TEST')
        ->assertSee('Essential Hypertension');
});

it('forbids non-admin roles from accessing code systems and terminology management', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-TERM-RBAC-'.strtoupper($roleCode),
        'name' => 'RS Term RBAC '.$roleCode,
        'subdomain' => 'termrbac'.$roleCode,
        'is_active' => true,
    ]);
    $user = createTerminologyTestUser($tenant, $roleCode, 'term.'.$roleCode);

    $this->actingAs($user)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.code_systems.index'))
        ->assertForbidden();
})->with(['dokter', 'perawat', 'admission', 'apoteker', 'kasir']);

it('shares global code systems and terminology concepts consistently across tenants', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-TERM-A', 'name' => 'RS Term A', 'subdomain' => 'terma', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-TERM-B', 'name' => 'RS Term B', 'subdomain' => 'termb', 'is_active' => true]);

    $adminA = createTerminologyTestUser($tenantA, 'admin', 'admin.terma');
    $adminB = createTerminologyTestUser($tenantB, 'admin', 'admin.termb');

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.code_systems.store'), [
            'code' => 'LOINC-GLOBAL',
            'uri' => 'http://loinc.org/global-test',
            'name' => 'LOINC Global Reference',
        ])
        ->assertRedirect(route('admin.master.code_systems.index'));

    $system = CodeSystem::query()->where('code', 'LOINC-GLOBAL')->firstOrFail();

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.terminology_concepts.store'), [
            'code_system_id' => $system->id,
            'code' => '8867-4',
            'display' => 'Heart rate',
        ])
        ->assertRedirect();

    // Admin Tenant B juga dapat mengakses referensi terminologi global tersebut
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.code_systems.index', ['code_system_id' => $system->id]))
        ->assertOk()
        ->assertSee('LOINC-GLOBAL')
        ->assertSee('8867-4')
        ->assertSee('Heart rate');
});
