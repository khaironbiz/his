<?php

declare(strict_types=1);

namespace App\Modules\Patient\Http\Requests;

use App\Modules\IAM\Models\User;
use App\Modules\Patient\Domain\DTOs\RegisterPatientDto;
use App\Modules\Patient\Domain\Enums\KemenkesCodebook;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegisterPatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admission') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();

        return [
            'user_id' => ['nullable', 'uuid', Rule::exists(User::class, 'id')->where('tenant_id', $tenantId)],
            'full_name' => ['required', 'string', 'max:180'],
            'mother_name' => ['nullable', 'string', 'max:180'],
            'gender' => ['required', 'in:male,female,other,unknown'],
            'birth_place' => ['nullable', 'string', 'max:120'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'nik' => ['nullable', 'digits:16'],
            'mother_nik' => ['nullable', 'digits:16', 'required_if:is_newborn,1,true'],
            'bpjs_number' => ['nullable', 'string', 'max:32'],
            'religion_code' => ['nullable', Rule::in(array_keys(KemenkesCodebook::RELIGIONS))],
            'marital_status_code' => ['nullable', Rule::in(array_keys(KemenkesCodebook::MARITAL_STATUSES))],
            'education_code' => ['nullable', Rule::in(array_keys(KemenkesCodebook::EDUCATIONS))],
            'occupation_code' => ['nullable', Rule::in(array_keys(KemenkesCodebook::OCCUPATIONS))],
            'ethnicity' => ['nullable', 'string', 'max:64'],
            'language_code' => ['nullable', 'string', 'max:16'],
            'citizenship' => ['nullable', 'in:WNI,WNA'],
            'country_code' => ['nullable', 'string', 'max:8'],

            'ktp_address_line' => ['nullable', 'string', 'max:255'],
            'ktp_rt' => ['nullable', 'string', 'max:8'],
            'ktp_rw' => ['nullable', 'string', 'max:8'],
            'ktp_village_code' => ['nullable', 'string', 'max:16'],
            'ktp_district_code' => ['nullable', 'string', 'max:16'],
            'ktp_city_code' => ['nullable', 'string', 'max:16'],
            'ktp_province_code' => ['nullable', 'string', 'max:16'],
            'ktp_postal_code' => ['nullable', 'string', 'max:10'],

            'domicile_same_as_ktp' => ['nullable', 'boolean'],
            'domicile_address_line' => ['nullable', 'string', 'max:255'],
            'domicile_rt' => ['nullable', 'string', 'max:8'],
            'domicile_rw' => ['nullable', 'string', 'max:8'],
            'domicile_village_code' => ['nullable', 'string', 'max:16'],
            'domicile_district_code' => ['nullable', 'string', 'max:16'],
            'domicile_city_code' => ['nullable', 'string', 'max:16'],
            'domicile_province_code' => ['nullable', 'string', 'max:16'],
            'domicile_postal_code' => ['nullable', 'string', 'max:10'],

            'mobile_phone' => ['nullable', 'string', 'max:32'],
            'home_phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:180'],

            'is_newborn' => ['nullable', 'boolean'],
            'multiple_birth_order' => ['nullable', 'integer', 'min:1', 'max:10'],
            'is_unknown_identity' => ['nullable', 'boolean'],

            'emergency_contact_name' => ['nullable', 'string', 'max:160'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:48'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function toDto(): RegisterPatientDto
    {
        $v = $this->validated();

        return new RegisterPatientDto(
            fullName: trim((string) $v['full_name']),
            gender: (string) $v['gender'],
            registeredByUserId: (string) $this->user()->id,
            userId: $v['user_id'] ?? null,
            motherName: $v['mother_name'] ?? null,
            birthPlace: $v['birth_place'] ?? null,
            birthDate: $v['birth_date'] ?? null,
            nik: $v['nik'] ?? null,
            motherNik: $v['mother_nik'] ?? null,
            bpjsNumber: $v['bpjs_number'] ?? null,
            religionCode: $v['religion_code'] ?? null,
            maritalStatusCode: $v['marital_status_code'] ?? null,
            educationCode: $v['education_code'] ?? null,
            occupationCode: $v['occupation_code'] ?? null,
            ethnicity: $v['ethnicity'] ?? null,
            languageCode: $v['language_code'] ?? 'id',
            citizenship: $v['citizenship'] ?? 'WNI',
            countryCode: strtoupper((string) ($v['country_code'] ?? 'ID')),
            ktpAddressLine: $v['ktp_address_line'] ?? null,
            ktpRt: $v['ktp_rt'] ?? null,
            ktpRw: $v['ktp_rw'] ?? null,
            ktpVillageCode: $v['ktp_village_code'] ?? null,
            ktpDistrictCode: $v['ktp_district_code'] ?? null,
            ktpCityCode: $v['ktp_city_code'] ?? null,
            ktpProvinceCode: $v['ktp_province_code'] ?? null,
            ktpPostalCode: $v['ktp_postal_code'] ?? null,
            domicileSameAsKtp: array_key_exists('domicile_same_as_ktp', $v) ? (bool) $v['domicile_same_as_ktp'] : true,
            domicileAddressLine: $v['domicile_address_line'] ?? null,
            domicileRt: $v['domicile_rt'] ?? null,
            domicileRw: $v['domicile_rw'] ?? null,
            domicileVillageCode: $v['domicile_village_code'] ?? null,
            domicileDistrictCode: $v['domicile_district_code'] ?? null,
            domicileCityCode: $v['domicile_city_code'] ?? null,
            domicileProvinceCode: $v['domicile_province_code'] ?? null,
            domicilePostalCode: $v['domicile_postal_code'] ?? null,
            mobilePhone: $v['mobile_phone'] ?? null,
            homePhone: $v['home_phone'] ?? null,
            email: $v['email'] ?? null,
            isNewborn: (bool) ($v['is_newborn'] ?? false),
            multipleBirthOrder: isset($v['multiple_birth_order']) ? (int) $v['multiple_birth_order'] : null,
            isUnknownIdentity: (bool) ($v['is_unknown_identity'] ?? false),
            emergencyContactName: $v['emergency_contact_name'] ?? null,
            emergencyContactRelationship: $v['emergency_contact_relationship'] ?? null,
            emergencyContactPhone: $v['emergency_contact_phone'] ?? null,
        );
    }
}
