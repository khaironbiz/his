<?php

declare(strict_types=1);

use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Billing\Models\Tariff;
use App\Modules\Billing\Models\TariffCategory;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterLocation;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function createBedBoardActor(Tenant $tenant, string $roleCode, string $username): User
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

/**
 * @return array{
 *     org: Organization,
 *     dpjp: Practitioner,
 *     wardA: Location,
 *     wardB: Location,
 *     roomA: Location,
 *     roomB: Location,
 *     bedA1: Location,
 *     bedA2: Location,
 *     bedB1: Location,
 *     igdRoom: Location,
 *     patient: Patient,
 * }
 */
function seedBedBoardFixture(Tenant $tenant): array
{
    return TenantContext::run($tenant->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'RI-UNIT',
            'type_code' => 'dept',
            'name' => 'Instalasi Rawat Inap',
            'is_active' => true,
        ]);

        $profession = Profession::query()->firstOrCreate(
            ['code' => 'DR'],
            ['name' => 'Dokter', 'is_clinical' => true, 'is_active' => true],
        );

        $dpjp = Practitioner::query()->create([
            'profession_id' => $profession->id,
            'full_name' => 'dr. Budi Santoso, Sp.PD',
            'is_active' => true,
        ]);

        $category = TariffCategory::query()->firstOrCreate(
            ['code' => 'ACCOMMODATION'],
            ['name' => 'Akomodasi Kamar Rawat Inap'],
        );

        $vipTariff = Tariff::query()->create([
            'tariff_category_id' => $category->id,
            'code' => 'TRF-VIPA',
            'name' => 'Tarif Kamar VIP A',
            'care_class' => InpatientCareClass::VIP_A->value,
            'amount' => 1500000,
            'is_active' => true,
        ]);

        $kelas3Tariff = Tariff::query()->create([
            'tariff_category_id' => $category->id,
            'code' => 'TRF-KLS3',
            'name' => 'Tarif Kamar Kelas 3',
            'care_class' => InpatientCareClass::KELAS_3->value,
            'amount' => 250000,
            'is_active' => true,
        ]);

        $wardA = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'WD-MAWAR',
            'name' => 'Bangsal Mawar',
            'physical_type' => 'wa',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $wardB = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'WD-MELATI',
            'name' => 'Bangsal Melati',
            'physical_type' => 'wa',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $roomA = Location::query()->create([
            'organization_id' => $org->id,
            'parent_id' => $wardA->id,
            'room_tariff_id' => $vipTariff->id,
            'code' => 'RM-MAWAR-101',
            'name' => 'Kamar Mawar 101',
            'physical_type' => 'ro',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $roomB = Location::query()->create([
            'organization_id' => $org->id,
            'parent_id' => $wardB->id,
            'room_tariff_id' => $kelas3Tariff->id,
            'code' => 'RM-MELATI-201',
            'name' => 'Kamar Melati 201',
            'physical_type' => 'ro',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $bedA1 = Location::query()->create([
            'organization_id' => $org->id,
            'parent_id' => $roomA->id,
            'code' => 'BD-MWR-101A',
            'name' => 'Bed Mawar 101-A',
            'physical_type' => 'bd',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $bedA2 = Location::query()->create([
            'organization_id' => $org->id,
            'parent_id' => $roomA->id,
            'code' => 'BD-MWR-101B',
            'name' => 'Bed Mawar 101-B',
            'physical_type' => 'bd',
            'operational_status' => 'H',
            'status' => 'cleaning',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $bedB1 = Location::query()->create([
            'organization_id' => $org->id,
            'parent_id' => $roomB->id,
            'code' => 'BD-MLT-201A',
            'name' => 'Bed Melati 201-A',
            'physical_type' => 'bd',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $igdRoom = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'RO-IGD-01',
            'name' => 'Ruang Triase IGD',
            'physical_type' => 'ro',
            'operational_status' => 'U',
            'status' => 'available',
            'mode' => 'instance',
            'fhir_status' => 'active',
        ]);

        $patient = Patient::query()->create([
            'mrn' => 'RM-000101',
            'full_name' => 'Siti Aminah',
            'gender' => 'female',
            'birth_date' => '1988-05-10',
        ]);

        return [
            'org' => $org,
            'dpjp' => $dpjp,
            'wardA' => $wardA,
            'wardB' => $wardB,
            'roomA' => $roomA,
            'roomB' => $roomB,
            'bedA1' => $bedA1,
            'bedA2' => $bedA2,
            'bedB1' => $bedB1,
            'igdRoom' => $igdRoom,
            'patient' => $patient,
        ];
    });
}

it('allows admission to view rooms and beds and filter by ward', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BED1', 'name' => 'RS Bed Board 1', 'subdomain' => 'bed1', 'is_active' => true]);
    $admission = createBedBoardActor($tenant, 'admission', 'adm.bed1');
    $fx = seedBedBoardFixture($tenant);

    // Tanpa filter: kedua ward & kamar tampil
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.beds.index'))
        ->assertOk()
        ->assertSee('Bangsal Mawar')
        ->assertSee('Kamar Mawar 101')
        ->assertSee('Bed Mawar 101-A')
        ->assertSee('Rp 1.500.000/malam')
        ->assertSee('Bangsal Melati')
        ->assertSee('Kamar Melati 201')
        ->assertSee('Bed Melati 201-A');

    // Filter khusus Bangsal Mawar
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.beds.index', ['ward_id' => $fx['wardA']->id]))
        ->assertOk()
        ->assertSee('Kamar Mawar 101')
        ->assertSee('Bed Mawar 101-A')
        ->assertDontSee('Kamar Melati 201')
        ->assertDontSee('Bed Melati 201-A');
});

it('escalates an active IGD encounter into a new RI encounter and occupies the selected bed atomically', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BED2', 'name' => 'RS Bed Board 2', 'subdomain' => 'bed2', 'is_active' => true]);
    $admission = createBedBoardActor($tenant, 'admission', 'adm.bed2');
    $fx = seedBedBoardFixture($tenant);

    $igdEncounter = TenantContext::run($tenant->id, function () use ($fx, $admission): Encounter {
        $enc = Encounter::query()->create([
            'patient_id' => $fx['patient']->id,
            'encounter_number' => 'ENC-IGD-20261208-0001',
            'class' => FhirEncounterClass::IGD,
            'status' => FhirEncounterStatus::TRIAGED,
            'priority_code' => FhirEncounterPriority::EMERGENCY,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'location_id' => $fx['igdRoom']->id,
            'service_provider_id' => $fx['org']->id,
            'registered_by' => $admission->id,
            'admitted_at' => now()->subHour(),
            'status_history' => [['status' => 'triaged', 'period' => ['start' => now()->subHour()->toIso8601String()]]],
        ]);

        EncounterLocation::query()->create([
            'encounter_id' => $enc->id,
            'location_id' => $fx['igdRoom']->id,
            'status' => 'active',
            'started_at' => now()->subHour(),
        ]);

        return $enc;
    });

    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.beds.assign', $fx['bedA1']->id), [
            'encounter_id' => $igdEncounter->id,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'sep_number' => 'SEP-RI-2026-0001',
            'reason' => 'Observasi lanjutan rawat inap',
            'ward_id' => $fx['wardA']->id,
        ])
        ->assertRedirect(route('admission.clinical.beds.index', ['ward_id' => $fx['wardA']->id]));

    TenantContext::run($tenant->id, function () use ($igdEncounter, $fx): void {
        $source = Encounter::query()->findOrFail($igdEncounter->id);
        expect($source->status)->toBe(FhirEncounterStatus::FINISHED)
            ->and($source->discharge_disposition)->toBe('admitted_inpatient')
            ->and($source->discharged_at)->not->toBeNull();

        $riEncounter = Encounter::query()
            ->where('patient_id', $fx['patient']->id)
            ->where('class', FhirEncounterClass::RI->value)
            ->first();

        expect($riEncounter)->not->toBeNull()
            ->and($riEncounter->status)->toBe(FhirEncounterStatus::IN_PROGRESS)
            ->and($riEncounter->location_id)->toBe($fx['bedA1']->id)
            ->and($riEncounter->admission_source)->toBe('igd')
            ->and($riEncounter->sep_number)->toBe('SEP-RI-2026-0001');

        $bed = Location::query()->findOrFail($fx['bedA1']->id);
        expect($bed->operational_status)->toBe(FhirLocationOperationalStatus::OCCUPIED)
            ->and($bed->status)->toBe('occupied');
    });

    // Papan bed kini menampilkan Siti Aminah pada Bed Mawar 101-A
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.beds.index', ['ward_id' => $fx['wardA']->id]))
        ->assertOk()
        ->assertSee('Siti Aminah')
        ->assertSee('RM-000101');
});

it('transfers an active RI encounter to another unoccupied bed and moves old bed to housekeeping', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BED3', 'name' => 'RS Bed Board 3', 'subdomain' => 'bed3', 'is_active' => true]);
    $admission = createBedBoardActor($tenant, 'admission', 'adm.bed3');
    $fx = seedBedBoardFixture($tenant);

    $riEncounter = TenantContext::run($tenant->id, function () use ($fx, $admission): Encounter {
        $fx['bedA1']->forceFill([
            'operational_status' => FhirLocationOperationalStatus::OCCUPIED,
            'status' => 'occupied',
        ])->save();

        $enc = Encounter::query()->create([
            'patient_id' => $fx['patient']->id,
            'encounter_number' => 'ENC-RI-20261208-0001',
            'class' => FhirEncounterClass::RI,
            'status' => FhirEncounterStatus::IN_PROGRESS,
            'priority_code' => FhirEncounterPriority::ROUTINE,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'location_id' => $fx['bedA1']->id,
            'service_provider_id' => $fx['org']->id,
            'registered_by' => $admission->id,
            'admitted_at' => now()->subDay(),
            'status_history' => [['status' => 'in-progress', 'period' => ['start' => now()->subDay()->toIso8601String()]]],
        ]);

        EncounterLocation::query()->create([
            'encounter_id' => $enc->id,
            'location_id' => $fx['bedA1']->id,
            'status' => 'active',
            'started_at' => now()->subDay(),
        ]);

        return $enc;
    });

    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.beds.assign', $fx['bedB1']->id), [
            'encounter_id' => $riEncounter->id,
            'reason' => 'Pindah kelas sesuai permintaan keluarga',
        ])
        ->assertRedirect(route('admission.clinical.beds.index'));

    TenantContext::run($tenant->id, function () use ($riEncounter, $fx): void {
        $updated = Encounter::query()->findOrFail($riEncounter->id);
        expect($updated->location_id)->toBe($fx['bedB1']->id);

        $oldBed = Location::query()->findOrFail($fx['bedA1']->id);
        $newBed = Location::query()->findOrFail($fx['bedB1']->id);

        expect($oldBed->operational_status)->toBe(FhirLocationOperationalStatus::HOUSEKEEPING)
            ->and($newBed->operational_status)->toBe(FhirLocationOperationalStatus::OCCUPIED);
    });
});

