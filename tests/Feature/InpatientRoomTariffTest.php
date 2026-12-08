<?php

declare(strict_types=1);

use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Billing\Models\Tariff;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Services\LocationService;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function createInpatientTariffActor(Tenant $tenant, string $roleCode, string $username): User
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

it('allows admin to manage distinct tariffs for all 7 inpatient care classes', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-TRF', 'name' => 'RS Tarif RI', 'subdomain' => 'trf', 'is_active' => true]);
    $admin = createInpatientTariffActor($tenant, 'admin', 'admin.trf');

    $expectedAmounts = [
        InpatientCareClass::KELAS_3->value => 250000.0,
        InpatientCareClass::KELAS_2->value => 450000.0,
        InpatientCareClass::KELAS_1->value => 750000.0,
        InpatientCareClass::VIP_B->value => 1100000.0,
        InpatientCareClass::VIP_A->value => 1500000.0,
        InpatientCareClass::VVIP->value => 2400000.0,
        InpatientCareClass::PRESIDENT_SUITE->value => 5000000.0,
    ];

    foreach (InpatientCareClass::ordered() as $class) {
        $this->actingAs($admin)
            ->withHeader('X-Tenant-Code', $tenant->code)
            ->post(route('admin.billing.inpatient_tariffs.store'), [
                'code' => $class->defaultTariffCode(),
                'name' => $class->defaultTariffName(),
                'care_class' => $class->value,
                'amount' => $expectedAmounts[$class->value],
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.billing.inpatient_tariffs.index'));
    }

    TenantContext::run($tenant->id, function () use ($expectedAmounts): void {
        $tariffs = Tariff::query()->get()->keyBy('care_class');
        expect($tariffs)->toHaveCount(7);

        foreach ($expectedAmounts as $class => $amount) {
            expect((float) $tariffs[$class]->amount)->toBe($amount);
        }
    });

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.billing.inpatient_tariffs.index'))
        ->assertOk()
        ->assertSee('Kelas 3')
        ->assertSee('Kelas 2')
        ->assertSee('Kelas 1')
        ->assertSee('VIP B')
        ->assertSee('VIP A')
        ->assertSee('VVIP')
        ->assertSee('President Suite')
        ->assertSee('Rp 5.000.000');
});

it('enforces one tariff per room and makes bed prices automatically follow their parent room price', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BEDTRF', 'name' => 'RS Bed Tarif', 'subdomain' => 'bedtrf', 'is_active' => true]);
    $admin = createInpatientTariffActor($tenant, 'admin', 'admin.bedtrf');
    $admission = createInpatientTariffActor($tenant, 'admission', 'adm.bedtrf');

    // Seed all 7 default inpatient class tariffs
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.billing.inpatient_tariffs.seed-defaults'))
        ->assertRedirect(route('admin.billing.inpatient_tariffs.index'));

    [$org, $ward, $vipATariff, $presidentTariff] = TenantContext::run($tenant->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'RI-UNIT',
            'type_code' => 'dept',
            'name' => 'Instalasi Rawat Inap',
            'is_active' => true,
        ]);

        $ward = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'WD-ANGGREK',
            'name' => 'Bangsal Anggrek',
            'physical_type' => 'wa',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $vipA = Tariff::query()->where('care_class', InpatientCareClass::VIP_A->value)->firstOrFail();
        $pres = Tariff::query()->where('care_class', InpatientCareClass::PRESIDENT_SUITE->value)->firstOrFail();

        return [$org, $ward, $vipA, $pres];
    });

    // 1. Create Room (ro) with ONE tariff (VIP A)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'organization_id' => $org->id,
            'parent_id' => $ward->id,
            'code' => 'KM-301',
            'name' => 'Kamar 301 VIP A',
            'physical_type' => 'ro',
            'room_tariff_id' => $vipATariff->id,
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    $room = TenantContext::run($tenant->id, fn (): Location => Location::query()->where('code', 'KM-301')->firstOrFail());

    // 2. Create two Beds (bd) inside Room 301 without setting any tariff on the beds
    foreach (['KM-301-BD1' => 'Bed 01', 'KM-301-BD2' => 'Bed 02'] as $code => $name) {
        $this->actingAs($admin)
            ->withHeader('X-Tenant-Code', $tenant->code)
            ->post(route('admin.master.locations.store'), [
                'parent_id' => $room->id,
                'code' => $code,
                'name' => $name,
                'physical_type' => 'bd',
                'operational_status' => 'U',
            ])
            ->assertRedirect(route('admin.master.locations.index'));
    }

    // Verify both beds inherit the room's VIP A tariff
    TenantContext::run($tenant->id, function () use ($room, $vipATariff): void {
        /** @var LocationService $locationService */
        $locationService = app(LocationService::class);
        $bed1 = Location::query()->with('parent')->where('code', 'KM-301-BD1')->firstOrFail();
        $bed2 = Location::query()->with('parent')->where('code', 'KM-301-BD2')->firstOrFail();

        expect($room->room_tariff_id)->toBe($vipATariff->id)
            ->and($bed1->room_tariff_id)->toBeNull()
            ->and($bed2->room_tariff_id)->toBeNull()
            ->and($bed1->effectiveRoomTariffId())->toBe($vipATariff->id)
            ->and($bed2->effectiveRoomTariffId())->toBe($vipATariff->id);

        $resolved1 = $locationService->resolveEffectiveTariff($bed1);
        $resolved2 = $locationService->resolveEffectiveTariff($bed2);

        expect($resolved1?->amount)->toBe(1500000.0)
            ->and($resolved1?->careClass)->toBe(InpatientCareClass::VIP_A)
            ->and($resolved2?->amount)->toBe(1500000.0);
    });

    // 3. Updating the tariff amount in Billing immediately updates both Room and Bed effective prices
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.billing.inpatient_tariffs.update', $vipATariff), [
            'code' => $vipATariff->code,
            'name' => $vipATariff->name,
            'care_class' => InpatientCareClass::VIP_A->value,
            'amount' => 1750000,
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.billing.inpatient_tariffs.index'));

    TenantContext::run($tenant->id, function (): void {
        /** @var LocationService $locationService */
        $locationService = app(LocationService::class);
        $bed1 = Location::query()->with('parent')->where('code', 'KM-301-BD1')->firstOrFail();

        expect($locationService->resolveEffectiveTariff($bed1)?->amount)->toBe(1750000.0);
    });

    // 4. Updating Room's operational status preserves its room_tariff_id
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.locations.update-status', $room), [
            'operational_status' => 'H',
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    TenantContext::run($tenant->id, function () use ($room, $vipATariff): void {
        expect($room->fresh()->room_tariff_id)->toBe($vipATariff->id);
    });

    // 5. Switching Room's single tariff to President Suite immediately updates its Beds
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $room), [
            'organization_id' => $org->id,
            'parent_id' => $ward->id,
            'code' => 'KM-301',
            'name' => 'Kamar 301 President Suite',
            'physical_type' => 'ro',
            'room_tariff_id' => $presidentTariff->id,
        ])
        ->assertRedirect(route('admin.master.locations.index'));

    TenantContext::run($tenant->id, function () use ($presidentTariff): void {
        /** @var LocationService $locationService */
        $locationService = app(LocationService::class);
        $bed1 = Location::query()->with('parent')->where('code', 'KM-301-BD1')->firstOrFail();

        $resolved = $locationService->resolveEffectiveTariff($bed1);
        expect($resolved?->id)->toBe($presidentTariff->id)
            ->and($resolved?->careClass)->toBe(InpatientCareClass::PRESIDENT_SUITE)
            ->and($resolved?->amount)->toBe(4500000.0);
    });

    // 6. Admission encounter page shows bed's inherited class & price
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.encounters.index'))
        ->assertOk()
        ->assertSee('President Suite')
        ->assertSee('Rp 4.500.000');
});

