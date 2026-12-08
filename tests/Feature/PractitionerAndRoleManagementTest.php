<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\DTOs\SaveOrganizationDto;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Modules\Master\Domain\Enums\PractitionerCredentialStatus;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Services\OrganizationService;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function makePractitionerTestUser(Tenant $tenant, string $username, string $roleCode = 'admin'): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $username, $roleCode): User {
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

it('manages practitioner CRUD, encrypted NIK deduplication, STR lifetime, credential status, and IAM 0..1 linking', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PRAC-01',
        'name' => 'RS Praktisi Satu',
        'subdomain' => 'prac-01',
        'satusehat_org_id' => '10009901',
        'is_active' => true,
    ]);
    $admin = makePractitionerTestUser($tenant, 'admin.prac1', 'admin');
    $doctorUser = makePractitionerTestUser($tenant, 'dr.budi', 'dokter');

    $profession = TenantContext::run($tenant->id, fn (): Profession => Profession::query()->create([
        'code' => 'DOK-SP',
        'name' => 'Dokter Spesialis',
        'is_clinical' => true,
        'is_active' => true,
    ]));

    $headers = ['X-Tenant-Code' => $tenant->code];

    // 1. Create practitioner with lifetime STR, encrypted NIK, IHS, BPJS, and IAM link
    $response = $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.store'), [
            'profession_id' => $profession->id,
            'user_id' => $doctorUser->id,
            'prefix_title' => 'dr.',
            'full_name' => 'Budi Santoso',
            'suffix_title' => 'Sp.PD',
            'nik' => '3201123456780004',
            'gender' => 'male',
            'str_number' => 'STR-2026-0001',
            'str_is_lifetime' => '1',
            'str_valid_until' => '2030-01-01', // should be nulled automatically because lifetime=true
            'sip_number' => 'SIP-2026-0001',
            'sip_valid_until' => now()->addYear()->format('Y-m-d'),
            'ihs_practitioner_id' => 'N10000001',
            'bpjs_dpjp_code' => 'DPJP-101',
            'specialty' => 'Penyakit Dalam',
            'employment_type' => 'permanent',
        ]);

    $response->assertRedirect();

    $practitioner = TenantContext::run($tenant->id, fn (): ?Practitioner => Practitioner::query()->where('ihs_practitioner_id', 'N10000001')->first());
    expect($practitioner)->not->toBeNull();
    expect($practitioner->formattedName())->toBe('dr. Budi Santoso, Sp.PD');
    expect($practitioner->str_is_lifetime)->toBeTrue();
    expect($practitioner->str_valid_until)->toBeNull();
    expect($practitioner->maskedNik())->toBe('3201••••••••0004');
    expect($practitioner->credentialStatus())->toBe(PractitionerCredentialStatus::VALID);
    expect($practitioner->user_id)->toBe($doctorUser->id);

    // 2. Duplicate NIK, duplicate IHS, and duplicate IAM user link must be rejected
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.store'), [
            'profession_id' => $profession->id,
            'user_id' => $doctorUser->id,
            'full_name' => 'Dokter Duplikat',
            'nik' => '3201123456780004',
        ])
        ->assertSessionHasErrors('user_id');

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.store'), [
            'profession_id' => $profession->id,
            'full_name' => 'Dokter NIK Sama',
            'nik' => '3201123456780004',
            'ihs_practitioner_id' => 'N10000001',
            'bpjs_dpjp_code' => 'DPJP-101',
        ])
        ->assertSessionHasErrors(['nik', 'ihs_practitioner_id', 'bpjs_dpjp_code']);

    // 3. Index & Detail pages render cleanly and FHIR JSON masks NIK
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->get(route('admin.master.practitioners.index'))
        ->assertOk()
        ->assertSee('dr. Budi Santoso, Sp.PD');

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->get(route('admin.master.practitioners.show', $practitioner))
        ->assertOk()
        ->assertSee('3201••••••••0004')
        ->assertDontSee('3201123456780004');

    $fhirResp = $this->actingAs($admin)
        ->withHeaders($headers)
        ->get(route('admin.master.practitioners.fhir', $practitioner));

    $fhirResp->assertOk();
    expect($fhirResp->headers->get('Content-Type'))->toContain('application/fhir+json');
    expect($fhirResp->json('resourceType'))->toBe('Practitioner');
    expect($fhirResp->json('name.0.text'))->toBe('dr. Budi Santoso, Sp.PD');
    expect(json_encode($fhirResp->json(), JSON_UNESCAPED_UNICODE))->not->toContain('3201123456780004');
    expect(json_encode($fhirResp->json(), JSON_UNESCAPED_UNICODE))->toContain('3201••••••••0004');

    // 4. Unlink IAM user & update SIP to expired -> credentialStatus becomes EXPIRED
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->put(route('admin.master.practitioners.link-user', $practitioner), ['user_id' => null])
        ->assertRedirect();

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->put(route('admin.master.practitioners.update', $practitioner), [
            'profession_id' => $profession->id,
            'prefix_title' => 'dr.',
            'full_name' => 'Budi Santoso',
            'suffix_title' => 'Sp.PD',
            'str_number' => 'STR-2026-0001',
            'str_is_lifetime' => '1',
            'sip_number' => 'SIP-2026-0001',
            'sip_valid_until' => now()->subDay()->format('Y-m-d'),
            'ihs_practitioner_id' => 'N10000001',
            'bpjs_dpjp_code' => 'DPJP-101',
            'is_active' => '1',
        ])
        ->assertRedirect();

    TenantContext::run($tenant->id, function () use ($practitioner): void {
        $practitioner->refresh();
        expect($practitioner->user_id)->toBeNull();
        expect($practitioner->credentialStatus())->toBe(PractitionerCredentialStatus::EXPIRED);
    });
});