it('allows admission to mark a housekeeping bed as ready (H -> U) and rejects non-housekeeping beds', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BED4', 'name' => 'RS Bed Board 4', 'subdomain' => 'bed4', 'is_active' => true]);
    $admission = createBedBoardActor($tenant, 'admission', 'adm.bed4');
    $fx = seedBedBoardFixture($tenant);

    // bedA2 berstatus Housekeeping (H) -> berhasil jadi U
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.beds.mark-ready', $fx['bedA2']->id))
        ->assertRedirect(route('admission.clinical.beds.index'));

    TenantContext::run($tenant->id, function () use ($fx): void {
        $bed = Location::query()->findOrFail($fx['bedA2']->id);
        expect($bed->operational_status)->toBe(FhirLocationOperationalStatus::UNOCCUPIED)
            ->and($bed->status)->toBe('available');
    });

    // bedA1 sudah U (bukan H) -> ditolak validasi
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.beds.mark-ready', $fx['bedA1']->id))
        ->assertSessionHasErrors('bed_id');
});

it('rejects assigning to a non-unoccupied bed or a finished encounter', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-BED5', 'name' => 'RS Bed Board 5', 'subdomain' => 'bed5', 'is_active' => true]);
    $admission = createBedBoardActor($tenant, 'admission', 'adm.bed5');
    $fx = seedBedBoardFixture($tenant);

    [$activeIgd, $finishedIgd] = TenantContext::run($tenant->id, function () use ($fx, $admission): array {
        $active = Encounter::query()->create([
            'patient_id' => $fx['patient']->id,
            'encounter_number' => 'ENC-IGD-20261208-0002',
            'class' => FhirEncounterClass::IGD,
            'status' => FhirEncounterStatus::ARRIVED,
            'priority_code' => FhirEncounterPriority::EMERGENCY,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'location_id' => $fx['igdRoom']->id,
            'service_provider_id' => $fx['org']->id,
            'registered_by' => $admission->id,
            'admitted_at' => now(),
        ]);

        $finished = Encounter::query()->create([
            'patient_id' => $fx['patient']->id,
            'encounter_number' => 'ENC-IGD-20261208-0003',
            'class' => FhirEncounterClass::IGD,
            'status' => FhirEncounterStatus::FINISHED,
            'priority_code' => FhirEncounterPriority::ROUTINE,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'location_id' => $fx['igdRoom']->id,
            'service_provider_id' => $fx['org']->id,
            'registered_by' => $admission->id,
            'admitted_at' => now()->subDays(2),
            'discharged_at' => now()->subDay(),
        ]);

        return [$active, $finished];
    });

    // bedA2 berstatus Housekeeping (H), bukan U -> ditolak
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.beds.assign', $fx['bedA2']->id), [
            'encounter_id' => $activeIgd->id,
        ])
        ->assertSessionHasErrors('location_id');

    // Encounter finished -> ditolak
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.beds.assign', $fx['bedA1']->id), [
            'encounter_id' => $finishedIgd->id,
        ])
        ->assertSessionHasErrors('encounter_id');
});

