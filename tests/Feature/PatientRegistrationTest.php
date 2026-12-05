<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Domain\Events\PatientRegistered;
use App\Modules\Patient\Models\Patient;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

it('allows admission role to register a patient with sequential MRN, encrypted NIK, provenance, audit log, and event', function (): void {
    Event::fake([PatientRegistered::class]);

    $tenant = Tenant::query()->create(['code' => 'RS-ADM', 'name' => 'RS Admisi', 'subdomain' => 'adm', 'is_active' => true]);
    $admissionUser = setupClinicalActor($tenant, 'admission', 'adm.putri');

    $this->actingAs($admissionUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'Dewi Lestari',
            'gender' => 'female',
            'birth_date' => '1992-08-17',
            'nik' => '3201015708920001',
            'bpjs_number' => '0001234567890',
            'emergency_contact_name' => 'Budi Lestari',
            'emergency_contact_relationship' => 'Suami',
            'emergency_contact_phone' => '081234567890',
        ])
        ->assertRedirect(route('admission.patient.registrations.index'));

    TenantContext::run($tenant->id, function () use ($tenant): void {
        $patient = Patient::query()->with(['identifiers', 'contacts'])->firstOrFail();

        expect($patient->mrn)->toStartWith('RM-'.now()->format('Ym').'-000001')
            ->and($patient->full_name)->toBe('Dewi Lestari')
            ->and($patient->nik_encrypted)->not->toBe('3201015708920001')
            ->and(Crypt::decryptString($patient->nik_encrypted))->toBe('3201015708920001')
            ->and($patient->identifiers)->toHaveCount(2)
            ->and($patient->contacts)->toHaveCount(1);

        expect(DB::table(SchemaTable::name('audit.provenances'))
            ->where('tenant_id', $tenant->id)
            ->where('activity_code', 'REGISTER_PATIENT')
            ->exists())->toBeTrue();

        expect(DB::table(SchemaTable::name('audit.audit_events'))
            ->where('tenant_id', $tenant->id)
            ->where('event_type', 'patient.registered')
            ->exists())->toBeTrue();
    });

    Event::assertDispatched(PatientRegistered::class);

    // Duplicate NIK in the same tenant is rejected
    $this->actingAs($admissionUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'Duplikat NIK',
            'gender' => 'female',
            'nik' => '3201015708920001',
        ])
        ->assertSessionHasErrors('nik');
});

it('strictly forbids non-admission roles (including admin, dokter, perawat, apoteker, kasir) from registering patients', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-NO-'.strtoupper($roleCode),
        'name' => 'RS RBAC '.$roleCode,
        'subdomain' => 'no-'.$roleCode,
        'is_active' => true,
    ]);
    $actor = setupClinicalActor($tenant, $roleCode, 'user.'.$roleCode);

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admission.patient.registrations.index'))
        ->assertForbidden();

    $this->actingAs($actor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'Pasien Tidak Sah',
            'gender' => 'male',
        ])
        ->assertForbidden();
})->with(['admin', 'dokter', 'perawat', 'apoteker', 'kasir', 'akuntansi']);

it('isolates registered patients strictly between Tenant A and Tenant B', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-PAT-A', 'name' => 'RS A', 'subdomain' => 'pat-a', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-PAT-B', 'name' => 'RS B', 'subdomain' => 'pat-b', 'is_active' => true]);

    $admA = setupClinicalActor($tenantA, 'admission', 'adm.a');
    $admB = setupClinicalActor($tenantB, 'admission', 'adm.b');

    $this->actingAs($admA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'Pasien Eksklusif RS A',
            'gender' => 'male',
            'nik' => '3201011101900009',
        ])
        ->assertRedirect(route('admission.patient.registrations.index'));

    // Switch to a fresh browser session for Tenant B (separate hospital)
    $this->flushSession();

    // Tenant B cannot see Tenant A's patient
    $this->actingAs($admB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admission.patient.registrations.index'))
        ->assertOk()
        ->assertDontSee('Pasien Eksklusif RS A');

    // Tenant B can register the same NIK independently in its own hospital
    $this->actingAs($admB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'Pasien RS B',
            'gender' => 'male',
            'nik' => '3201011101900009',
        ])
        ->assertRedirect(route('admission.patient.registrations.index'));
});