it('manages practitioner_roles atomic primary switch, schedule hard-guards, bed rejection, and anti-stale FHIR sync', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PRAC-02',
        'name' => 'RS Praktisi Dua',
        'subdomain' => 'prac-02',
        'satusehat_org_id' => '10009902',
        'is_active' => true,
    ]);
    $admin = makePractitionerTestUser($tenant, 'admin.prac2', 'admin');

    [$practitioner, $orgA, $serviceA, $serviceB, $roomA, $bedA] = TenantContext::run($tenant->id, function (): array {
        $prof = Profession::query()->create(['code' => 'DOK', 'name' => 'Dokter', 'is_clinical' => true, 'is_active' => true]);
        $practitioner = Practitioner::query()->create([
            'profession_id' => $prof->id,
            'full_name' => 'Siti Aminah',
            'prefix_title' => 'dr.',
            'is_active' => true,
        ]);
        $orgA = Organization::query()->create([
            'code' => 'INST-RJ',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Rawat Jalan',
            'is_active' => true,
        ]);
        $serviceA = HealthcareService::query()->create([
            'organization_id' => $orgA->id,
            'code' => 'POLI-INT',
            'name' => 'Poliklinik Penyakit Dalam',
            'category' => FhirHealthcareServiceCategory::OUTPATIENT,
            'is_active' => true,
        ]);
        $serviceB = HealthcareService::query()->create([
            'organization_id' => $orgA->id,
            'code' => 'POLI-UM',
            'name' => 'Poliklinik Umum',
            'category' => FhirHealthcareServiceCategory::OUTPATIENT,
            'is_active' => true,
        ]);
        $roomA = Location::query()->create([
            'organization_id' => $orgA->id,
            'code' => 'RO-INT-1',
            'name' => 'Ruang Poli Dalam 1',
            'physical_type' => FhirLocationPhysicalType::RO,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);
        $bedA = Location::query()->create([
            'organization_id' => $orgA->id,
            'code' => 'BD-01',
            'name' => 'Bed 01',
            'physical_type' => FhirLocationPhysicalType::BD,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        return [$practitioner, $orgA, $serviceA, $serviceB, $roomA, $bedA];
    });

    $headers = ['X-Tenant-Code' => $tenant->code];

    // 1. Reject Bed location
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.roles.store', $practitioner), [
            'healthcare_service_id' => $serviceA->id,
            'role_code' => FhirPractitionerRoleCode::DOCTOR->value,
            'location_id' => $bedA->id,
        ])
        ->assertSessionHasErrors('location_id');

    // 2. Attach first role (auto-resolves organization_id from service and auto-sets is_primary = true)
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.roles.store', $practitioner), [
            'healthcare_service_id' => $serviceA->id,
            'role_code' => FhirPractitionerRoleCode::DOCTOR->value,
            'location_id' => $roomA->id,
        ])
        ->assertRedirect();

    // 3. Reject duplicate assignment
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.roles.store', $practitioner), [
            'organization_id' => $orgA->id,
            'healthcare_service_id' => $serviceA->id,
            'role_code' => FhirPractitionerRoleCode::DOCTOR->value,
        ])
        ->assertSessionHasErrors('role_code');

    // 4. Attach second role and atomically switch primary
    $this->actingAs($admin)
        ->withHeaders($headers)
        ->post(route('admin.master.practitioners.roles.store', $practitioner), [
            'organization_id' => $orgA->id,
            'healthcare_service_id' => $serviceB->id,
            'role_code' => FhirPractitionerRoleCode::DOCTOR->value,
        ])
        ->assertRedirect();

    [$roleA, $roleB] = TenantContext::run($tenant->id, function () use ($practitioner, $serviceA, $serviceB): array {
        $a = PractitionerRole::query()->where('practitioner_id', $practitioner->id)->where('healthcare_service_id', $serviceA->id)->firstOrFail();
        $b = PractitionerRole::query()->where('practitioner_id', $practitioner->id)->where('healthcare_service_id', $serviceB->id)->firstOrFail();

        return [$a, $b];
    });

    expect($roleA->is_primary)->toBeTrue();
    expect($roleA->organization_id)->toBe($orgA->id);
    expect($roleB->is_primary)->toBeFalse();

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->patch(route('admin.master.practitioners.roles.primary', [$practitioner, $roleB]))
        ->assertRedirect();

    TenantContext::run($tenant->id, function () use ($roleA, $roleB): void {
        expect($roleA->fresh()->is_primary)->toBeFalse();
        expect($roleB->fresh()->is_primary)->toBeTrue();
    });

    // 5. Hard-guard: active schedule blocks both role toggle, role detach, and practitioner toggle
    $schedule = TenantContext::run($tenant->id, fn (): Schedule => Schedule::query()->create([
        'practitioner_role_id' => $roleB->id,
        'location_id' => $roomA->id,
        'day_of_week' => 1,
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'quota' => 20,
        'is_active' => true,
    ]));

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->patch(route('admin.master.practitioners.roles.toggle', [$practitioner, $roleB]))
        ->assertSessionHasErrors('is_active');

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->delete(route('admin.master.practitioners.roles.destroy', [$practitioner, $roleB]))
        ->assertSessionHasErrors('practitioner_role');

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->patch(route('admin.master.practitioners.toggle', $practitioner))
        ->assertSessionHasErrors('is_active');

    // 6. Anti-stale FHIR sync when Organization name changes
    TenantContext::run($tenant->id, function () use ($orgA): void {
        app(OrganizationService::class)->update($orgA, new SaveOrganizationDto(
            code: $orgA->code,
            name: 'Instalasi Rawat Jalan Terpadu',
            type: FhirOrganizationType::DEPT,
            isActive: true,
        ));
    });

    $roleFhir = $this->actingAs($admin)
        ->withHeaders($headers)
        ->get(route('admin.master.practitioners.roles.fhir', [$practitioner, $roleB]));

    $roleFhir->assertOk();
    expect($roleFhir->json('resourceType'))->toBe('PractitionerRole');
    expect($roleFhir->json('organization.display'))->toBe('Instalasi Rawat Jalan Terpadu');

    // 7. After deactivating schedule, toggling primary role B promotes fallback role A automatically
    TenantContext::run($tenant->id, fn () => $schedule->forceFill(['is_active' => false])->save());

    $this->actingAs($admin)
        ->withHeaders($headers)
        ->patch(route('admin.master.practitioners.roles.toggle', [$practitioner, $roleB]))
        ->assertRedirect();

    TenantContext::run($tenant->id, function () use ($roleA, $roleB): void {
        expect($roleB->fresh()->is_active)->toBeFalse();
        expect($roleB->fresh()->is_primary)->toBeFalse();
        expect($roleA->fresh()->is_primary)->toBeTrue();
    });
});

