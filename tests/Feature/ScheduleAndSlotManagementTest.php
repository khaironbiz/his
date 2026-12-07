<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\ScheduleSlot;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Str;

function createScheduleActor(Tenant $tenant, string $roleCode, string $username): User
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

/**
 * @return array{doctor: Practitioner, poli: Location}
 */
function setupScheduleMasterData(Tenant $tenant): array
{
    return TenantContext::run($tenant->id, function (): array {
        $org = Organization::query()->create([
            'code' => 'ORG-POLI',
            'type_code' => 'dept',
            'name' => 'Instalasi Rawat Jalan',
            'is_active' => true,
        ]);

        $poli = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'POLI-INT',
            'name' => 'Poliklinik Penyakit Dalam',
            'physical_type' => FhirLocationPhysicalType::RO,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-poli-int',
        ]);

        $prof = Profession::query()->create(['code' => 'DOKTER', 'name' => 'Dokter', 'is_clinical' => true]);

        $doctor = Practitioner::query()->create([
            'profession_id' => $prof->id,
            'full_name' => 'dr. Hendra Wijaya, Sp.PD',
            'ihs_practitioner_id' => 'prac-hendra-01',
            'is_active' => true,
        ]);

        return compact('doctor', 'poli');
    });
}

it('allows admin to manage schedules, auto-generate slots idempotently, block doctor leave, and serve FHIR R4 Schedule & Slot JSON', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-SCH-1', 'name' => 'RS Jadwal 1', 'subdomain' => 'sch1', 'is_active' => true]);
    $admin = createScheduleActor($tenant, 'admin', 'admin.sch');
    $fx = setupScheduleMasterData($tenant);

    // Cari hari Senin mendatang agar deterministik
    $nextMonday = Carbon::now()->next(Carbon::MONDAY);

    // 1. Admin buat jadwal praktik Senin 08:00-10:00, durasi 30 menit, kuota 4 -> menghasilkan 4 slot
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.schedules.store'), [
            'practitioner_id' => $fx['doctor']->id,
            'location_id' => $fx['poli']->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'quota' => 4,
            'slot_duration_minutes' => 30,
            'comment' => 'Poli Pagi',
        ])
        ->assertRedirect(route('admin.master.schedules.index'));

    $schedule = TenantContext::run($tenant->id, fn () => Schedule::query()->firstOrFail());

    // 2. Jadwal bertabrakan pada hari & jam sama ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.schedules.store'), [
            'practitioner_id' => $fx['doctor']->id,
            'location_id' => $fx['poli']->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'quota' => 4,
            'slot_duration_minutes' => 30,
        ])
        ->assertSessionHasErrors('start_time');

    // 3. Verifikasi FHIR R4 Schedule JSON
    $scheduleFhir = $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.schedules.fhir', $schedule))
        ->assertOk();

    expect($scheduleFhir->headers->get('Content-Type'))->toContain('application/fhir+json')
        ->and($scheduleFhir->json('resourceType'))->toBe('Schedule')
        ->and($scheduleFhir->json('active'))->toBeTrue()
        ->and($scheduleFhir->json('actor.0.reference'))->toBe('Practitioner/prac-hendra-01')
        ->and($scheduleFhir->json('actor.1.reference'))->toBe('Location/loc-poli-int');

    // 4. Auto-generate slot mingguan (7 hari mulai Senin) -> 4 slot terbuat
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.schedules.generate-slots'), [
            'schedule_id' => $schedule->id,
            'start_date' => $nextMonday->toDateString(),
            'end_date' => $nextMonday->copy()->addDays(6)->toDateString(),
        ])
        ->assertRedirect(route('admin.master.schedules.index'));

    $slots = TenantContext::run($tenant->id, fn () => ScheduleSlot::query()->orderBy('start_at')->get());
    expect($slots)->toHaveCount(4)
        ->and($slots->first()->status)->toBe('free');

    // 5. Generate ulang pada rentang sama bersifat idempoten (tetap 4 slot, tidak duplikat)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.schedules.generate-slots'), [
            'schedule_id' => $schedule->id,
            'start_date' => $nextMonday->toDateString(),
            'end_date' => $nextMonday->copy()->addDays(6)->toDateString(),
        ])
        ->assertRedirect(route('admin.master.schedules.index'));

    expect(TenantContext::run($tenant->id, fn () => ScheduleSlot::query()->count()))->toBe(4);

    // 6. Toggle blokir 1 slot (free -> blocked -> free) + cek FHIR Slot JSON
    $firstSlot = $slots[0];
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.slots.toggle-block', $firstSlot), [
            'block_reason' => 'Rapat Komite Medis',
        ])
        ->assertRedirect(route('admin.master.schedules.index'));

    $slotFhir = $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.slots.fhir', $firstSlot))
        ->assertOk();

    expect($slotFhir->headers->get('Content-Type'))->toContain('application/fhir+json')
        ->and($slotFhir->json('resourceType'))->toBe('Slot')
        ->and($slotFhir->json('status'))->toBe('busy-unavailable')
        ->and($slotFhir->json('comment'))->toBe('Rapat Komite Medis');

    // Buka kembali slot pertama
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.slots.toggle-block', $firstSlot))
        ->assertRedirect();

    // 7. Tandai slot kedua sebagai `busy` (sudah dipesan pasien) -> blokir tunggal ditolak, dan blokir cuti massal hanya memblokir slot `free`
    $busySlot = $slots[1];
    TenantContext::run($tenant->id, fn () => $busySlot->update(['status' => 'busy']));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.slots.toggle-block', $busySlot), [
            'block_reason' => 'Coba blokir busy',
        ])
        ->assertSessionHasErrors('slot');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.schedules.block-leave'), [
            'practitioner_id' => $fx['doctor']->id,
            'start_date' => $nextMonday->toDateString(),
            'end_date' => $nextMonday->toDateString(),
            'reason' => 'Cuti Tahunan Dokter',
        ])
        ->assertRedirect(route('admin.master.schedules.index'));

    $refreshed = TenantContext::run($tenant->id, fn () => ScheduleSlot::query()->orderBy('start_at')->get());
    expect($refreshed->where('status', 'blocked'))->toHaveCount(3)
        ->and($refreshed->where('status', 'busy'))->toHaveCount(1)
        ->and($refreshed->first()->block_reason)->toBe('Cuti Tahunan Dokter');
});