it('enforces admission-only RBAC and multi-tenant RLS isolation on bed management', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-BEDA', 'name' => 'RS Bed A', 'subdomain' => 'beda', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-BEDB', 'name' => 'RS Bed B', 'subdomain' => 'bedb', 'is_active' => true]);

    $fxA = seedBedBoardFixture($tenantA);
    $fxB = seedBedBoardFixture($tenantB);

    $admB = createBedBoardActor($tenantB, 'admission', 'adm.bedb');
    $dokterA = createBedBoardActor($tenantA, 'dokter', 'dr.beda');
    $adminA = createBedBoardActor($tenantA, 'admin', 'admin.beda');

    // Non-admission ditolak 403
    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admission.clinical.beds.index'))
        ->assertForbidden();

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->patch(route('admission.clinical.beds.mark-ready', $fxA['bedA2']->id))
        ->assertForbidden();

    // Tenant B tidak bisa menempatkan encounter-nya ke bed milik Tenant A
    $igdB = TenantContext::run($tenantB->id, function () use ($fxB, $admB): Encounter {
        return Encounter::query()->create([
            'patient_id' => $fxB['patient']->id,
            'encounter_number' => 'ENC-IGD-B-0001',
            'class' => FhirEncounterClass::IGD,
            'status' => FhirEncounterStatus::ARRIVED,
            'priority_code' => FhirEncounterPriority::EMERGENCY,
            'dpjp_practitioner_id' => $fxB['dpjp']->id,
            'location_id' => $fxB['igdRoom']->id,
            'service_provider_id' => $fxB['org']->id,
            'registered_by' => $admB->id,
            'admitted_at' => now(),
        ]);
    });

    $this->actingAs($admB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admission.clinical.beds.assign', $fxA['bedA1']->id), [
            'encounter_id' => $igdB->id,
        ])
        ->assertSessionHasErrors('location_id');
});

