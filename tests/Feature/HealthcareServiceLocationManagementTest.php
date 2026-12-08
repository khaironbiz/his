<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\DTOs\SaveLocationDto;
use App\Modules\Master\Domain\DTOs\SaveOrganizationDto;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Domain\Enums\HealthcareServiceLocationRole;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\HealthcareServiceLocation;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Services\LocationService;
use App\Modules\Master\Services\OrganizationService;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function makeHslAdmin(Tenant $tenant, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $username): User {
        $role = Role::query()->firstOrCreate(['code' => 'admin'], ['name' => 'Admin', 'is_system' => true]);
        $user = User::query()->create([
            'name' => ucfirst($username),
            'email' => $username.'@'.$tenant->subdomain.'.local',
            'username' => $username,
            'pin_hash' => Hash::make('849201'),
            'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
        $user->roles()->attach($role->id, ['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id]);

        return $user->load('roles');
    });
}

it('manages granular healthcare_service_locations lifecycle, atomic primary switch, and FHIR location ordering', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-HSL-01',
        'name' => 'RS Layanan Lokasi',
        'subdomain' => 'hsl-01',
        'satusehat_org_id' => '10000101',
        'is_active' => true,
    ]);
    $admin = makeHslAdmin($tenant, 'admin.hsl1');

    [$org, $service, $roomA, $roomB] = TenantContext::run($tenant->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'INST-RJ',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Rawat Jalan',
            'fhir_id' => 'org-rj-01',
            'is_active' => true,
        ]);

        $service = HealthcareService::query()->create([
            'organization_id' => $org->id,
            'code' => 'POLI-ANA',
            'name' => 'Poliklinik Anak',
            'category' => FhirHealthcareServiceCategory::OUTPATIENT,
            'queue_prefix' => 'ANA',
            'bpjs_poli_code' => 'ANA',
            'is_active' => true,
        ]);

        $roomA = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'RO-ANA-1',
            'name' => 'Ruang Poli Anak 1',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-ro-ana-1',
        ]);

        $roomB = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'RO-ANA-2',
            'name' => 'Ruang Poli Anak 2',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-ro-ana-2',
        ]);

        return [$org, $service, $roomA, $roomB];
    });

    // 1. Attach first location -> automatically becomes primary
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.healthcare_services.locations.store', $service), [
            'location_id' => $roomA->id,
            'location_role' => HealthcareServiceLocationRole::CONSULTATION->value,
            'is_primary' => false,
            'is_active' => true,
            'sort_order' => 10,
            'notes' => 'Ruang utama anak',
        ])
        ->assertRedirect(route('admin.master.healthcare_services.show', ['healthcareService' => $service, 'tab' => 'locations']));

    // 2. Attach second location as non-primary
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.healthcare_services.locations.store', $service), [
            'location_id' => $roomB->id,
            'location_role' => HealthcareServiceLocationRole::TRIAGE->value,
            'is_primary' => false,
            'is_active' => true,
            'sort_order' => 20,
        ])
        ->assertRedirect();

    [$mapA, $mapB] = TenantContext::run($tenant->id, function () use ($service, $roomA, $roomB): array {
        $a = HealthcareServiceLocation::query()->where('healthcare_service_id', $service->id)->where('location_id', $roomA->id)->firstOrFail();
        $b = HealthcareServiceLocation::query()->where('healthcare_service_id', $service->id)->where('location_id', $roomB->id)->firstOrFail();

        return [$a, $b];
    });

    expect($mapA->is_primary)->toBeTrue()
        ->and($mapB->is_primary)->toBeFalse();

    // 3. Switch primary atomically to Room B -> Room A loses primary, FHIR location[0] becomes Room B
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.healthcare_services.locations.primary', [$service, $mapB]))
        ->assertRedirect();

    TenantContext::run($tenant->id, function () use ($service, $mapA, $mapB): void {
        expect($mapA->fresh()->is_primary)->toBeFalse()
            ->and($mapB->fresh()->is_primary)->toBeTrue()
            ->and(data_get($service->fresh()->fhir_payload, 'location.0.reference'))->toBe('Location/loc-ro-ana-2')
            ->and(data_get($service->fresh()->fhir_payload, 'location.1.reference'))->toBe('Location/loc-ro-ana-1');
    });

    // 4. Detach Room B -> Room A automatically promoted back to primary
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.healthcare_services.locations.destroy', [$service, $mapB]))
        ->assertRedirect();

    TenantContext::run($tenant->id, function () use ($service, $mapA): void {
        expect($mapA->fresh()->is_primary)->toBeTrue()
            ->and(data_get($service->fresh()->fhir_payload, 'location'))->toHaveCount(1)
            ->and(data_get($service->fresh()->fhir_payload, 'location.0.reference'))->toBe('Location/loc-ro-ana-1');
    });

    // 5. Detail page & Location reverse view render cleanly
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.healthcare_services.show', $service))
        ->assertOk()
        ->assertSee('Poliklinik Anak')
        ->assertSee('Ruang Poli Anak 1');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.locations.show', $roomA))
        ->assertOk()
        ->assertSee('Layanan Kesehatan di Lokasi Ini')
        ->assertSee('Poliklinik Anak');
});