it('forbids non-admin roles and isolates schedules and slots strictly per tenant', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-SCH-A', 'name' => 'RS Sch A', 'subdomain' => 'scha', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-SCH-B', 'name' => 'RS Sch B', 'subdomain' => 'schb', 'is_active' => true]);

    $adminA = createScheduleActor($tenantA, 'admin', 'admin.scha');
    $admissionA = createScheduleActor($tenantA, 'admission', 'adm.scha');
    $adminB = createScheduleActor($tenantB, 'admin', 'admin.schb');

    $fxA = setupScheduleMasterData($tenantA);
    $fxB = setupScheduleMasterData($tenantB);

    // Non-admin ditolak 403
    $this->actingAs($admissionA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.schedules.index'))
        ->assertForbidden();

    // Admin A buat jadwal
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.schedules.store'), [
            'practitioner_id' => $fxA['doctor']->id,
            'location_id' => $fxA['poli']->id,
            'day_of_week' => 2,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'quota' => 4,
            'slot_duration_minutes' => 30,
        ])
        ->assertRedirect();

    $scheduleA = TenantContext::run($tenantA->id, fn () => Schedule::query()->firstOrFail());

    // Admin B tidak dapat mengakses FHIR Schedule Tenant A (404) atau membuat jadwal memakai dokter Tenant A
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.schedules.fhir', $scheduleA))
        ->assertNotFound();

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.schedules.store'), [
            'practitioner_id' => $fxA['doctor']->id,
            'location_id' => $fxB['poli']->id,
            'day_of_week' => 2,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'quota' => 4,
            'slot_duration_minutes' => 30,
        ])
        ->assertSessionHasErrors('practitioner_id');
});
