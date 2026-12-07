<?php

declare(strict_types=1);

use App\Modules\Clinical\Domain\Enums\EncounterCareStage;
use App\Modules\Clinical\Domain\Enums\FhirAppointmentStatus;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Models\Appointment;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\Observation;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\ScheduleSlot;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Str;

function createEncounterActor(Tenant $tenant, string $roleName, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleName, $username): User {
        $role = Role::query()->firstOrCreate(['code' => $roleName], ['name' => ucfirst($roleName)]);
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
 * @return array{
 *   org: Organization,
 *   poli: Location,
 *   igdRoom: Location,
 *   bed1: Location,
 *   bed2: Location,
 *   doctor: Practitioner,
 *   nurse: Practitioner,
 *   payer: Payer,
 *   slot1: ScheduleSlot,
 *   slot2: ScheduleSlot,
 *   patient1: Patient,
 *   patient2: Patient,
 * }
 */
function setupEncounterMasterFixture(Tenant $tenant, ?string $nurseUserId = null): array
{
    return TenantContext::run($tenant->id, function () use ($nurseUserId): array {
        $org = Organization::query()->create([
            'code' => 'ORG-RS',
            'type_code' => 'prov',
            'name' => 'RS Umum Demo',
            'fhir_id' => 'org-rs-demo',
            'is_active' => true,
        ]);

        $poli = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'POLI-UMUM',
            'name' => 'Poliklinik Umum',
            'physical_type' => FhirLocationPhysicalType::RO,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
            'fhir_id' => 'loc-poli-umum',
        ]);

        $igdRoom = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'IGD-01',
            'name' => 'Ruang Triase & Tindakan IGD',
            'physical_type' => FhirLocationPhysicalType::RO,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $bed1 = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'RI-BED-01',
            'name' => 'Bed 01 Bangsal Melati',
            'physical_type' => FhirLocationPhysicalType::BD,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $bed2 = Location::query()->create([
            'organization_id' => $org->id,
            'code' => 'RI-BED-02',
            'name' => 'Bed 02 Bangsal Melati',
            'physical_type' => FhirLocationPhysicalType::BD,
            'fhir_status' => 'active',
            'operational_status' => FhirLocationOperationalStatus::UNOCCUPIED,
            'status' => 'available',
        ]);

        $profDoc = Profession::query()->create(['code' => 'DOKTER', 'name' => 'Dokter', 'is_clinical' => true]);
        $profNurse = Profession::query()->create(['code' => 'PERAWAT', 'name' => 'Perawat', 'is_clinical' => true]);

        $doctor = Practitioner::query()->create([
            'profession_id' => $profDoc->id,
            'full_name' => 'dr. Andi Pratama, Sp.PD',
            'specialty' => 'Penyakit Dalam',
            'ihs_practitioner_id' => 'prac-andi-01',
            'is_active' => true,
        ]);

        $nurse = Practitioner::query()->create([
            'user_id' => $nurseUserId,
            'profession_id' => $profNurse->id,
            'full_name' => 'Ns. Siti Aminah, S.Kep',
            'ihs_practitioner_id' => 'prac-siti-01',
            'is_active' => true,
        ]);

        $pracRole = PractitionerRole::query()->create([
            'practitioner_id' => $doctor->id,
            'organization_id' => $org->id,
            'is_active' => true,
        ]);

        $schedule = Schedule::query()->create([
            'practitioner_role_id' => $pracRole->id,
            'location_id' => $poli->id,
            'day_of_week' => 1,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
            'quota' => 20,
            'is_active' => true,
        ]);

        $slot1 = ScheduleSlot::query()->create([
            'schedule_id' => $schedule->id,
            'start_at' => now()->addHour(),
            'end_at' => now()->addHours(2),
            'status' => 'free',
        ]);

        $slot2 = ScheduleSlot::query()->create([
            'schedule_id' => $schedule->id,
            'start_at' => now()->addHours(2),
            'end_at' => now()->addHours(3),
            'status' => 'free',
        ]);

        $payer = Payer::query()->create([
            'code' => 'BPJS',
            'name' => 'BPJS Kesehatan',
            'type' => 'bpjs',
            'is_active' => true,
        ]);

        $patient1 = Patient::query()->create([
            'mrn' => 'RM-ENC-001',
            'full_name' => 'Budi Santoso',
            'gender' => 'male',
            'birth_date' => '1988-04-12',
            'ihs_patient_id' => 'pat-budi-01',
        ]);

        $patient2 = Patient::query()->create([
            'mrn' => 'RM-ENC-002',
            'full_name' => 'Rina Kartika',
            'gender' => 'female',
            'birth_date' => '1992-09-21',
        ]);

        return compact(
            'org', 'poli', 'igdRoom', 'bed1', 'bed2', 'doctor', 'nurse', 'payer', 'slot1', 'slot2', 'patient1', 'patient2',
        );
    });
}

