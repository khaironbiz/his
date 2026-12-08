<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\FhirOrganizationType;
use App\Modules\Master\Domain\Enums\OrganizationManagerRole;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\OrganizationManager;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Tenant;
use App\Modules\Procurement\Domain\Enums\PurchaseRequisitionStatus;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Models\Warehouse;
use App\Shared\Support\ActiveRoleContext;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function createOrgManagerTestStaff(Tenant $tenant, array $roleCodes, string $username, string $name): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCodes, $username, $name): User {
        $user = User::query()->create([
            'username' => $username,
            'name' => $name,
            'email' => $username.'@rs-test.local',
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

it('allows admin to assign, update, toggle, and revoke organization managers with FHIR contact sync and automatic IAM role sync', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-OM-01',
        'name' => 'RS Org Manager Test',
        'subdomain' => 'rs-om-01',
        'is_active' => true,
    ]);

    $admin = createOrgManagerTestStaff($tenant, ['admin'], 'admin.om', 'Admin RS');
    $managerUser = createOrgManagerTestStaff($tenant, ['dokter'], 'ka.igd', 'dr. Budi Kepala IGD');
    $secondUser = createOrgManagerTestStaff($tenant, ['perawat'], 'karu.igd', 'Ns. Sari Karu IGD');

    $org = TenantContext::run($tenant->id, static fn (): Organization => Organization::query()->create([
        'code' => 'INST-IGD',
        'type_code' => FhirOrganizationType::DEPT,
        'name' => 'Instalasi Gawat Darurat',
        'is_active' => true,
    ]));

    // 1. Admin assigns primary manager
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.organizations.managers.store', $org), [
            'user_id' => $managerUser->id,
            'role_title' => OrganizationManagerRole::HEAD_OF_INSTALLATION->value,
            'custom_title' => 'Kepala Instalasi Gawat Darurat',
            'is_primary' => '1',
            'can_manage_sub_orgs' => '1',
            'can_manage_locations' => '1',
            'can_manage_schedules' => '1',
            'can_manage_staff' => '1',
            'can_approve_pr' => '1',
            'effective_from' => now()->subDay()->toDateString(),
            'effective_to' => now()->addYear()->toDateString(),
            'is_active' => '1',
            'notes' => 'SK Direktur No. 01/2026',
        ])
        ->assertRedirect(route('admin.master.organizations.show', $org));

    TenantContext::run($tenant->id, static function () use ($org, $managerUser): void {
        $manager = OrganizationManager::query()->where('organization_id', $org->id)->first();
        expect($manager)->not->toBeNull()
            ->and($manager->is_primary)->toBeTrue()
            ->and($manager->can_approve_pr)->toBeTrue()
            ->and($manager->displayTitle())->toBe('Kepala Instalasi Gawat Darurat');

        // Auto-synced IAM `org_manager` role
        $managerUser->refresh()->load('roles');
        expect($managerUser->hasRole('org_manager'))->toBeTrue();

        // FHIR Organization.contact[] populated
        $org->refresh();
        expect($org->fhir_payload['contact'] ?? [])->toHaveCount(1)
            ->and($org->fhir_payload['contact'][0]['name']['text'])->toBe('dr. Budi Kepala IGD')
            ->and($org->fhir_payload['contact'][0]['purpose']['text'])->toBe('Kepala Instalasi Gawat Darurat')
            ->and($org->fhir_payload['contact'][0]['telecom'][0]['value'])->toBe('ka.igd@rs-test.local');
    });

    // Check FHIR endpoint directly
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.organizations.fhir', $org))
        ->assertOk()
        ->assertJsonPath('contact.0.name.text', 'dr. Budi Kepala IGD');

    // 2. Assigning second user as primary unsets previous primary
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.organizations.managers.store', $org), [
            'user_id' => $secondUser->id,
            'role_title' => OrganizationManagerRole::HEAD_OF_ROOM->value,
            'is_primary' => '1',
            'can_manage_sub_orgs' => '0',
            'can_manage_locations' => '1',
            'can_manage_schedules' => '0',
            'can_manage_staff' => '1',
            'can_approve_pr' => '0',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.organizations.show', $org));

    $firstManager = TenantContext::run($tenant->id, static function () use ($managerUser, $secondUser): OrganizationManager {
        $first = OrganizationManager::query()->where('user_id', $managerUser->id)->firstOrFail();
        $second = OrganizationManager::query()->where('user_id', $secondUser->id)->firstOrFail();

        expect($first->is_primary)->toBeFalse()
            ->and($second->is_primary)->toBeTrue();

        return $first;
    });

    // 3. Revoking first manager removes `org_manager` role when no active assignment remains
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->delete(route('admin.master.organizations.managers.destroy', [$org, $firstManager]))
        ->assertRedirect(route('admin.master.organizations.show', $org));

    TenantContext::run($tenant->id, static function () use ($org, $managerUser): void {
        $managerUser->refresh()->load('roles');
        expect($managerUser->hasRole('org_manager'))->toBeFalse();

        $org->refresh();
        expect($org->fhir_payload['contact'] ?? [])->toHaveCount(1)
            ->and($org->fhir_payload['contact'][0]['name']['text'])->toBe('Ns. Sari Karu IGD');
    });
});

