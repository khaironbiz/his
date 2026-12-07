<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function createHealthcareServiceActor(Tenant $tenant, string $roleCode, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCode, $username): User {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode), 'is_system' => true]);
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

it('allows IAM admin to create, update, toggle, and export HL7 FHIR R4 / SATUSEHAT HealthcareService', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-FHIR-SVC',
        'name' => 'RS Umum Layanan FHIR',
        'subdomain' => 'fhir-svc',
        'satusehat_org_id' => '10000099',
        'is_active' => true,
    ]);
    $admin = createHealthcareServiceActor($tenant, 'admin', 'admin.svc');

    [$org, $locA, $locB] = TenantContext::run($tenant->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'INST-RJ',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Rawat Jalan',
            'fhir_id' => 'org-inst-rj-01',
            'is_active' => true,
        ]);

        $locA = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'POLI-INT-R1',
            'name' => 'Ruang Poli Penyakit Dalam 1',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-poli-int-01',
        ]);

        $locB = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'POLI-INT-R2',
            'name' => 'Ruang Poli Penyakit Dalam 2',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-poli-int-02',
        ]);

        return [$org, $locA, $locB];
    });

    // 1. Create HealthcareService linked to Organization & 2 Locations
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.healthcare_services.store'), [
            'organization_id' => $org->id,
            'code' => 'POLI-INT',
            'name' => 'Poliklinik Penyakit Dalam',
            'category' => 'outpatient',
            'fhir_id' => 'hs-poli-int-01',
            'service_type_code' => '394',
            'phone' => '021-5550101',
            'email' => 'poli.dalam@rs-fhir.local',
            'comment' => 'Layanan konsultasi spesialis penyakit dalam',
            'extra_details' => 'Membawa surat rujukan FKTP untuk peserta BPJS',
            'appointment_required' => true,
            'location_ids' => [$locA->id, $locB->id],
            'available_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            'available_all_day' => false,
            'available_start_time' => '08:00',
            'available_end_time' => '15:00',
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.master.healthcare_services.index'));

    $service = TenantContext::run($tenant->id, fn () => HealthcareService::query()->with('locations')->where('code', 'POLI-INT')->firstOrFail());

    expect($service->organization_id)->toBe($org->id)
        ->and($service->locations)->toHaveCount(2)
        ->and($service->service_type_display)->toBe('Internal Medicine')
        ->and($service->specialty_code)->toBe('419192003')
        ->and($service->specialty_display)->toBe('Internal medicine')
        ->and(data_get($service->fhir_payload, 'resourceType'))->toBe('HealthcareService')
        ->and(data_get($service->fhir_payload, 'id'))->toBe('hs-poli-int-01')
        ->and(data_get($service->fhir_payload, 'identifier.0.system'))->toBe('http://sys-ids.kemkes.go.id/healthcare-service/10000099')
        ->and(data_get($service->fhir_payload, 'providedBy.reference'))->toBe('Organization/org-inst-rj-01')
        ->and(data_get($service->fhir_payload, 'category.0.coding.0.code'))->toBe('17')
        ->and(data_get($service->fhir_payload, 'type.0.coding.0.code'))->toBe('394')
        ->and(data_get($service->fhir_payload, 'specialty.0.coding.0.system'))->toBe('http://snomed.info/sct')
        ->and(data_get($service->fhir_payload, 'specialty.0.coding.0.code'))->toBe('419192003')
        ->and(data_get($service->fhir_payload, 'location'))->toHaveCount(2)
        ->and(data_get($service->fhir_payload, 'location.0.reference'))->toBe('Location/loc-poli-int-01')
        ->and(data_get($service->fhir_payload, 'appointmentRequired'))->toBeTrue()
        ->and(data_get($service->fhir_payload, 'availableTime.0.availableStartTime'))->toBe('08:00:00')
        ->and(data_get($service->fhir_payload, 'availableTime.0.availableEndTime'))->toBe('15:00:00');

    // 2. Verify FHIR JSON endpoint returns application/fhir+json
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.healthcare_services.fhir', $service))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/fhir+json')
        ->assertJsonPath('resourceType', 'HealthcareService')
        ->assertJsonPath('name', 'Poliklinik Penyakit Dalam')
        ->assertJsonPath('providedBy.reference', 'Organization/org-inst-rj-01');

    // 3. Update HealthcareService & resync locations to only 1 location + 24h allDay
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.healthcare_services.update', $service), [
            'organization_id' => $org->id,
            'code' => 'POLI-INT',
            'name' => 'Poliklinik Penyakit Dalam Terpadu',
            'category' => 'outpatient',
            'fhir_id' => 'hs-poli-int-01',
            'service_type_code' => '394',
            'appointment_required' => false,
            'location_ids' => [$locA->id],
            'available_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'available_all_day' => true,
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.master.healthcare_services.index'));

    TenantContext::run($tenant->id, function () use ($service): void {
        $fresh = $service->fresh(['locations']);
        expect($fresh->name)->toBe('Poliklinik Penyakit Dalam Terpadu')
            ->and($fresh->locations)->toHaveCount(1)
            ->and(data_get($fresh->fhir_payload, 'name'))->toBe('Poliklinik Penyakit Dalam Terpadu')
            ->and(data_get($fresh->fhir_payload, 'location'))->toHaveCount(1)
            ->and(data_get($fresh->fhir_payload, 'availableTime.0.allDay'))->toBeTrue()
            ->and(data_get($fresh->fhir_payload, 'availableTime.0.availableStartTime'))->toBeNull();
    });

    // 4. Toggle active -> inactive updates both DB and FHIR payload
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.healthcare_services.toggle', $service))
        ->assertRedirect(route('admin.master.healthcare_services.index'));

    TenantContext::run($tenant->id, function () use ($service): void {
        $fresh = $service->fresh();
        expect($fresh->is_active)->toBeFalse()
            ->and(data_get($fresh->fhir_payload, 'active'))->toBeFalse();
    });

    // 5. Index view with filter & search
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.healthcare_services.index', ['category' => 'outpatient', 'q' => 'Terpadu']))
        ->assertOk()
        ->assertSee('Poliklinik Penyakit Dalam Terpadu')
        ->assertSee('POLI-INT');
});