it('supports outpatient slot booking, check-in to RJ encounter, nurse-first workflow, doctor exam, and FHIR R4 JSON', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-ENC-RJ', 'name' => 'RS Encounter RJ', 'subdomain' => 'encrj', 'is_active' => true]);
    $admission = createEncounterActor($tenant, 'admission', 'adm.rj');
    $perawat = createEncounterActor($tenant, 'perawat', 'ns.rj');
    $dokter = createEncounterActor($tenant, 'dokter', 'dr.rj');

    $fx = setupEncounterMasterFixture($tenant, $perawat->id);

    // 1. Booking slot poli
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.appointments.store'), [
            'patient_id' => $fx['patient1']->id,
            'schedule_slot_id' => $fx['slot1']->id,
            'payer_id' => $fx['payer']->id,
            'reason_text' => 'Demam 3 hari',
        ])
        ->assertRedirect(route('admission.clinical.appointments.index'));

    $appointment = TenantContext::run($tenant->id, fn () => Appointment::query()->firstOrFail());
    $slot1 = TenantContext::run($tenant->id, fn () => ScheduleSlot::query()->findOrFail($fx['slot1']->id));

    expect($appointment->status)->toBe(FhirAppointmentStatus::BOOKED)
        ->and($appointment->queue_number)->toStartWith('RJ-')
        ->and($slot1->status)->toBe('busy');

    // 2. Double-booking slot yang sama ditolak
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.appointments.store'), [
            'patient_id' => $fx['patient2']->id,
            'schedule_slot_id' => $fx['slot1']->id,
        ])
        ->assertSessionHasErrors('schedule_slot_id');

    // 3. Check-in appointment -> otomatis buat Encounter RJ (status: arrived, care_stage: waiting_nurse)
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.appointments.check-in', $appointment), [
            'sep_number' => 'SEP-2026-0001',
        ])
        ->assertRedirect();

    $encounter = TenantContext::run($tenant->id, fn () => Encounter::query()->where('appointment_id', $appointment->id)->firstOrFail());
    expect($encounter->status)->toBe(FhirEncounterStatus::ARRIVED)
        ->and($encounter->care_stage)->toBe(EncounterCareStage::WAITING_NURSE)
        ->and($encounter->queue_number)->toBe($appointment->queue_number);

    // 4. RJ tidak boleh memakai status triaged (khusus IGD)
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.encounters.update-status', $encounter), [
            'status' => 'triaged',
        ])
        ->assertSessionHasErrors('status');

    // 5. Perawat melihat antrean, memulai pemeriksaan perawat, lalu mengarahkan ke dokter
    $this->actingAs($perawat)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('perawat.clinical.encounters.index'))
        ->assertOk()
        ->assertSee($encounter->encounter_number);

    $this->actingAs($perawat)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('perawat.clinical.encounters.update-stage', $encounter), [
            'care_stage' => 'nurse_assessment',
        ])
        ->assertRedirect(route('perawat.clinical.observations.index', $encounter));

    $this->actingAs($perawat)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('perawat.clinical.encounters.update-stage', $encounter), [
            'care_stage' => 'waiting_doctor',
        ])
        ->assertRedirect(route('perawat.clinical.encounters.index'));

    // 6. Dokter melihat antrean, memulai pemeriksaan dokter, lalu menyelesaikan kunjungan
    $this->actingAs($dokter)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.index'))
        ->assertOk()
        ->assertSee($encounter->encounter_number);

    $this->actingAs($dokter)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('dokter.clinical.encounters.update-stage', $encounter), [
            'care_stage' => 'doctor_exam',
        ])
        ->assertRedirect(route('dokter.clinical.encounters.show', $encounter));

    $this->actingAs($dokter)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('dokter.clinical.encounters.update-stage', $encounter), [
            'care_stage' => 'completed',
            'discharge_disposition' => 'home',
        ])
        ->assertRedirect(route('dokter.clinical.encounters.index'));

    // 7. Verifikasi endpoint application/fhir+json (zero null fields, ATND + SPRF participants, appointment array)
    $fhirResponse = $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('clinical.encounters.fhir', $encounter))
        ->assertOk();

    expect($fhirResponse->headers->get('Content-Type'))->toContain('application/fhir+json');
    $json = $fhirResponse->json();

    expect($json['resourceType'])->toBe('Encounter')
        ->and($json['status'])->toBe('finished')
        ->and($json['class']['code'])->toBe('AMB')
        ->and($json['subject']['reference'])->toBe('Patient/pat-budi-01')
        ->and($json['appointment'][0]['reference'])->toBe('Appointment/'.$appointment->id)
        ->and($json['hospitalization']['dischargeDisposition']['coding'][0]['code'])->toBe('home')
        ->and($json['period']['end'])->not->toBeNull()
        ->and(collect($json['participant'])->pluck('type.0.coding.0.code')->all())->toContain('ATND', 'SPRF');

    // 8. Pembatalan slot kedua mengembalikan slot ke free
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.appointments.store'), [
            'patient_id' => $fx['patient2']->id,
            'schedule_slot_id' => $fx['slot2']->id,
        ])
        ->assertRedirect();

    $appt2 = TenantContext::run($tenant->id, fn () => Appointment::query()->where('schedule_slot_id', $fx['slot2']->id)->firstOrFail());

    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.appointments.cancel', $appt2), [
            'cancel_reason' => 'Pasien menjadwalkan ulang',
        ])
        ->assertRedirect();

    $slot2 = TenantContext::run($tenant->id, fn () => ScheduleSlot::query()->findOrFail($fx['slot2']->id));
    expect($slot2->status)->toBe('free');
});