it('blocks mapping Bed (bd) and inactive locations to HealthcareService', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-HSL-BED',
        'name' => 'RS Bed Guard',
        'subdomain' => 'hsl-bed',
        'is_active' => true,
    ]);
    $admin = makeHslAdmin($tenant, 'admin.hslbed');

    [$service, $bedLoc, $inactiveLoc] = TenantContext::run($tenant->id, function (): array {
        $service = HealthcareService::query()->create([
            'code' => 'RI-DAHLIA',
            'name' => 'Rawat Inap Dahlia',
            'category' => FhirHealthcareServiceCategory::INPATIENT,
            'is_active' => true,
        ]);

        $bedLoc = Location::query()->create([
            'code' => 'BED-01',
            'name' => 'Bed 01 Dahlia',
            'physical_type' => FhirLocationPhysicalType::BD,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $inactiveLoc = Location::query()->create([
            'code' => 'RO-OLD',
            'name' => 'Ruang Lama Nonaktif',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'inactive',
            'operational_status' => FhirLocationOperationalStatus::CLOSED,
            'status' => 'inactive',
        ]);

        return [$service, $bedLoc, $inactiveLoc];
    });

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.healthcare_services.locations.store', $service), [
            'location_id' => $bedLoc->id,
            'location_role' => HealthcareServiceLocationRole::WARD->value,
        ])
        ->assertSessionHasErrors('location_id');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.healthcare_services.locations.store', $service), [
            'location_id' => $inactiveLoc->id,
            'location_role' => HealthcareServiceLocationRole::WARD->value,
        ])
        ->assertSessionHasErrors('location_id');

    TenantContext::run($tenant->id, function () use ($service): void {
        expect(HealthcareServiceLocation::query()->where('healthcare_service_id', $service->id)->count())->toBe(0);
    });
});

it('guards against detaching location or deactivating service while active schedules exist', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-HSL-GRD',
        'name' => 'RS Schedule Guard',
        'subdomain' => 'hsl-grd',
        'is_active' => true,
    ]);
    $admin = makeHslAdmin($tenant, 'admin.hslgrd');

    [$service, $mapping] = TenantContext::run($tenant->id, function (): array {
        $service = HealthcareService::query()->create([
            'code' => 'POLI-JTG',
            'name' => 'Poliklinik Jantung',
            'category' => FhirHealthcareServiceCategory::OUTPATIENT,
            'is_active' => true,
        ]);

        $room = Location::query()->create([
            'code' => 'RO-JTG-1',
            'name' => 'Ruang Poli Jantung 1',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $mapping = HealthcareServiceLocation::query()->create([
            'healthcare_service_id' => $service->id,
            'location_id' => $room->id,
            'location_role' => HealthcareServiceLocationRole::CONSULTATION,
            'is_primary' => true,
            'is_active' => true,
        ]);

        $profession = Profession::query()->create([
            'code' => 'DOKTER-SP',
            'name' => 'Dokter Spesialis',
            'is_clinical' => true,
            'is_active' => true,
        ]);

        $practitioner = Practitioner::query()->create([
            'profession_id' => $profession->id,
            'full_name' => 'dr. Budi Sp.JP',
            'is_active' => true,
        ]);

        $pr = PractitionerRole::query()->create([
            'practitioner_id' => $practitioner->id,
            'healthcare_service_id' => $service->id,
            'is_active' => true,
        ]);

        Schedule::query()->create([
            'practitioner_role_id' => $pr->id,
            'location_id' => $room->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'quota' => 20,
            'is_active' => true,
        ]);

        return [$service, $mapping];
    });

    // Cannot detach location used by active schedule
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.healthcare_services.locations.destroy', [$service, $mapping]))
        ->assertSessionHasErrors('location_id');

    // Cannot toggle location inactive while active schedule exists
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.healthcare_services.locations.toggle', [$service, $mapping]))
        ->assertSessionHasErrors('location_id');

    // Cannot deactivate service while active schedule exists
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.healthcare_services.toggle', $service))
        ->assertSessionHasErrors('is_active');
});

