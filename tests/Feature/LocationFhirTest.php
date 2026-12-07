<?php

declare(strict_types=1);

use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;

it('allows admin to manage full HL7 FHIR Location hierarchy (Building -> Level -> Ward -> Room -> Bed) and update bed operational status', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-LOC', 'name' => 'RS Lokasi FHIR', 'subdomain' => 'loc', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.loc');

    $org = TenantContext::run($tenant->id, fn (): Organization => Organization::query()->create([
        'code' => 'RI-01',
        'type_code' => 'dept',
        'name' => 'Instalasi Rawat Inap',
        'fhir_id' => 'org-ri-01',
        'is_active' => true,
    ]));

    // 1. Gedung (bu) with GPS coordinates
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'organization_id' => $org->id,
            'code' => 'GD-A',
            'name' => 'Gedung Utama A',
            'physical_type' => 'bu',
            'longitude' => 106.827153,
            'latitude' => -6.175110,
            'fhir_id' => 'loc-gd-a',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    $building = TenantContext::run($tenant->id, fn () => Location::query()->where('code', 'GD-A')->firstOrFail());

    // 2. Lantai (lvl) -> partOf Gedung
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'parent_id' => $building->id,
            'code' => 'GD-A-L2',
            'name' => 'Lantai 2',
            'physical_type' => 'lvl',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    $level = TenantContext::run($tenant->id, fn () => Location::query()->where('code', 'GD-A-L2')->firstOrFail());

    // 3. Ward (wa) -> partOf Lantai
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'parent_id' => $level->id,
            'code' => 'WD-MELATI',
            'name' => 'Bangsal Melati',
            'physical_type' => 'wa',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    $ward = TenantContext::run($tenant->id, fn () => Location::query()->where('code', 'WD-MELATI')->firstOrFail());

    // 4. Kamar (ro) -> partOf Ward
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'parent_id' => $ward->id,
            'code' => 'KM-201',
            'name' => 'Kamar 201 VIP',
            'physical_type' => 'ro',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    $room = TenantContext::run($tenant->id, fn () => Location::query()->where('code', 'KM-201')->firstOrFail());

    // 5. Bed (bd) -> partOf Kamar (automatically inherits managingOrganization!)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'parent_id' => $room->id,
            'code' => 'KM-201-BD1',
            'name' => 'Bed 01 Kamar 201',
            'physical_type' => 'bd',
            'operational_status' => 'U',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    $bed = TenantContext::run($tenant->id, fn () => Location::query()->where('code', 'KM-201-BD1')->firstOrFail());

    expect($bed->organization_id)->toBe($org->id)
        ->and($bed->parent_id)->toBe($room->id)
        ->and(data_get($bed->fhir_payload, 'resourceType'))->toBe('Location')
        ->and(data_get($bed->fhir_payload, 'physicalType.coding.0.code'))->toBe('bd')
        ->and(data_get($bed->fhir_payload, 'managingOrganization.reference'))->toBe('Organization/org-ri-01')
        ->and(data_get($bed->fhir_payload, 'partOf.reference'))->toBe('Location/'.$room->id)
        ->and(data_get($building->fhir_payload, 'position.latitude'))->toBe(-6.17511);

    // 6. Update Bed operational status U -> O (Occupied) -> H (Housekeeping)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.locations.update-status', $bed), [
            'operational_status' => 'H',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    TenantContext::run($tenant->id, function () use ($bed): void {
        $fresh = $bed->fresh();
        expect($fresh->status)->toBe('cleaning')
            ->and(data_get($fresh->fhir_payload, 'operationalStatus.code'))->toBe('H');
    });

    // 7. Verify FHIR JSON endpoint
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.locations.fhir', $bed))
        ->assertOk()
        ->assertJsonPath('resourceType', 'Location')
        ->assertJsonPath('operationalStatus.code', 'H');

    // 8. Admin updates Location details & rejects circular parent
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $bed), [
            'parent_id' => $room->id,
            'organization_id' => $org->id,
            'code' => 'KM-201-BD1',
            'name' => 'Bed 01 VIP Monitor',
            'physical_type' => 'bd',
            'operational_status' => 'U',
            'fhir_status' => 'active',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    TenantContext::run($tenant->id, function () use ($bed): void {
        $fresh = $bed->fresh();
        expect($fresh->name)->toBe('Bed 01 VIP Monitor')
            ->and($fresh->status)->toBe('available')
            ->and(data_get($fresh->fhir_payload, 'name'))->toBe('Bed 01 VIP Monitor');
    });

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $building), [
            'parent_id' => $bed->id,
            'code' => 'GD-A',
            'name' => 'Gedung Utama A',
            'physical_type' => 'bu',
        ])
        ->assertSessionHasErrors('parent_id');
});

