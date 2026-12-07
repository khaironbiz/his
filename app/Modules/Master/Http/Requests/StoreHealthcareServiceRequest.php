<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveHealthcareServiceDto;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceCategory;
use App\Modules\Master\Domain\Enums\FhirHealthcareServiceType;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreHealthcareServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var HealthcareService|null $current */
        $current = $this->route('healthcareService');

        return [
            'organization_id' => ['nullable', 'uuid', Rule::exists(Organization::class, 'id')->where('tenant_id', $tenantId)],
            'code' => [
                'required',
                'string',
                'max:48',
                Rule::unique(HealthcareService::class, 'code')
                    ->where('tenant_id', $tenantId)
                    ->ignore($current?->id),
            ],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', Rule::enum(FhirHealthcareServiceCategory::class)],
            'fhir_id' => ['nullable', 'string', 'max:64'],
            'service_type_code' => ['nullable', 'string', 'max:32'],
            'service_type_display' => ['nullable', 'string', 'max:180'],
            'specialty_code' => ['nullable', 'string', 'max:32'],
            'specialty_display' => ['nullable', 'string', 'max:180'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'extra_details' => ['nullable', 'string', 'max:2000'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:180'],
            'appointment_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => ['uuid', Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId)],
            'available_days' => ['nullable', 'array'],
            'available_days.*' => ['string', Rule::in(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])],
            'available_all_day' => ['nullable', 'boolean'],
            'available_start_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'available_end_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
        ];
    }

    public function toDto(): SaveHealthcareServiceDto
    {
        $v = $this->validated();

        $serviceTypeCode = isset($v['service_type_code']) && trim((string) $v['service_type_code']) !== ''
            ? trim((string) $v['service_type_code'])
            : null;

        $presetType = $serviceTypeCode !== null ? FhirHealthcareServiceType::tryFrom($serviceTypeCode) : null;

        $serviceTypeDisplay = isset($v['service_type_display']) && trim((string) $v['service_type_display']) !== ''
            ? trim((string) $v['service_type_display'])
            : $presetType?->display();

        $specialtyCode = isset($v['specialty_code']) && trim((string) $v['specialty_code']) !== ''
            ? trim((string) $v['specialty_code'])
            : $presetType?->defaultSnomedSpecialtyCode();

        $specialtyDisplay = isset($v['specialty_display']) && trim((string) $v['specialty_display']) !== ''
            ? trim((string) $v['specialty_display'])
            : ($specialtyCode !== null && $specialtyCode === $presetType?->defaultSnomedSpecialtyCode()
                ? $presetType->defaultSnomedSpecialtyDisplay()
                : null);

        $availableTimes = [];
        $days = array_values(array_unique($v['available_days'] ?? []));
        $allDay = (bool) ($v['available_all_day'] ?? false);

        if ($days !== []) {
            $slot = [
                'daysOfWeek' => $days,
                'allDay' => $allDay,
            ];

            if (! $allDay) {
                $start = $this->normalizeFhirTime($v['available_start_time'] ?? null);
                $end = $this->normalizeFhirTime($v['available_end_time'] ?? null);
                if ($start !== null) {
                    $slot['availableStartTime'] = $start;
                }
                if ($end !== null) {
                    $slot['availableEndTime'] = $end;
                }
            }

            $availableTimes[] = $slot;
        }

        return new SaveHealthcareServiceDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            category: FhirHealthcareServiceCategory::from((string) $v['category']),
            organizationId: $v['organization_id'] ?? null,
            fhirId: isset($v['fhir_id']) && trim((string) $v['fhir_id']) !== '' ? trim((string) $v['fhir_id']) : null,
            serviceTypeCode: $serviceTypeCode,
            serviceTypeDisplay: $serviceTypeDisplay,
            specialtyCode: $specialtyCode,
            specialtyDisplay: $specialtyDisplay,
            comment: isset($v['comment']) && trim((string) $v['comment']) !== '' ? trim((string) $v['comment']) : null,
            extraDetails: isset($v['extra_details']) && trim((string) $v['extra_details']) !== '' ? trim((string) $v['extra_details']) : null,
            phone: isset($v['phone']) && trim((string) $v['phone']) !== '' ? trim((string) $v['phone']) : null,
            email: isset($v['email']) && trim((string) $v['email']) !== '' ? trim((string) $v['email']) : null,
            appointmentRequired: (bool) ($v['appointment_required'] ?? false),
            locationIds: array_values(array_unique($v['location_ids'] ?? [])),
            availableTimes: $availableTimes,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
        );
    }

    private function normalizeFhirTime(?string $time): ?string
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        $trimmed = trim($time);

        return strlen($trimmed) === 5 ? $trimmed.':00' : $trimmed;
    }
}
