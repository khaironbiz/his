<?php

declare(strict_types=1);

namespace App\Modules\Patient\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Patient\Domain\DTOs\RegisterPatientDto;
use App\Modules\Patient\Domain\Events\PatientRegistered;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Models\PatientContact;
use App\Modules\Patient\Models\PatientIdentifier;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Handles atomic new patient registration (exclusively invoked by `admission` role).
 *
 * Compliant with Kamus Data RME Kemenkes RI (KMK HK.01.07/MENKES/1423/2022) &
 * SATUSEHAT HL7 FHIR R4 Patient Profile.
 */
final class PatientRegistrationService
{
    public function __construct(
        private readonly AuditEventLoggerInterface $auditLogger,
        private readonly FhirPatientPayloadBuilder $fhirBuilder,
    ) {}

    /**
     * @throws ValidationException
     */
    public function register(RegisterPatientDto $dto): Patient
    {
        $nikHash = $dto->nik !== null && $dto->nik !== '' ? self::hashNik($dto->nik) : null;
        $motherNikHash = $dto->motherNik !== null && $dto->motherNik !== '' ? self::hashNik($dto->motherNik) : null;

        if ($nikHash !== null && Patient::query()->where('nik_hash', $nikHash)->exists()) {
            throw ValidationException::withMessages([
                'nik' => 'Pasien dengan NIK tersebut sudah terdaftar di rumah sakit ini.',
            ]);
        }

        if ($dto->userId !== null && Patient::query()->where('user_id', $dto->userId)->exists()) {
            throw ValidationException::withMessages([
                'user_id' => 'Akun user tersebut sudah tertaut dengan rekam medis pasien lain di rumah sakit ini.',
            ]);
        }

        return DB::transaction(function () use ($dto, $nikHash, $motherNikHash): Patient {
            $mrn = $this->nextMrn();
            $fhirPayload = $this->fhirBuilder->build($mrn, $dto);

            /** @var Patient $patient */
            $patient = Patient::query()->create([
                'user_id' => $dto->userId,
                'mrn' => $mrn,
                'full_name' => $dto->fullName,
                'mother_name' => $dto->motherName,
                'gender' => $dto->gender,
                'birth_place' => $dto->birthPlace,
                'birth_date' => $dto->birthDate,
                'religion_code' => $dto->religionCode,
                'marital_status_code' => $dto->maritalStatusCode,
                'education_code' => $dto->educationCode,
                'occupation_code' => $dto->occupationCode,
                'ethnicity' => $dto->ethnicity,
                'language_code' => $dto->languageCode,
                'citizenship' => $dto->citizenship,
                'country_code' => $dto->countryCode,
                'nik_encrypted' => $dto->nik ? Crypt::encryptString($dto->nik) : null,
                'nik_hash' => $nikHash,
                'mother_nik_encrypted' => $dto->motherNik ? Crypt::encryptString($dto->motherNik) : null,
                'mother_nik_hash' => $motherNikHash,
                'fhir_payload' => $fhirPayload,
                'ktp_address_line' => $dto->ktpAddressLine,
                'ktp_rt' => $dto->ktpRt,
                'ktp_rw' => $dto->ktpRw,
                'ktp_village_code' => $dto->ktpVillageCode,
                'ktp_district_code' => $dto->ktpDistrictCode,
                'ktp_city_code' => $dto->ktpCityCode,
                'ktp_province_code' => $dto->ktpProvinceCode,
                'ktp_postal_code' => $dto->ktpPostalCode,
                'domicile_same_as_ktp' => $dto->domicileSameAsKtp,
                'domicile_address_line' => $dto->domicileSameAsKtp ? $dto->ktpAddressLine : $dto->domicileAddressLine,
                'domicile_rt' => $dto->domicileSameAsKtp ? $dto->ktpRt : $dto->domicileRt,
                'domicile_rw' => $dto->domicileSameAsKtp ? $dto->ktpRw : $dto->domicileRw,
                'domicile_village_code' => $dto->domicileSameAsKtp ? $dto->ktpVillageCode : $dto->domicileVillageCode,
                'domicile_district_code' => $dto->domicileSameAsKtp ? $dto->ktpDistrictCode : $dto->domicileDistrictCode,
                'domicile_city_code' => $dto->domicileSameAsKtp ? $dto->ktpCityCode : $dto->domicileCityCode,
                'domicile_province_code' => $dto->domicileSameAsKtp ? $dto->ktpProvinceCode : $dto->domicileProvinceCode,
                'domicile_postal_code' => $dto->domicileSameAsKtp ? $dto->ktpPostalCode : $dto->domicilePostalCode,
                'mobile_phone' => $dto->mobilePhone,
                'home_phone' => $dto->homePhone,
                'email' => $dto->email,
                'is_newborn' => $dto->isNewborn,
                'multiple_birth_order' => $dto->multipleBirthOrder,
                'is_unknown_identity' => $dto->isUnknownIdentity,
            ]);

            if ($dto->nik) {
                PatientIdentifier::query()->create([
                    'patient_id' => $patient->id,
                    'system' => 'nik',
                    'value' => $dto->nik,
                ]);
            }

            if ($dto->motherNik) {
                PatientIdentifier::query()->create([
                    'patient_id' => $patient->id,
                    'system' => 'nik-ibu',
                    'value' => $dto->motherNik,
                ]);
            }

            if ($dto->bpjsNumber) {
                PatientIdentifier::query()->create([
                    'patient_id' => $patient->id,
                    'system' => 'bpjs',
                    'value' => $dto->bpjsNumber,
                ]);
            }

            if ($dto->emergencyContactName) {
                PatientContact::query()->create([
                    'patient_id' => $patient->id,
                    'relationship' => $dto->emergencyContactRelationship ?: 'keluarga',
                    'name' => $dto->emergencyContactName,
                    'phone' => $dto->emergencyContactPhone,
                ]);
            }

            $patient->recordProvenance(
                activityCode: 'REGISTER_PATIENT',
                reason: "Pendaftaran Pasien Baru ({$mrn})",
                agentId: $dto->registeredByUserId,
            );

            $this->auditLogger->log(
                eventType: 'patient.registered',
                actorUserId: $dto->registeredByUserId,
                patientId: $patient->id,
                metadata: [
                    'mrn' => $mrn,
                    'is_newborn' => $dto->isNewborn,
                    'is_unknown_identity' => $dto->isUnknownIdentity,
                ],
            );

            PatientRegistered::dispatch(
                (string) TenantContext::id(),
                $patient->id,
                $mrn,
                $dto->registeredByUserId,
            );

            return $patient->load(['identifiers', 'contacts']);
        });
    }

    public static function hashNik(string $nik): string
    {
        return hash_hmac('sha256', trim($nik), (string) config('app.key'));
    }

    private function nextMrn(): string
    {
        $tenantId = (string) TenantContext::id();
        $year = (int) now()->format('Y');
        $month = (int) now()->format('m');
        $table = SchemaTable::name('master.document_sequences');

        $seq = DB::table($table)
            ->where('tenant_id', $tenantId)
            ->where('doc_type', 'MRN')
            ->where('year', $year)
            ->where('month', $month)
            ->lockForUpdate()
            ->first();

        if ($seq === null) {
            $nextNumber = 1;
            DB::table($table)->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'doc_type' => 'MRN',
                'year' => $year,
                'month' => $month,
                'prefix' => 'RM',
                'last_number' => $nextNumber,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $nextNumber = ((int) $seq->last_number) + 1;
            DB::table($table)
                ->where('id', $seq->id)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => now(),
                ]);
        }

        return sprintf('RM-%04d%02d-%06d', $year, $month, $nextNumber);
    }
}