it('shows location detail with child locations and supports editing, creating child, and updating status from detail page', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-LOC-DTL', 'name' => 'RS Detail Lokasi', 'subdomain' => 'loc-dtl', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.loc.dtl');

    $org = TenantContext::run($tenant->id, fn (): Organization => Organization::query()->create([
        'code' => 'RI-DTL',
        'type_code' => 'dept',
        'name' => 'Instalasi Rawat Inap',
        'is_active' => true,
    ]));

    $building = TenantContext::run($tenant->id, fn (): Location => Location::query()->create([
        'organization_id' => $org->id,
        'code' => 'GD-UTAMA',
        'name' => 'Gedung Utama',
        'physical_type' => 'bu',
        'operational_status' => 'U',
        'status' => 'available',
        'fhir_status' => 'active',
        'mode' => 'instance',
    ]));

    $level = TenantContext::run($tenant->id, fn (): Location => Location::query()->create([
        'parent_id' => $building->id,
        'organization_id' => $org->id,
        'code' => 'GD-L1',
        'name' => 'Lantai 1',
        'physical_type' => 'lvl',
        'operational_status' => 'U',
        'status' => 'available',
        'fhir_status' => 'active',
        'mode' => 'instance',
    ]));

    $ward = TenantContext::run($tenant->id, fn (): Location => Location::query()->create([
        'parent_id' => $level->id,
        'organization_id' => $org->id,
        'code' => 'WD-MAWAR',
        'name' => 'Bangsal Mawar',
        'physical_type' => 'wa',
        'operational_status' => 'U',
        'status' => 'available',
        'fhir_status' => 'active',
        'mode' => 'instance',
    ]));

    // 1. Index shows Detail link for building
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.locations.index'))
        ->assertOk()
        ->assertSee(route('admin.master.locations.show', $building))
        ->assertSee('Detail');

    // 2. Detail page displays building, child level, and nested grandchild ward
    $detailPath = route('admin.master.locations.show', $building, false);
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.locations.show', $building))
        ->assertOk()
        ->assertSee('Gedung Utama')
        ->assertSee('GD-UTAMA')
        ->assertSee('Lantai 1')
        ->assertSee('GD-L1')
        ->assertSee('Bangsal Mawar')
        ->assertSee('Edit');

    // 3. Edit location directly from detail page and return to detail page
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $building), [
            'return_to' => $detailPath,
            'organization_id' => $org->id,
            'code' => 'GD-UTAMA',
            'name' => 'Gedung Utama Terpadu',
            'physical_type' => 'bu',
            'operational_status' => 'U',
            'fhir_status' => 'active',
            'description' => 'Gedung perawatan utama',
        ])
        ->assertRedirect($detailPath);

    TenantContext::run($tenant->id, function () use ($building): void {
        $fresh = $building->fresh();
        expect($fresh->name)->toBe('Gedung Utama Terpadu')
            ->and($fresh->description)->toBe('Gedung perawatan utama');
    });

    // 4. Create a new child location from detail page and return to detail page
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'return_to' => $detailPath,
            'parent_id' => $building->id,
            'code' => 'GD-L2',
            'name' => 'Lantai 2',
            'physical_type' => 'lvl',
        ])
        ->assertRedirect($detailPath);

    $level2 = TenantContext::run($tenant->id, fn () => Location::query()->where('code', 'GD-L2')->firstOrFail());
    expect($level2->parent_id)->toBe($building->id)
        ->and($level2->organization_id)->toBe($org->id);

    // 5. Update operational status of child from detail page and return to detail page
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.locations.update-status', $level2), [
            'return_to' => $detailPath,
            'operational_status' => 'H',
        ])
        ->assertRedirect($detailPath);

    TenantContext::run($tenant->id, function () use ($level2): void {
        expect($level2->fresh()->status)->toBe('cleaning');
    });

    // 6. Multi-tenant RLS isolation: Tenant B admin cannot view Tenant A location detail
    $tenantB = Tenant::query()->create(['code' => 'RS-LOC-B', 'name' => 'RS Lain', 'subdomain' => 'loc-b', 'is_active' => true]);
    $adminB = setupClinicalActor($tenantB, 'admin', 'admin.loc.b');

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.locations.show', $building))
        ->assertNotFound();
});

it('forbids non-admin roles from managing FHIR locations', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-NOLOC-'.strtoupper($roleCode),
        'name' => 'RS NoLoc',
        'subdomain' => 'noloc-'.$roleCode,
        'is_active' => true,
    ]);
    $actor = setupClinicalActor($tenant, $roleCode, 'u.loc.'.$roleCode);

    $location = TenantContext::run($tenant->id, fn (): Location => Location::query()->create([
        'code' => 'GD-FORB',
        'name' => 'Gedung Terbatas',
        'physical_type' => 'bu',
        'operational_status' => 'U',
        'status' => 'available',
        'fhir_status' => 'active',
        'mode' => 'instance',
    ]));

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.locations.index'))
        ->assertForbidden();

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.locations.show', $location))
        ->assertForbidden();

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'code' => 'GD-X',
            'name' => 'Gedung Tidak Sah',
            'physical_type' => 'bu',
        ])
        ->assertForbidden();
})->with(['admission', 'dokter', 'perawat', 'apoteker', 'kasir']);
