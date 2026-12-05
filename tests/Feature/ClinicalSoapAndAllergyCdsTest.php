<?php

declare(strict_types=1);

use App\Modules\Clinical\Models\AllergyIntolerance;
use App\Modules\Clinical\Models\ClinicalNote;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\Observation;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Modules\Pharmacy\Models\Medication;
use App\Shared\Support\TenantContext;

it('allows doctor to record DPPT-verified SOAP note and renders allergy banner in encounter workspace', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-SOAP', 'name' => 'RS SOAP', 'subdomain' => 'soap', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.hendra');

    $encounter = TenantContext::run($tenant->id, function (): Encounter {
        $patient = Patient::query()->create(['mrn' => 'RM-3001', 'full_name' => 'Siti Aminah', 'gender' => 'female']);
        AllergyIntolerance::query()->create([
            'patient_id' => $patient->id,
            'substance_code' => 'PENICILLIN',
            'substance_name' => 'Penisilin',
            'criticality' => 'high',
            'reaction' => 'Anafilaksis',
            'clinical_status' => 'active',
        ]);

        return Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-3001', 'class' => 'RJ']);
    });

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.clinical.soap.store', $encounter), [
            'subjective' => 'Demam sejak 2 hari',
            'objective' => 'Suhu 38.5 C',
            'assessment' => 'Suspek ISPA',
            'plan' => 'Paracetamol 3x500mg, observasi',
        ])
        ->assertRedirect(route('dokter.clinical.encounters.show', $encounter));

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.show', $encounter))
        ->assertOk()
        ->assertSee('ALERGI AKTIF (CDS)')
        ->assertSee('Penisilin')
        ->assertSee('Suspek ISPA')
        ->assertSee('+ Tambah SOAP (CPPT)')
        ->assertSee($doctor->name)
        ->assertSee('Dokter')
        ->assertSee('Detail CPPT (SOAP)');

    TenantContext::run($tenant->id, function () use ($encounter, $doctor): void {
        $note = ClinicalNote::query()->where('encounter_id', $encounter->id)->first();
        expect($note)->not->toBeNull()
            ->and($note->verified_by_dpjp_id)->toBe($doctor->id);
    });
});

it('blocks prescribing medication conflicting with active patient allergy via Allergy CDS', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-CDS', 'name' => 'RS CDS', 'subdomain' => 'cds', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.maya');

    [$encounter, $patient, $amoxicillin] = TenantContext::run($tenant->id, function (): array {
        $patient = Patient::query()->create(['mrn' => 'RM-4001', 'full_name' => 'Ahmad Fauzi', 'gender' => 'male']);
        AllergyIntolerance::query()->create([
            'patient_id' => $patient->id,
            'substance_code' => 'PENICILLIN',
            'substance_name' => 'Penisilin',
            'criticality' => 'high',
            'reaction' => 'Syok anafilaksis',
            'clinical_status' => 'active',
        ]);
        $encounter = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-4001', 'class' => 'IGD']);
        $med = Medication::query()->create([
            'name' => 'Amoxicillin 500mg',
            'substance_code' => 'PENICILLIN',
            'is_high_alert' => false,
        ]);

        return [$encounter, $patient, $med];
    });

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.pharmacy.prescriptions.store'), [
            'encounter_id' => $encounter->id,
            'patient_id' => $patient->id,
            'items' => [
                ['medication_id' => $amoxicillin->id, 'qty' => 10, 'frequency' => '3x1'],
            ],
        ])
        ->assertSessionHasErrors('items');
});

it('shows only the latest reading per vital sign LOINC code without duplicates in doctor encounter workspace', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-VITAL', 'name' => 'RS Vital', 'subdomain' => 'vital', 'is_active' => true]);
    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.vital');

    $encounter = TenantContext::run($tenant->id, function () use ($doctor): Encounter {
        $patient = Patient::query()->create(['mrn' => 'RM-5001', 'full_name' => 'Budi Hartono', 'gender' => 'male']);
        $enc = Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-5001', 'class' => 'RI']);

        // Older SpO2 reading
        Observation::query()->create([
            'encounter_id' => $enc->id,
            'patient_id' => $patient->id,
            'loinc_code' => '59408-5',
            'display_name' => 'Saturasi Oksigen (SpO2)',
            'value_numeric' => 91,
            'unit' => '%',
            'interpretation' => 'LL',
            'recorded_by' => $doctor->id,
            'effective_at' => now()->subHours(2),
        ]);

        // Newer SpO2 reading (should be the ONLY SpO2 shown)
        Observation::query()->create([
            'encounter_id' => $enc->id,
            'patient_id' => $patient->id,
            'loinc_code' => '59408-5',
            'display_name' => 'Saturasi Oksigen (SpO2)',
            'value_numeric' => 98,
            'unit' => '%',
            'interpretation' => 'N',
            'recorded_by' => $doctor->id,
            'effective_at' => now()->subMinutes(10),
        ]);

        // Older Temperature reading
        Observation::query()->create([
            'encounter_id' => $enc->id,
            'patient_id' => $patient->id,
            'loinc_code' => '8310-5',
            'display_name' => 'Suhu Tubuh',
            'value_numeric' => 39.2,
            'unit' => 'C',
            'interpretation' => 'H',
            'recorded_by' => $doctor->id,
            'effective_at' => now()->subHours(3),
        ]);

        // Newer Temperature reading (should be the ONLY Temperature shown)
        Observation::query()->create([
            'encounter_id' => $enc->id,
            'patient_id' => $patient->id,
            'loinc_code' => '8310-5',
            'display_name' => 'Suhu Tubuh',
            'value_numeric' => 36.7,
            'unit' => 'C',
            'interpretation' => 'N',
            'recorded_by' => $doctor->id,
            'effective_at' => now()->subMinutes(5),
        ]);

        return $enc;
    });

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.show', $encounter))
        ->assertOk()
        ->assertSee('98 %')
        ->assertSee('36.7 C')
        ->assertDontSee('91 %')
        ->assertDontSee('39.2 C');
});