it('enforces scoped access for org_manager across sub-organizations, locations, staff, and PR approvals', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-OM-02',
        'name' => 'RS Scoped Access',
        'subdomain' => 'rs-om-02',
        'is_active' => true,
    ]);

    $manager = createOrgManagerTestStaff($tenant, ['org_manager'], 'mgr.rajal', 'Kepala Rawat Jalan');
    $limitedManager = createOrgManagerTestStaff($tenant, ['org_manager'], 'mgr.limited', 'Admin Unit Terbatas');

    $fixtures = TenantContext::run($tenant->id, static function () use ($manager, $limitedManager): array {
        $orgRajal = Organization::query()->create([
            'code' => 'INST-RAJAL',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Rawat Jalan',
            'is_active' => true,
        ]);

        $subOrgPoliDalam = Organization::query()->create([
            'parent_id' => $orgRajal->id,
            'code' => 'POLI-DALAM',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Poliklinik Penyakit Dalam',
            'is_active' => true,
        ]);

        $otherOrgIgd = Organization::query()->create([
            'code' => 'INST-IGD',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Instalasi Gawat Darurat',
            'is_active' => true,
        ]);

        OrganizationManager::query()->create([
            'organization_id' => $orgRajal->id,
            'user_id' => $manager->id,
            'role_title' => OrganizationManagerRole::HEAD_OF_INSTALLATION,
            'is_primary' => true,
            'can_manage_sub_orgs' => true,
            'can_manage_locations' => true,
            'can_manage_schedules' => true,
            'can_manage_staff' => true,
            'can_approve_pr' => true,
            'is_active' => true,
        ]);

        // Limited manager without can_approve_pr and without can_manage_sub_orgs
        OrganizationManager::query()->create([
            'organization_id' => $orgRajal->id,
            'user_id' => $limitedManager->id,
            'role_title' => OrganizationManagerRole::UNIT_ADMIN,
            'can_manage_sub_orgs' => false,
            'can_manage_locations' => true,
            'can_manage_schedules' => false,
            'can_manage_staff' => false,
            'can_approve_pr' => false,
            'is_active' => true,
        ]);

        $locRajal = Location::query()->create([
            'organization_id' => $subOrgPoliDalam->id,
            'code' => 'RO-PD-01',
            'name' => 'Ruang Periksa Dalam 1',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $locIgd = Location::query()->create([
            'organization_id' => $otherOrgIgd->id,
            'code' => 'RO-IGD-01',
            'name' => 'Ruang Triase IGD',
            'physical_type' => FhirLocationPhysicalType::RO,
            'mode' => 'instance',
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $profession = Profession::query()->create([
            'code' => 'DOKTER-SP',
            'name' => 'Dokter Spesialis',
            'is_clinical' => true,
            'is_active' => true,
        ]);

        $practitioner = Practitioner::query()->create([
            'profession_id' => $profession->id,
            'full_name' => 'dr. Maya Spesialis',
            'specialty' => 'Penyakit Dalam',
            'is_active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'code' => 'GD-FARM',
            'name' => 'Gudang Farmasi',
            'type' => 'pharmacy',
            'is_active' => true,
        ]);

        $prRajal = PurchaseRequisition::query()->create([
            'organization_id' => $subOrgPoliDalam->id,
            'warehouse_id' => $warehouse->id,
            'pr_number' => 'PR-RAJAL-001',
            'supply_scope' => 'pharmacy',
            'status' => PurchaseRequisitionStatus::SUBMITTED->value,
            'priority' => 'normal',
            'requested_by' => $manager->id,
        ]);

        $prIgd = PurchaseRequisition::query()->create([
            'organization_id' => $otherOrgIgd->id,
            'warehouse_id' => $warehouse->id,
            'pr_number' => 'PR-IGD-001',
            'supply_scope' => 'pharmacy',
            'status' => PurchaseRequisitionStatus::SUBMITTED->value,
            'priority' => 'urgent',
            'requested_by' => $manager->id,
        ]);

        return compact('orgRajal', 'subOrgPoliDalam', 'otherOrgIgd', 'locRajal', 'locIgd', 'practitioner', 'prRajal', 'prIgd');
    });

    // Manager can view own org & descendant sub-org, but gets 403 on unrelated org
    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('org_manager.organizations.show', $fixtures['subOrgPoliDalam']))
        ->assertOk()
        ->assertSee('Poliklinik Penyakit Dalam');

    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('org_manager.organizations.show', $fixtures['otherOrgIgd']))
        ->assertForbidden();

    // Manager can create sub-organization under own org, but blocked under unrelated org
    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.organizations.store'), [
            'parent_id' => $fixtures['subOrgPoliDalam']->id,
            'code' => 'SUB-ENDOCRIN',
            'type_code' => FhirOrganizationType::TEAM->value,
            'name' => 'Tim Endokrinologi',
            'is_active' => '1',
        ])
        ->assertRedirect();

    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.organizations.store'), [
            'parent_id' => $fixtures['otherOrgIgd']->id,
            'code' => 'SUB-IGD-X',
            'type_code' => FhirOrganizationType::TEAM->value,
            'name' => 'Tim Ilegal',
            'is_active' => '1',
        ])
        ->assertForbidden();

    // Manager can update location status in descendant org, but gets 403 for IGD location
    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('org_manager.locations.update-status', $fixtures['locRajal']), [
            'operational_status' => FhirLocationOperationalStatus::OCCUPIED->value,
        ])
        ->assertRedirect(route('org_manager.locations.index'));

    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('org_manager.locations.update-status', $fixtures['locIgd']), [
            'operational_status' => FhirLocationOperationalStatus::OCCUPIED->value,
        ])
        ->assertForbidden();

    // Manager can assign PractitionerRole to descendant org, blocked on unrelated org
    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.staff.store'), [
            'organization_id' => $fixtures['subOrgPoliDalam']->id,
            'practitioner_id' => $fixtures['practitioner']->id,
        ])
        ->assertRedirect(route('org_manager.staff.index'));

    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.staff.store'), [
            'organization_id' => $fixtures['otherOrgIgd']->id,
            'practitioner_id' => $fixtures['practitioner']->id,
        ])
        ->assertForbidden();

    // Manager can approve PR belonging to descendant org, blocked on IGD PR
    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.procurement.requisitions.approve', $fixtures['prRajal']))
        ->assertRedirect(route('org_manager.procurement.requisitions.index'));

    $this->actingAs($manager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.procurement.requisitions.approve', $fixtures['prIgd']))
        ->assertForbidden();

    // Limited manager without `can_approve_pr` gets 403 even on own org PR
    $this->actingAs($limitedManager)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'org_manager'])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('org_manager.procurement.requisitions.reject', $fixtures['prRajal']), [
            'rejected_reason' => 'Tidak berwenang',
        ])
        ->assertForbidden();

    TenantContext::run($tenant->id, static function () use ($fixtures): void {
        expect($fixtures['prRajal']->fresh()->status)->toBe(PurchaseRequisitionStatus::APPROVED->value)
            ->and($fixtures['prIgd']->fresh()->status)->toBe(PurchaseRequisitionStatus::SUBMITTED->value)
            ->and(PractitionerRole::query()->where('organization_id', $fixtures['subOrgPoliDalam']->id)->count())->toBe(1);
    });
});