it('rejects setting a separate tariff on beds, non-room locations, or using an inactive tariff', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-TRFVAL', 'name' => 'RS Validasi Tarif', 'subdomain' => 'trfval', 'is_active' => true]);
    $admin = createInpatientTariffActor($tenant, 'admin', 'admin.trfval');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.billing.inpatient_tariffs.seed-defaults'))
        ->assertRedirect(route('admin.billing.inpatient_tariffs.index'));

    [$kelas1Tariff, $room] = TenantContext::run($tenant->id, function (): array {
        $tariff = Tariff::query()->where('care_class', InpatientCareClass::KELAS_1->value)->firstOrFail();
        $room = Location::query()->create([
            'code' => 'KM-101',
            'name' => 'Kamar 101 Kelas 1',
            'physical_type' => 'ro',
            'room_tariff_id' => $tariff->id,
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        return [$tariff, $room];
    });

    // Cannot assign tariff directly on a Bed (bd)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'parent_id' => $room->id,
            'code' => 'KM-101-BD1',
            'name' => 'Bed 01',
            'physical_type' => 'bd',
            'room_tariff_id' => $kelas1Tariff->id,
        ])
        ->assertSessionHasErrors('room_tariff_id');

    // Cannot assign tariff on a Ward (wa)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'code' => 'WD-01',
            'name' => 'Bangsal 01',
            'physical_type' => 'wa',
            'room_tariff_id' => $kelas1Tariff->id,
        ])
        ->assertSessionHasErrors('room_tariff_id');

    // Deactivate tariff -> cannot assign inactive tariff to a new Room
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.billing.inpatient_tariffs.toggle', $kelas1Tariff))
        ->assertRedirect(route('admin.billing.inpatient_tariffs.index'));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.locations.store'), [
            'code' => 'KM-102',
            'name' => 'Kamar 102',
            'physical_type' => 'ro',
            'room_tariff_id' => $kelas1Tariff->id,
        ])
        ->assertSessionHasErrors('room_tariff_id');
});