it('enforces role authorization and strict multi-tenant RLS isolation for practitioners and roles', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-PR-A', 'name' => 'RS A', 'subdomain' => 'pr-a', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-PR-B', 'name' => 'RS B', 'subdomain' => 'pr-b', 'is_active' => true]);

    $adminA = makePractitionerTestUser($tenantA, 'admin.pra', 'admin');
    $dokterA = makePractitionerTestUser($tenantA, 'dokter.pra', 'dokter');
    $userB = makePractitionerTestUser($tenantB, 'dokter.prb', 'dokter');

    $profA = TenantContext::run($tenantA->id, fn (): Profession => Profession::query()->create(['code' => 'DOK', 'name' => 'Dokter', 'is_clinical' => true, 'is_active' => true]));
    $pracB = TenantContext::run($tenantB->id, function (): Practitioner {
        $profB = Profession::query()->create(['code' => 'DOK', 'name' => 'Dokter', 'is_clinical' => true, 'is_active' => true]);

        return Practitioner::query()->create([
            'profession_id' => $profB->id,
            'full_name' => 'Rahasia Tenant B',
            'is_active' => true,
        ]);
    });

    // Non-admin receives 403
    $this->actingAs($dokterA)
        ->withHeaders(['X-Tenant-Code' => $tenantA->code])
        ->get(route('admin.master.practitioners.index'))
        ->assertForbidden();

    // Admin A cannot view Tenant B's practitioner (RLS returns 404)
    $this->actingAs($adminA)
        ->withHeaders(['X-Tenant-Code' => $tenantA->code])
        ->get(route('admin.master.practitioners.show', $pracB))
        ->assertNotFound();

    // Admin A cannot link Tenant B's user to a practitioner in Tenant A
    $this->actingAs($adminA)
        ->withHeaders(['X-Tenant-Code' => $tenantA->code])
        ->post(route('admin.master.practitioners.store'), [
            'profession_id' => $profA->id,
            'user_id' => $userB->id,
            'full_name' => 'Lintas Tenant',
        ])
        ->assertSessionHasErrors('user_id');
});