it('updates multi-shift operating hours, notAvailable, and auto-resyncs FHIR when Location or Organization changes', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-HSL-SYNC',
        'name' => 'RS Sync FHIR',
        'subdomain' => 'hsl-sync',
        'is_active' => true,
    ]);
    $admin = makeHslAdmin($tenant, 'admin.hslsync');

    [$org, $room, $service] = TenantContext::run($tenant->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'INST-RJ',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Rawat Jalan Awal',
            'fhir_id' => 'org-rj-sync',
            'is_active' => true,
        ]);

        $room = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'RO-SYNC-1',
            'name' => 'Ruang Poli Awal',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-sync-01',
        ]);

        $service = HealthcareService::query()->create([
            'organization_id' => $org->id,
            'code' => 'POLI-UMUM',
            'name' => 'Poliklinik Umum',
            'category' => FhirHealthcareServiceCategory::OUTPATIENT,
            'bpjs_poli_code' => 'UMU',
            'is_active' => true,
        ]);

        HealthcareServiceLocation::query()->create([
            'healthcare_service_id' => $service->id,
            'location_id' => $room->id,
            'location_role' => HealthcareServiceLocationRole::PRIMARY_SERVICE,
            'is_primary' => true,
            'is_active' => true,
        ]);

        return [$org, $room, $service];
    });

    // 1. Update multi-shift operating hours & notAvailable
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.healthcare_services.hours.update', $service), [
            'available_times' => [
                [
                    'daysOfWeek' => ['mon', 'tue', 'wed', 'thu', 'fri'],
                    'allDay' => false,
                    'availableStartTime' => '08:00',
                    'availableEndTime' => '14:00',
                ],
                [
                    'daysOfWeek' => ['mon', 'tue', 'wed', 'thu', 'fri'],
                    'allDay' => false,
                    'availableStartTime' => '16:00',
                    'availableEndTime' => '20:00',
                ],
            ],
            'not_available' => [
                [
                    'description' => 'Renovasi ruang poli',
                    'start' => '2026-12-24',
                    'end' => '2026-12-26',
                ],
            ],
            'availability_exceptions' => 'Tutup pada hari libur nasional',
        ])
        ->assertRedirect(route('admin.master.healthcare_services.show', ['healthcareService' => $service, 'tab' => 'hours']));

    TenantContext::run($tenant->id, function () use ($service, $room, $org, $admin): void {
        $fresh = $service->fresh();
        expect(data_get($fresh->fhir_payload, 'availableTime'))->toHaveCount(2)
            ->and(data_get($fresh->fhir_payload, 'availableTime.1.availableStartTime'))->toBe('16:00:00')
            ->and(data_get($fresh->fhir_payload, 'notAvailable.0.description'))->toBe('Renovasi ruang poli')
            ->and(data_get($fresh->fhir_payload, 'availabilityExceptions'))->toBe('Tutup pada hari libur nasional')
            ->and(data_get($fresh->fhir_payload, 'identifier.1.value'))->toBe('UMU');

        // 2. Rename Location -> HealthcareService fhir_payload automatically updates!
        app(LocationService::class)->update($room, new SaveLocationDto(
            code: $room->code,
            name: 'Ruang Poli Baru Gedung B',
            physicalType: FhirLocationPhysicalType::RO,
            organizationId: $org->id,
            fhirId: 'loc-sync-01',
        ), $admin->id);

        expect(data_get($service->fresh()->fhir_payload, 'location.0.display'))->toBe('Ruang Poli Baru Gedung B');

        // 3. Rename Organization -> HealthcareService fhir_payload automatically updates!
        app(OrganizationService::class)->update($org, new SaveOrganizationDto(
            code: $org->code,
            name: 'Instalasi Rawat Jalan Terpadu',
            type: FhirOrganizationType::DEPT,
            fhirId: 'org-rj-sync',
        ), $admin->id);

        expect(data_get($service->fresh()->fhir_payload, 'providedBy.display'))->toBe('Instalasi Rawat Jalan Terpadu');
    });
});

it('enforces multi-tenant RLS isolation on HealthcareService detail and location mapping endpoints', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-HSL-A', 'name' => 'RS A', 'subdomain' => 'hsl-a', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-HSL-B', 'name' => 'RS B', 'subdomain' => 'hsl-b', 'is_active' => true]);

    $adminB = makeHslAdmin($tenantB, 'admin.hslb');

    [$svcA, $locA, $mapA] = TenantContext::run($tenantA->id, function (): array {
        $svc = HealthcareService::query()->create([
            'code' => 'POLI-RAHASIA',
            'name' => 'Poliklinik Tenant A',
            'category' => FhirHealthcareServiceCategory::OUTPATIENT,
            'is_active' => true,
        ]);
        $loc = Location::query()->create([
            'code' => 'RO-A-1',
            'name' => 'Ruang Tenant A',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);
        $map = HealthcareServiceLocation::query()->create([
            'healthcare_service_id' => $svc->id,
            'location_id' => $loc->id,
            'location_role' => HealthcareServiceLocationRole::PRIMARY_SERVICE,
            'is_primary' => true,
            'is_active' => true,
        ]);

        return [$svc, $loc, $map];
    });

    $svcB = TenantContext::run($tenantB->id, fn () => HealthcareService::query()->create([
        'code' => 'POLI-B',
        'name' => 'Poliklinik Tenant B',
        'category' => FhirHealthcareServiceCategory::OUTPATIENT,
        'is_active' => true,
    ]));

    // Tenant B cannot view Tenant A's service detail
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.healthcare_services.show', $svcA))
        ->assertNotFound();

    // Tenant B cannot detach Tenant A's location mapping
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->delete(route('admin.master.healthcare_services.locations.destroy', [$svcA, $mapA]))
        ->assertNotFound();

    // Tenant B cannot attach Tenant A's location to Tenant B's service
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.healthcare_services.locations.store', $svcB), [
            'location_id' => $locA->id,
            'location_role' => HealthcareServiceLocationRole::CONSULTATION->value,
        ])
        ->assertSessionHasErrors('location_id');
});