it('enforces RBAC and multi-tenant isolation for inpatient room tariffs', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-TRFA', 'name' => 'RS Tarif A', 'subdomain' => 'trfa', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-TRFB', 'name' => 'RS Tarif B', 'subdomain' => 'trfb', 'is_active' => true]);

    $adminA = createInpatientTariffActor($tenantA, 'admin', 'admin.trfa');
    $dokterA = createInpatientTariffActor($tenantA, 'dokter', 'dokter.trfa');
    $adminB = createInpatientTariffActor($tenantB, 'admin', 'admin.trfb');

    // Non-admin role is forbidden
    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.billing.inpatient_tariffs.index'))
        ->assertForbidden();

    // Admin A creates a VVIP tariff in Tenant A
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.billing.inpatient_tariffs.store'), [
            'code' => 'TRF-A-VVIP',
            'name' => 'Tarif VVIP RS A',
            'care_class' => InpatientCareClass::VVIP->value,
            'amount' => 3000000,
            'is_active' => true,
        ])
        ->assertRedirect(route('admin.billing.inpatient_tariffs.index'));

    $tariffA = TenantContext::run($tenantA->id, fn (): Tariff => Tariff::query()->where('code', 'TRF-A-VVIP')->firstOrFail());

    // Admin B cannot see Tenant A's tariff
    $this->flushSession();
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.billing.inpatient_tariffs.index'))
        ->assertOk()
        ->assertDontSee('Tarif VVIP RS A');

    // Admin B cannot assign Tenant A's tariff to a Room in Tenant B
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.locations.store'), [
            'code' => 'KM-B-01',
            'name' => 'Kamar B 01',
            'physical_type' => 'ro',
            'room_tariff_id' => $tariffA->id,
        ])
        ->assertSessionHasErrors('room_tariff_id');
});