it('stores full Kemenkes RME demographics, Kemendagri address, optional user_id link, and builds SATUSEHAT FHIR payload', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-KMK', 'name' => 'RS Kemenkes', 'subdomain' => 'kmk', 'is_active' => true]);
    $admissionUser = setupClinicalActor($tenant, 'admission', 'adm.kmk');
    $staffUser = setupClinicalActor($tenant, 'dokter', 'dr.pasien');

    $this->actingAs($admissionUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'user_id' => $staffUser->id,
            'full_name' => 'dr. Rina Wijaya',
            'mother_name' => 'Kartini Wijaya',
            'gender' => 'female',
            'birth_place' => 'Bandung',
            'birth_date' => '1988-04-21',
            'nik' => '3273016104880002',
            'religion_code' => '1',
            'marital_status_code' => '2',
            'education_code' => '7',
            'occupation_code' => '4',
            'ethnicity' => 'Sunda',
            'language_code' => 'id',
            'citizenship' => 'WNI',
            'ktp_address_line' => 'Jl. Merdeka No. 10',
            'ktp_rt' => '003',
            'ktp_rw' => '005',
            'ktp_province_code' => '32',
            'ktp_city_code' => '3273',
            'ktp_district_code' => '327301',
            'ktp_village_code' => '3273011001',
            'ktp_postal_code' => '40111',
            'domicile_same_as_ktp' => true,
            'mobile_phone' => '081299998888',
            'email' => 'rina.wijaya@example.test',
        ])
        ->assertRedirect(route('admission.patient.registrations.index'));

    TenantContext::run($tenant->id, function () use ($staffUser): void {
        $patient = Patient::query()->firstOrFail();

        expect($patient->user_id)->toBe($staffUser->id)
            ->and($patient->mother_name)->toBe('Kartini Wijaya')
            ->and($patient->birth_place)->toBe('Bandung')
            ->and($patient->religion_code)->toBe('1')
            ->and($patient->marital_status_code)->toBe('2')
            ->and($patient->domicile_address_line)->toBe('Jl. Merdeka No. 10')
            ->and($patient->domicile_village_code)->toBe('3273011001')
            ->and(data_get($patient->fhir_payload, 'resourceType'))->toBe('Patient')
            ->and(data_get($patient->fhir_payload, 'maritalStatus.coding.0.code'))->toBe('M')
            ->and(data_get($patient->fhir_payload, 'address.0.extension.0.url'))->toBe('https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode');
    });
});

it('requires mother_nik for newborn registration and supports unknown IGD patient (Mr. X)', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-NB', 'name' => 'RS Newborn', 'subdomain' => 'nb', 'is_active' => true]);
    $admissionUser = setupClinicalActor($tenant, 'admission', 'adm.nb');

    // Newborn without mother_nik fails validation
    $this->actingAs($admissionUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'By. Ny. Sari',
            'gender' => 'male',
            'is_newborn' => true,
        ])
        ->assertSessionHasErrors('mother_nik');

    // Newborn with mother_nik succeeds and writes nik-ibu identifier
    $this->actingAs($admissionUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'By. Ny. Sari',
            'mother_name' => 'Sari Indah',
            'gender' => 'male',
            'birth_date' => now()->toDateString(),
            'is_newborn' => true,
            'mother_nik' => '3201015505950003',
            'multiple_birth_order' => 1,
        ])
        ->assertRedirect(route('admission.patient.registrations.index'));

    // Unknown emergency patient (Mr. X) succeeds without NIK or mother_name
    $this->actingAs($admissionUser)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admission.patient.registrations.store'), [
            'full_name' => 'Tn. X (IGD)',
            'gender' => 'unknown',
            'is_unknown_identity' => true,
        ])
        ->assertRedirect(route('admission.patient.registrations.index'));

    TenantContext::run($tenant->id, function (): void {
        $newborn = Patient::query()->with('identifiers')->where('is_newborn', true)->firstOrFail();
        expect($newborn->identifiers->where('system', 'nik-ibu'))->toHaveCount(1)
            ->and(data_get($newborn->fhir_payload, 'multipleBirthInteger'))->toBe(1);

        $mrX = Patient::query()->where('is_unknown_identity', true)->firstOrFail();
        expect($mrX->full_name)->toBe('Tn. X (IGD)');
    });
});