it('excludes expired organization manager assignments from scoped access and enforces multi-tenant RLS isolation', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-OM-A',
        'name' => 'RS Tenant A',
        'subdomain' => 'rs-om-a',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-OM-B',
        'name' => 'RS Tenant B',
        'subdomain' => 'rs-om-b',
        'is_active' => true,
    ]);

    $userA = createOrgManagerTestStaff($tenantA, ['org_manager'], 'mgr.a', 'Manager A');
    $adminB = createOrgManagerTestStaff($tenantB, ['admin'], 'admin.b', 'Admin B');

    $orgA = TenantContext::run($tenantA->id, static function () use ($userA): Organization {
        $org = Organization::query()->create([
            'code' => 'UNIT-A',
            'type_code' => FhirOrganizationType::DEPT,
            'name' => 'Unit Tenant A',
            'is_active' => true,
        ]);

        // Expired assignment (`effective_to` yesterday)
        OrganizationManager::query()->create([
            'organization_id' => $org->id,
            'user_id' => $userA->id,
            'role_title' => OrganizationManagerRole::HEAD_OF_UNIT,
            'can_manage_sub_orgs' => true,
            'effective_from' => now()->subMonth()->toDateString(),
            'effective_to' => now()->subDay()->toDateString(),
            'is_active' => true,
        ]);

        return $org;
    });

    // Expired assignment grants zero managed organizations
    TenantContext::run($tenantA->id, static function () use ($userA, $orgA): void {
        /** @var OrganizationScopeInterface $scope */
        $scope = app(OrganizationScopeInterface::class);
        expect($scope->managedOrganizationIds($userA->id))->toBe([])
            ->and($scope->canManageOrganization($userA->id, $orgA->id))->toBeFalse();
    });

    // Multi-tenant isolation: Tenant B sees zero records from Tenant A
    TenantContext::run($tenantB->id, static function () use ($orgA): void {
        expect(OrganizationManager::query()->where('organization_id', $orgA->id)->count())->toBe(0);
    });

    // Tenant B admin cannot access Tenant A organization detail
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.organizations.show', $orgA))
        ->assertNotFound();

    // ACID rollback check: failed transaction leaves zero orphaned rows
    TenantContext::run($tenantA->id, static function () use ($orgA, $userA): void {
        $beforeCount = OrganizationManager::query()->count();

        try {
            DB::transaction(static function () use ($orgA, $userA): void {
                OrganizationManager::query()->create([
                    'organization_id' => $orgA->id,
                    'user_id' => $userA->id,
                    'role_title' => OrganizationManagerRole::PIC,
                    'is_active' => true,
                ]);
                throw new RuntimeException('Simulated ACID failure');
            });
        } catch (RuntimeException) {
            // expected
        }

        expect(OrganizationManager::query()->count())->toBe($beforeCount);
    });
});