it('forbids non-admin roles from accessing FHIR HealthcareService management', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-NOSVC-'.strtoupper($roleCode),
        'name' => 'RS NoSvc',
        'subdomain' => 'nosvc-'.$roleCode,
        'is_active' => true,
    ]);
    $actor = createHealthcareServiceActor($tenant, $roleCode, 'u.svc.'.$roleCode);

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.healthcare_services.index'))
        ->assertForbidden();
})->with(['dokter', 'perawat', 'admission', 'apoteker', 'kasir']);

it('enforces multi-tenant isolation on HealthcareService and prevents cross-tenant organization or location linking', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-SVC-A',
        'name' => 'RS Alpha',
        'subdomain' => 'svc-alpha',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-SVC-B',
        'name' => 'RS Beta',
        'subdomain' => 'svc-beta',
        'is_active' => true,
    ]);

    $adminA = createHealthcareServiceActor($tenantA, 'admin', 'admin.svca');
    $adminB = createHealthcareServiceActor($tenantB, 'admin', 'admin.svcb');

    [$orgA, $locA, $svcA] = TenantContext::run($tenantA->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'ORG-A',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Alpha',
            'is_active' => true,
        ]);
        $loc = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'LOC-A',
            'name' => 'Ruang Alpha',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);
        $svc = HealthcareService::query()->create([
            'organization_id' => $org->id,
            'code' => 'IGD-ALPHA',
            'name' => 'IGD RS Alpha',
            'category' => 'emergency',
            'is_active' => true,
        ]);

        return [$org, $loc, $svc];
    });

    // Tenant B cannot see Tenant A's HealthcareService on index
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.healthcare_services.index'))
        ->assertOk()
        ->assertDontSee('IGD RS Alpha');

    // Tenant B cannot fetch Tenant A's FHIR JSON (404 via tenant scope)
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.healthcare_services.fhir', $svcA))
        ->assertNotFound();

    // Tenant B cannot link Tenant A's organization_id or location_ids
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.healthcare_services.store'), [
            'organization_id' => $orgA->id,
            'code' => 'POLI-B',
            'name' => 'Poli Beta',
            'category' => 'outpatient',
            'location_ids' => [$locA->id],
        ])
        ->assertSessionHasErrors(['organization_id', 'location_ids.0']);

    // Tenant A still sees its own service intact
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.healthcare_services.index'))
        ->assertOk()
        ->assertSee('IGD RS Alpha');
});