it('supports IGD triage workflow and RI bed occupancy, transfer, discharge, and cancel guards', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-ENC-RI', 'name' => 'RS Encounter RI', 'subdomain' => 'encri', 'is_active' => true]);
    $admission = createEncounterActor($tenant, 'admission', 'adm.ri');
    $perawat = createEncounterActor($tenant, 'perawat', 'ns.ri');

    $fx = setupEncounterMasterFixture($tenant, $perawat->id);

    // 1. IGD: arrived -> triaged (diizinkan untuk IGD)
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.encounters.store'), [
            'patient_id' => $fx['patient1']->id,
            'class' => 'IGD',
            'dpjp_practitioner_id' => $fx['doctor']->id,
            'location_id' => $fx['igdRoom']->id,
            'priority_code' => 'EM',
        ])
        ->assertRedirect();

    $igdEnc = TenantContext::run($tenant->id, fn () => Encounter::query()->where('class', 'IGD')->firstOrFail());
    expect($igdEnc->care_stage)->toBe(EncounterCareStage::WAITING_TRIAGE);

    $this->actingAs($perawat)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('perawat.clinical.encounters.update-stage', $igdEnc), [
            'care_stage' => 'triage',
        ])
        ->assertRedirect(route('perawat.clinical.observations.index', $igdEnc));

    $igdEnc = TenantContext::run($tenant->id, fn () => Encounter::query()->findOrFail($igdEnc->id));
    expect($igdEnc->status)->toBe(FhirEncounterStatus::TRIAGED);

    // 2. RI: Admission ke Bed 1 -> Bed 1 berubah U -> O
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.encounters.store'), [
            'patient_id' => $fx['patient1']->id,
            'class' => 'RI',
            'dpjp_practitioner_id' => $fx['doctor']->id,
            'location_id' => $fx['bed1']->id,
            'admission_source' => 'igd_transfer',
        ])
        ->assertRedirect();

    $riEnc = TenantContext::run($tenant->id, fn () => Encounter::query()->where('class', 'RI')->firstOrFail());
    $bed1 = TenantContext::run($tenant->id, fn () => Location::query()->findOrFail($fx['bed1']->id));
    expect($bed1->operational_status)->toBe(FhirLocationOperationalStatus::OCCUPIED)
        ->and(array_key_exists('end', $riEnc->fhir_payload['period']))->toBeFalse();

    // 3. Pasien 2 tidak bisa masuk ke Bed 1 yang sudah Occupied
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.encounters.store'), [
            'patient_id' => $fx['patient2']->id,
            'class' => 'RI',
            'dpjp_practitioner_id' => $fx['doctor']->id,
            'location_id' => $fx['bed1']->id,
        ])
        ->assertSessionHasErrors('location_id');

    // 4. Pasien 1 tidak boleh punya dua RI aktif sekaligus
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.encounters.store'), [
            'patient_id' => $fx['patient1']->id,
            'class' => 'RI',
            'dpjp_practitioner_id' => $fx['doctor']->id,
            'location_id' => $fx['bed2']->id,
        ])
        ->assertSessionHasErrors('patient_id');

    // 5. Halaman detail menampilkan modal Transfer Lokasi / Bed & Ganti DPJP untuk kunjungan aktif
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.encounters.show', $riEnc))
        ->assertOk()
        ->assertSee('transfer-location-modal-title')
        ->assertSee('update-dpjp-modal-title');

    // Transfer Bed 1 -> Bed 2 (Bed 1 -> H Housekeeping, Bed 2 -> O Occupied)
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.clinical.encounters.transfer-location', $riEnc), [
            'location_id' => $fx['bed2']->id,
            'reason' => 'Pindah kelas kamar',
        ])
        ->assertRedirect(route('admission.clinical.encounters.show', $riEnc));

    $bed1After = TenantContext::run($tenant->id, fn () => Location::query()->findOrFail($fx['bed1']->id));
    $bed2After = TenantContext::run($tenant->id, fn () => Location::query()->findOrFail($fx['bed2']->id));
    expect($bed1After->operational_status)->toBe(FhirLocationOperationalStatus::HOUSEKEEPING)
        ->and($bed2After->operational_status)->toBe(FhirLocationOperationalStatus::OCCUPIED);

    // 6. Mulai in-progress, tambah observasi -> pembatalan wajib ditolak
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.encounters.update-status', $riEnc), [
            'status' => 'in-progress',
        ])
        ->assertRedirect();

    TenantContext::run($tenant->id, function () use ($riEnc, $fx): void {
        Observation::query()->create([
            'encounter_id' => $riEnc->id,
            'patient_id' => $fx['patient1']->id,
            'loinc_code' => '8867-4',
            'display_name' => 'Heart Rate',
            'value_numeric' => 80,
            'unit' => '/min',
            'interpretation' => 'normal',
            'effective_at' => now(),
        ]);
    });

    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.encounters.update-status', $riEnc), [
            'status' => 'cancelled',
            'cancel_reason' => 'Salah input',
        ])
        ->assertSessionHasErrors('status');

    // 7. Discharge (finished) -> Bed 2 menjadi Housekeeping (H), status terminal tidak bisa kembali in-progress
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.encounters.update-status', $riEnc), [
            'status' => 'finished',
            'discharge_disposition' => 'home',
        ])
        ->assertRedirect();

    $bed2Discharged = TenantContext::run($tenant->id, fn () => Location::query()->findOrFail($fx['bed2']->id));
    expect($bed2Discharged->operational_status)->toBe(FhirLocationOperationalStatus::HOUSEKEEPING);

    // Kunjungan terminal tidak menampilkan modal Transfer Bed maupun Ganti DPJP
    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.clinical.encounters.show', $riEnc))
        ->assertOk()
        ->assertDontSee('transfer-location-modal-title')
        ->assertDontSee('update-dpjp-modal-title');

    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admission.clinical.encounters.update-status', $riEnc), [
            'status' => 'in-progress',
        ])
        ->assertSessionHasErrors('status');
});