it('allows nurse (perawat) to view CPPT menu, view CPPT list, and create unverified CPPT SOAP notes', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-NRS-CPPT', 'name' => 'RS Nurse CPPT', 'subdomain' => 'nrs-cppt', 'is_active' => true]);
    $nurse = setupClinicalActor($tenant, 'perawat', 'ns.rina');
    $cashier = setupClinicalActor($tenant, 'kasir', 'kasir.cppt');

    $encounter = TenantContext::run($tenant->id, function (): Encounter {
        $patient = Patient::query()->create(['mrn' => 'RM-6001', 'full_name' => 'Dewi Sartika', 'gender' => 'female']);

        return Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-6001', 'class' => 'RI']);
    });

    // 1. Nurse sees CPPT menu in sidebar & can open CPPT page
    $this->actingAs($nurse)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.show', $encounter))
        ->assertOk()
        ->assertSee('CPPT SOAP &amp; Alergi', false)
        ->assertSee('+ Tambah SOAP (CPPT)');

    // 2. Nurse creates a CPPT SOAP note
    $this->actingAs($nurse)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.clinical.soap.store', $encounter), [
            'subjective' => 'Pasien mengeluh nyeri luka operasi skala 4/10',
            'objective' => 'TD 120/80 mmHg, Nadi 84x/mnt, luka bersih tidak rembes',
            'assessment' => 'Nyeri akut b.d agen pencedera fisik',
            'plan' => 'Observasi TTV tiap 4 jam, kolaborasi analgesik dengan DPJP',
        ])
        ->assertRedirect(route('dokter.clinical.encounters.show', $encounter));

    // 3. Created CPPT belongs to nurse and is NOT auto-verified as DPJP
    $nurseNote = TenantContext::run($tenant->id, fn () => ClinicalNote::query()->where('encounter_id', $encounter->id)->firstOrFail());
    expect($nurseNote->author_id)->toBe($nurse->id)
        ->and($nurseNote->verified_by_dpjp_id)->toBeNull();

    // 4. Unverified nurse CPPT generates HL7 FHIR R4 Composition with status `preliminary` & 4 LOINC SOAP sections
    $this->actingAs($nurse)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.notes.fhir', $nurseNote))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/fhir+json')
        ->assertJsonPath('resourceType', 'Composition')
        ->assertJsonPath('status', 'preliminary')
        ->assertJsonPath('type.coding.0.code', '11506-3')
        ->assertJsonCount(1, 'attester')
        ->assertJsonPath('attester.0.mode', 'professional')
        ->assertJsonPath('section.0.code.coding.0.code', '61150-9')
        ->assertJsonPath('section.1.code.coding.0.code', '61149-1')
        ->assertJsonPath('section.2.code.coding.0.code', '51848-0')
        ->assertJsonPath('section.3.code.coding.0.code', '18776-5');

    // 5. Nurse CANNOT self-verify as DPJP (403), while Doctor CAN verify DPJP -> FHIR status becomes `final`
    $this->actingAs($nurse)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.clinical.notes.verify-dpjp', $nurseNote))
        ->assertForbidden();

    $doctor = setupClinicalActor($tenant, 'dokter', 'dr.dpjp');
    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('dokter.clinical.notes.verify-dpjp', $nurseNote))
        ->assertRedirect(route('dokter.clinical.encounters.show', $encounter));

    $this->actingAs($doctor)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.notes.fhir', $nurseNote))
        ->assertOk()
        ->assertJsonPath('status', 'final')
        ->assertJsonCount(2, 'attester')
        ->assertJsonPath('attester.1.mode', 'legal');

    // 6. Non-clinical role (kasir) remains forbidden
    $this->actingAs($cashier)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('dokter.clinical.encounters.show', $encounter))
        ->assertForbidden();
});