it('requires at least 3 characters to search assignable staff and enforces tenant isolation and admin role', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-OMS-A',
        'name' => 'RS Search A',
        'subdomain' => 'rs-oms-a',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-OMS-B',
        'name' => 'RS Search B',
        'subdomain' => 'rs-oms-b',
        'is_active' => true,
    ]);

    $adminA = createOrgManagerTestStaff($tenantA, ['admin'], 'admin_oms_a', 'Admin Search A');
    $nurseA = createOrgManagerTestStaff($tenantA, ['perawat'], 'perawat_citra', 'Ns. Citra Dewi');
    $inactiveA = createOrgManagerTestStaff($tenantA, ['dokter'], 'dr_citra_off', 'dr. Citra Nonaktif');
    TenantContext::run($tenantA->id, static function () use ($inactiveA): void {
        $inactiveA->update(['is_active' => false]);
    });
    createOrgManagerTestStaff($tenantB, ['dokter'], 'dr_citra_b', 'dr. Citra Tenant B');

    $orgA = TenantContext::run($tenantA->id, static fn (): Organization => Organization::query()->create([
        'code' => 'IGD-OMS-A',
        'name' => 'Instalasi Gawat Darurat A',
        'type_code' => FhirOrganizationType::DEPT,
        'is_active' => true,
    ]));

    // Less than 3 characters returns empty list
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->getJson(route('admin.master.organizations.managers.search-users', [$orgA, 'q' => 'ci']))
        ->assertOk()
        ->assertExactJson([
            'data' => [],
            'meta' => ['min_length' => 3],
        ]);

    // 3+ characters returns only active matching users from Tenant A
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->getJson(route('admin.master.organizations.managers.search-users', [$orgA, 'q' => 'cit']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $nurseA->id)
        ->assertJsonPath('data.0.username', 'perawat_citra');

    // Non-admin role is forbidden
    $this->actingAs($nurseA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->withSession([ActiveRoleContext::SESSION_KEY => 'perawat'])
        ->getJson(route('admin.master.organizations.managers.search-users', [$orgA, 'q' => 'cit']))
        ->assertForbidden();
});