it('enforces admission role authorization and multi-tenant isolation for encounters and appointments', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-ENC-A', 'name' => 'RS A', 'subdomain' => 'enca', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-ENC-B', 'name' => 'RS B', 'subdomain' => 'encb', 'is_active' => true]);

    $admissionA = createEncounterActor($tenantA, 'admission', 'adm.a');
    $dokterA = createEncounterActor($tenantA, 'dokter', 'dr.a');
    $admissionB = createEncounterActor($tenantB, 'admission', 'adm.b');

    $fxA = setupEncounterMasterFixture($tenantA);
    $fxB = setupEncounterMasterFixture($tenantB);

    // Non-admission role ditolak 403
    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admission.clinical.encounters.index'))
        ->assertForbidden();

    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admission.clinical.appointments.index'))
        ->assertForbidden();

    // Admission A buat encounter di Tenant A
    $this->actingAs($admissionA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admission.clinical.encounters.store'), [
            'patient_id' => $fxA['patient1']->id,
            'class' => 'RJ',
            'dpjp_practitioner_id' => $fxA['doctor']->id,
            'location_id' => $fxA['poli']->id,
        ])
        ->assertRedirect();

    $encA = TenantContext::run($tenantA->id, fn () => Encounter::query()->firstOrFail());

    // Admission B tidak bisa melihat encounter Tenant A (404 karena global tenant scope)
    $this->actingAs($admissionB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admission.clinical.encounters.show', $encA))
        ->assertNotFound();

    // Admission B tidak bisa mendaftarkan kunjungan memakai lokasi / dokter Tenant A
    $this->actingAs($admissionB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admission.clinical.encounters.store'), [
            'patient_id' => $fxB['patient1']->id,
            'class' => 'RJ',
            'dpjp_practitioner_id' => $fxA['doctor']->id,
            'location_id' => $fxB['poli']->id,
        ])
        ->assertSessionHasErrors('dpjp_practitioner_id');
});
