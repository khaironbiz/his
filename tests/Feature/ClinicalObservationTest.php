<?php

declare(strict_types=1);

use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\Observation;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Modules\Patient\Models\Patient;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

function setupClinicalActor(Tenant $tenant, string $roleCode, string $username): User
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

it('allows nurse to record LOINC observation, flags critical SpO2, and logs FHIR provenance', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-OBS', 'name' => 'RS Observasi', 'subdomain' => 'obs', 'is_active' => true]);
    $nurse = setupClinicalActor($tenant, 'perawat', 'ns.rina');

    $encounter = TenantContext::run($tenant->id, function (): Encounter {
        $patient = Patient::query()->create(['mrn' => 'RM-1001', 'full_name' => 'Pasien Uji', 'gender' => 'female']);

        return Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-1001', 'class' => 'IGD']);
    });

    $this->actingAs($nurse)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('perawat.clinical.observations.store', $encounter), [
            'loinc_code' => '59408-5',
            'value_numeric' => 88,
        ])
        ->assertRedirect(route('perawat.clinical.observations.index', $encounter));

    TenantContext::run($tenant->id, function () use ($encounter, $tenant): void {
        $obs = Observation::query()->where('encounter_id', $encounter->id)->first();
        expect($obs)->not->toBeNull()
            ->and($obs->interpretation)->toBe('critical')
            ->and($obs->unit)->toBe('%');

        $provExists = DB::table(SchemaTable::name('audit.provenances'))
            ->where('tenant_id', $tenant->id)
            ->where('activity_code', 'CREATE_OBSERVATION')
            ->exists();
        expect($provExists)->toBeTrue();
    });
});

it('forbids non-clinical cashier role from accessing clinical observations', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-OBS2', 'name' => 'RS Observasi 2', 'subdomain' => 'obs2', 'is_active' => true]);
    $cashier = setupClinicalActor($tenant, 'kasir', 'kasir.andi');

    $encounter = TenantContext::run($tenant->id, function (): Encounter {
        $patient = Patient::query()->create(['mrn' => 'RM-2001', 'full_name' => 'Pasien Kasir', 'gender' => 'male']);

        return Encounter::query()->create(['patient_id' => $patient->id, 'encounter_number' => 'ENC-2001', 'class' => 'RJ']);
    });

    $this->actingAs($cashier)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('perawat.clinical.observations.index', $encounter))
        ->assertForbidden();
});
