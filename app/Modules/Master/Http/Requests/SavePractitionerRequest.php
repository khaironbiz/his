<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\DTOs\SavePractitionerDto;
use App\Modules\Master\Domain\Enums\PractitionerEmploymentType;
use App\Modules\Master\Models\Profession;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePractitionerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();

        return [
            'profession_id' => [
                'required',
                'uuid',
                Rule::exists(Profession::class, 'id')->where('tenant_id', $tenantId),
            ],
            'user_id' => [
                'nullable',
                'uuid',
                Rule::exists(User::class, 'id')->where('tenant_id', $tenantId),
            ],
            'full_name' => ['required', 'string', 'max:180'],
            'prefix_title' => ['nullable', 'string', 'max:32'],
            'suffix_title' => ['nullable', 'string', 'max:64'],
            'nik' => ['nullable', 'regex:/^\d{16}$/'],
            'clear_nik' => ['nullable', 'boolean'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other', 'unknown'])],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:180'],
            'str_number' => ['nullable', 'string', 'max:64'],
            'str_issued_at' => ['nullable', 'date'],
            'str_valid_until' => ['nullable', 'date', 'after_or_equal:str_issued_at'],
            'str_is_lifetime' => ['nullable', 'boolean'],
            'sip_number' => ['nullable', 'string', 'max:64'],
            'sip_issued_at' => ['nullable', 'date'],
            'sip_valid_until' => ['nullable', 'date', 'after_or_equal:sip_issued_at'],
            'ihs_practitioner_id' => ['nullable', 'string', 'max:64'],
            'bpjs_dpjp_code' => ['nullable', 'string', 'max:32'],
            'specialty' => ['nullable', 'string', 'max:120'],
            'specialty_code' => ['nullable', 'string', 'max:64'],
            'employment_type' => ['nullable', Rule::in(PractitionerEmploymentType::values())],
            'is_active' => ['nullable', 'boolean'],
            'fhir_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function toDto(): SavePractitionerDto
    {
        return new SavePractitionerDto(
            professionId: (string) $this->string('profession_id'),
            fullName: (string) $this->string('full_name'),
            userId: $this->filled('user_id') ? $this->string('user_id')->toString() : null,
            prefixTitle: $this->filled('prefix_title') ? $this->string('prefix_title')->toString() : null,
            suffixTitle: $this->filled('suffix_title') ? $this->string('suffix_title')->toString() : null,
            nik: $this->filled('nik') ? $this->string('nik')->toString() : null,
            clearNik: $this->boolean('clear_nik'),
            gender: $this->filled('gender') ? $this->string('gender')->toString() : null,
            birthDate: $this->filled('birth_date') ? $this->string('birth_date')->toString() : null,
            phone: $this->filled('phone') ? $this->string('phone')->toString() : null,
            email: $this->filled('email') ? $this->string('email')->toString() : null,
            strNumber: $this->filled('str_number') ? $this->string('str_number')->toString() : null,
            strIssuedAt: $this->filled('str_issued_at') ? $this->string('str_issued_at')->toString() : null,
            strValidUntil: $this->filled('str_valid_until') ? $this->string('str_valid_until')->toString() : null,
            strIsLifetime: $this->boolean('str_is_lifetime'),
            sipNumber: $this->filled('sip_number') ? $this->string('sip_number')->toString() : null,
            sipIssuedAt: $this->filled('sip_issued_at') ? $this->string('sip_issued_at')->toString() : null,
            sipValidUntil: $this->filled('sip_valid_until') ? $this->string('sip_valid_until')->toString() : null,
            ihsPractitionerId: $this->filled('ihs_practitioner_id') ? $this->string('ihs_practitioner_id')->toString() : null,
            bpjsDpjpCode: $this->filled('bpjs_dpjp_code') ? $this->string('bpjs_dpjp_code')->toString() : null,
            specialty: $this->filled('specialty') ? $this->string('specialty')->toString() : null,
            specialtyCode: $this->filled('specialty_code') ? $this->string('specialty_code')->toString() : null,
            employmentType: PractitionerEmploymentType::tryFrom((string) $this->input('employment_type', 'permanent'))
                ?? PractitionerEmploymentType::PERMANENT,
            isActive: $this->has('is_active') ? $this->boolean('is_active') : true,
            fhirId: $this->filled('fhir_id') ? $this->string('fhir_id')->toString() : null,
        );
    }
}