it('builds cascading Ward -> Room -> Bed transfer hierarchy and marks full rooms and full wards', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-TRFWD', 'name' => 'RS Transfer Ward', 'subdomain' => 'trfwd', 'is_active' => true]);
    $admission = createBedBoardActor($tenant, 'admission', 'adm.trfwd');
    $fx = seedBedBoardFixture($tenant);

    // Isi bedA1 (bedA2 sudah Housekeeping H), sehingga Room A & Ward A semuanya FULL (0 tersedia),
    // sedangkan Room B & Ward B masih memiliki bedB1 tersedia (U).
    $riEncounter = TenantContext::run($tenant->id, function () use ($fx, $admission): Encounter {
        $fx['bedA1']->forceFill([
            'operational_status' => FhirLocationOperationalStatus::OCCUPIED,
            'status' => 'occupied',
        ])->save();

        return Encounter::query()->create([
            'patient_id' => $fx['patient']->id,
            'encounter_number' => 'ENC-RI-20261208-0099',
            'class' => FhirEncounterClass::RI,
            'status' => FhirEncounterStatus::IN_PROGRESS,
            'priority_code' => FhirEncounterPriority::ROUTINE,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'location_id' => $fx['bedA1']->id,
            'service_provider_id' => $fx['org']->id,
            'registered_by' => $admission->id,
            'admitted_at' => now(),
        ]);
    });

    $response = $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.encounters.show', $riEncounter))
        ->assertOk()
        ->assertSee('1. Pilih Ward / Bangsal')
        ->assertSee('2. Pilih Ruangan')
        ->assertSee('3. Pilih Bed Tujuan');

    /** @var array<int, array<string, mixed>> $hierarchy */
    $hierarchy = $response->viewData('transferWardHierarchy');
    $byCode = collect($hierarchy)->keyBy('code');

    expect($byCode['WD-MAWAR']['is_full'])->toBeTrue()
        ->and($byCode['WD-MAWAR']['available_beds'])->toBe(0)
        ->and($byCode['WD-MAWAR']['rooms'][0]['is_full'])->toBeTrue()
        ->and($byCode['WD-MELATI']['is_full'])->toBeFalse()
        ->and($byCode['WD-MELATI']['available_beds'])->toBe(1)
        ->and($byCode['WD-MELATI']['rooms'][0]['is_full'])->toBeFalse()
        ->and($byCode['WD-MELATI']['rooms'][0]['beds'][0]['is_available'])->toBeTrue();
});

