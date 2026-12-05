<?php

declare(strict_types=1);

use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;

it('allows IAM admin to create parent and child organizations compliant with HL7 FHIR R4 Organization', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-FHIR-ORG',
        'name' => 'RS Umum FHIR',
        'subdomain' => 'fhir-org',
        'satusehat_org_id' => '10000004',
        'is_active' => true,
    ]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.org');

    // 1. Create Parent Organization (Healthcare Provider / Root Department)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.organizations.store'), [
            'code' => 'DIR-MEDIS',
            'type_code' => 'dept',
            'name' => 'Direktorat Pelayanan Medis',
            'alias' => 'Yanmed',
            'fhir_id' => 'org-dir-medis-01',
            'phone' => '021-5551234',
            'email' => 'yanmed@rs-fhir.local',
            'address_line' => 'Gedung Utama Lt. 2',
            'province_code' => '31',
            'city_code' => '3171',
            'district_code' => '317101',
            'village_code' => '3171011001',
            'postal_code' => '10110',
        ])
        ->assertRedirect(route('admin.master.organizations.index'));

    $parent = TenantContext::run($tenant->id, fn () => Organization::query()->where('code', 'DIR-MEDIS')->firstOrFail());

    expect(data_get($parent->fhir_payload, 'resourceType'))->toBe('Organization')
        ->and(data_get($parent->fhir_payload, 'type.0.coding.0.code'))->toBe('dept')
        ->and(data_get($parent->fhir_payload, 'partOf.reference'))->toBe('Organization/10000004')
        ->and(data_get($parent->fhir_payload, 'address.0.extension.0.url'))->toBe('https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode');

    // 2. Create Child Organization referencing Parent (`partOf`)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.organizations.store'), [
            'parent_id' => $parent->id,
            'code' => 'IGD-01',
            'type_code' => 'dept',
            'name' => 'Instalasi Gawat Darurat',
            'alias' => 'IGD',
        ])
        ->assertRedirect(route('admin.master.organizations.index'));

    $child = TenantContext::run($tenant->id, fn () => Organization::query()->where('code', 'IGD-01')->firstOrFail());

    expect($child->parent_id)->toBe($parent->id)
        ->and(data_get($child->fhir_payload, 'partOf.reference'))->toBe('Organization/org-dir-medis-01');

    // 3. Verify FHIR JSON endpoint
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.organizations.fhir', $child))
        ->assertOk()
        ->assertJsonPath('resourceType', 'Organization')
        ->assertJsonPath('name', 'Instalasi Gawat Darurat')
        ->assertJsonPath('partOf.reference', 'Organization/org-dir-medis-01');

    // 4. Update Organization & verify FHIR payload regeneration + circular parent guard
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.organizations.update', $child), [
            'parent_id' => $parent->id,
            'code' => 'IGD-01',
            'type_code' => 'dept',
            'name' => 'Instalasi Gawat Darurat 24 Jam',
            'alias' => 'IGD-24J',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.master.organizations.index'));

    TenantContext::run($tenant->id, function () use ($child): void {
        $fresh = $child->fresh();
        expect($fresh->name)->toBe('Instalasi Gawat Darurat 24 Jam')
            ->and(data_get($fresh->fhir_payload, 'name'))->toBe('Instalasi Gawat Darurat 24 Jam');
    });

    // Circular parent (pointing parent to its own child) MUST be rejected
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.organizations.update', $parent), [
            'parent_id' => $child->id,
            'code' => 'DIR-MEDIS',
            'type_code' => 'dept',
            'name' => 'Direktorat Pelayanan Medis',
        ])
        ->assertSessionHasErrors('parent_id');

    // 5. Create Grandchild Organization & verify Detail button on index + show detail page with children & nested sub-units
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.organizations.store'), [
            'parent_id' => $child->id,
            'code' => 'IGD-TRIASE',
            'type_code' => 'team',
            'name' => 'Tim Triase IGD',
        ])
        ->assertRedirect(route('admin.master.organizations.index'));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.organizations.index'))
        ->assertOk()
        ->assertSee('Detail')
        ->assertSee(route('admin.master.organizations.show', $parent));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.organizations.show', $parent))
        ->assertOk()
        ->assertSee('Direktorat Pelayanan Medis')
        ->assertSee('DIR-MEDIS')
        ->assertSee('Instalasi Gawat Darurat 24 Jam')
        ->assertSee('IGD-01')
        ->assertSee('Tim Triase IGD')
        ->assertSee('IGD-TRIASE')
        ->assertSee(route('admin.master.organizations.update', $parent))
        ->assertSee(route('admin.master.organizations.update', $child));

    // Updating child from detail page redirects back to parent detail page when return_to is provided
    $detailPath = route('admin.master.organizations.show', $parent, false);
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.organizations.update', $child), [
            'return_to' => $detailPath,
            'parent_id' => $parent->id,
            'code' => 'IGD-01',
            'type_code' => 'dept',
            'name' => 'IGD Terpadu 24 Jam',
            'is_active' => true,
        ])
        ->assertRedirect($detailPath);
});

it('forbids non-admin roles from creating or viewing FHIR organizations', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-NOORG-'.strtoupper($roleCode),
        'name' => 'RS NoOrg',
        'subdomain' => 'noorg-'.$roleCode,
        'is_active' => true,
    ]);
    $actor = setupClinicalActor($tenant, $roleCode, 'u.'.$roleCode);

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.organizations.index'))
        ->assertForbidden();

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.organizations.store'), [
            'code' => 'UNIT-X',
            'type_code' => 'dept',
            'name' => 'Unit Tidak Sah',
        ])
        ->assertForbidden();
})->with(['admission', 'dokter', 'perawat', 'apoteker', 'kasir']);