it('enforces single encounter_class per ward (RJ, RI, IGD) and blocks cross-class patient placement', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-WCLS', 'name' => 'RS Ward Class', 'subdomain' => 'wcls', 'is_active' => true]);
    $admin = createBedBoardActor($tenant, 'admin', 'admin.wcls');
    $admission = createBedBoardActor($tenant, 'admission', 'adm.wcls');
    $fx = seedBedBoardFixture($tenant);

    // Admin menetapkan Ward Mawar = RI, Ward Melati = IGD, dan menolak encounter_class pada Room (non-wa)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $fx['wardA']), [
            'organization_id' => $fx['org']->id,
            'code' => $fx['wardA']->code,
            'name' => $fx['wardA']->name,
            'physical_type' => 'wa',
            'encounter_class' => 'RI',
            'operational_status' => 'U',
            'fhir_status' => 'active',
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $fx['wardB']), [
            'organization_id' => $fx['org']->id,
            'code' => $fx['wardB']->code,
            'name' => $fx['wardB']->name,
            'physical_type' => 'wa',
            'encounter_class' => 'IGD',
            'operational_status' => 'U',
            'fhir_status' => 'active',
        ])
        ->assertRedirect();

    // Menetapkan encounter_class pada Room (ro) ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.locations.update', $fx['roomA']), [
            'organization_id' => $fx['org']->id,
            'parent_id' => $fx['wardA']->id,
            'code' => $fx['roomA']->code,
            'name' => $fx['roomA']->name,
            'physical_type' => 'ro',
            'encounter_class' => 'RI',
            'operational_status' => 'U',
            'fhir_status' => 'active',
        ])
        ->assertSessionHasErrors('encounter_class');

    $igdEncounter = TenantContext::run($tenant->id, function () use ($fx, $admission): Encounter {
        return Encounter::query()->create([
            'patient_id' => $fx['patient']->id,
            'encounter_number' => 'ENC-IGD-WCLS-0001',
            'class' => FhirEncounterClass::IGD,
            'status' => FhirEncounterStatus::TRIAGED,
            'priority_code' => FhirEncounterPriority::EMERGENCY,
            'dpjp_practitioner_id' => $fx['dpjp']->id,
            'location_id' => $fx['igdRoom']->id,
            'service_provider_id' => $fx['org']->id,
            'registered_by' => $admission->id,
            'admitted_at' => now(),
        ]);
    });

    // Pasien IGD DITOLAK masuk ke bed di Ward RI (bedA1) via Bed Board
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.beds.assign', $fx['bedA1']->id), [
            'encounter_id' => $igdEncounter->id,
        ])
        ->assertSessionHasErrors('encounter_id');

    // Pasien IGD DITOLAK transfer ke bed di Ward RI (bedA1) via detail encounter
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.encounters.transfer-location', $igdEncounter), [
            'location_id' => $fx['bedA1']->id,
        ])
        ->assertSessionHasErrors('location_id');

    // Transfer hierarchy pada detail encounter IGD HANYA menampilkan Ward IGD (WD-MELATI), bukan Ward RI (WD-MAWAR)
    $showResponse = $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.encounters.show', $igdEncounter))
        ->assertOk();

    $wardCodes = collect($showResponse->viewData('transferWardHierarchy'))->pluck('code')->all();
    expect($wardCodes)->toBe(['WD-MELATI']);

    // Pasien IGD BERHASIL masuk ke bed di Ward IGD (bedB1) dan bed berubah U -> O
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.beds.assign', $fx['bedB1']->id), [
            'encounter_id' => $igdEncounter->id,
        ])
        ->assertRedirect(route('admission.clinical.beds.index'));

    TenantContext::run($tenant->id, function () use ($igdEncounter, $fx): void {
        $enc = Encounter::query()->findOrFail($igdEncounter->id);
        $bed = Location::query()->findOrFail($fx['bedB1']->id);

        expect($enc->location_id)->toBe($fx['bedB1']->id)
            ->and($enc->class)->toBe(FhirEncounterClass::IGD)
            ->and($bed->operational_status)->toBe(FhirLocationOperationalStatus::OCCUPIED);
    });
});
