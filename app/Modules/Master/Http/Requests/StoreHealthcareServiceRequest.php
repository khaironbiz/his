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
use Illuminate\Validation\Validator;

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
            'queue_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9\-]+$/'],
            'bpjs_poli_code' => ['nullable', 'string', 'max:16'],
            'bpjs_subspesialis_code' => ['nullable', 'string', 'max:16'],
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
            'sync_locations' => ['nullable', 'boolean'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => ['uuid', Rule::exists(Location::class, 'id')->where('tenant_id', $tenantId)],

            // Legacy single-block operating hours (backward compatible)
            'available_days' => ['nullable', 'array'],
            'available_days.*' => ['string', Rule::in(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])],
            'available_all_day' => ['nullable', 'boolean'],
            'available_start_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'available_end_time' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],

            // Multi-shift operating hours
            'available_times' => ['nullable', 'array'],
            'available_times.*.daysOfWeek' => ['required_with:available_times', 'array', 'min:1'],
            'available_times.*.daysOfWeek.*' => ['string', Rule::in(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])],
            'available_times.*.allDay' => ['nullable', 'boolean'],
            'available_times.*.availableStartTime' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'available_times.*.availableEndTime' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],

            // Not available periods
            'not_available' => ['nullable', 'array'],
            'not_available.*.description' => ['required_with:not_available', 'string', 'max:255'],
            'not_available.*.start' => ['nullable', 'date'],
            'not_available.*.end' => ['nullable', 'date'],
            'availability_exceptions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $blocks = $this->input('available_times');
            if (is_array($blocks)) {
                foreach ($blocks as $idx => $block) {
                    if (! is_array($block)) {
                        continue;
                    }
                    $allDay = filter_var($block['allDay'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    if (! $allDay) {
                        $start = $this->normalizeFhirTime($block['availableStartTime'] ?? null);
                        $end = $this->normalizeFhirTime($block['availableEndTime'] ?? null);
                        if ($start !== null && $end !== null && $start >= $end) {
                            $v->errors()->add("available_times.{$idx}.availableEndTime", 'Jam tutup harus lebih besar dari jam buka.');
                        }
                    }
                }
            }

            $notAvailable = $this->input('not_available');
            if (is_array($notAvailable)) {
                foreach ($notAvailable as $idx => $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $start = isset($entry['start']) ? trim((string) $entry['start']) : '';
                    $end = isset($entry['end']) ? trim((string) $entry['end']) : '';
                    if ($start !== '' && $end !== '' && $start > $end) {
                        $v->errors()->add("not_available.{$idx}.end", 'Tanggal selesai tutup harus sama atau setelah tanggal mulai.');
                    }
                }
            }
        });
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

        $availableTimes = $this->extractAvailableTimes($v);
        $notAvailable = $this->extractNotAvailable($v);

        $syncLocations = array_key_exists('sync_locations', $v)
            ? (bool) $v['sync_locations']
            : true;

        return new SaveHealthcareServiceDto(
            code: strtoupper(trim((string) $v['code'])),
            name: trim((string) $v['name']),
            category: FhirHealthcareServiceCategory::from((string) $v['category']),
            organizationId: $v['organization_id'] ?? null,
            fhirId: $this->nullableTrimmed($v['fhir_id'] ?? null),
            serviceTypeCode: $serviceTypeCode,
            serviceTypeDisplay: $serviceTypeDisplay,
            specialtyCode: $specialtyCode,
            specialtyDisplay: $specialtyDisplay,
            comment: $this->nullableTrimmed($v['comment'] ?? null),
            extraDetails: $this->nullableTrimmed($v['extra_details'] ?? null),
            phone: $this->nullableTrimmed($v['phone'] ?? null),
            email: $this->nullableTrimmed($v['email'] ?? null),
            appointmentRequired: (bool) ($v['appointment_required'] ?? false),
            locationIds: array_values(array_unique($v['location_ids'] ?? [])),
            availableTimes: $availableTimes,
            isActive: array_key_exists('is_active', $v) ? (bool) $v['is_active'] : true,
            queuePrefix: $this->nullableTrimmed($v['queue_prefix'] ?? null),
            bpjsPoliCode: $this->nullableTrimmed($v['bpjs_poli_code'] ?? null),
            bpjsSubspesialisCode: $this->nullableTrimmed($v['bpjs_subspesialis_code'] ?? null),
            notAvailable: $notAvailable,
            availabilityExceptions: $this->nullableTrimmed($v['availability_exceptions'] ?? null),
            syncLocations: $syncLocations,
        );
    }

    /**
     * @param  array<string, mixed>  $v
     * @return list<array{daysOfWeek: list<string>, allDay: bool, availableStartTime?: string, availableEndTime?: string}>
     */
    private function extractAvailableTimes(array $v): array
    {
        if (! empty($v['available_times']) && is_array($v['available_times'])) {
            $result = [];
            foreach ($v['available_times'] as $block) {
                $days = array_values(array_unique($block['daysOfWeek'] ?? []));
                if ($days === []) {
                    continue;
                }
                $allDay = (bool) ($block['allDay'] ?? false);
                $slot = [
                    'daysOfWeek' => $days,
                    'allDay' => $allDay,
                ];
                if (! $allDay) {
                    $start = $this->normalizeFhirTime($block['availableStartTime'] ?? null);
                    $end = $this->normalizeFhirTime($block['availableEndTime'] ?? null);
                    if ($start !== null) {
                        $slot['availableStartTime'] = $start;
                    }
                    if ($end !== null) {
                        $slot['availableEndTime'] = $end;
                    }
                }
                $result[] = $slot;
            }

            return $result;
        }

        // Legacy single-block format
        $days = array_values(array_unique($v['available_days'] ?? []));
        if ($days === []) {
            return [];
        }

        $allDay = (bool) ($v['available_all_day'] ?? false);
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

        return [$slot];
    }

    /**
     * @param  array<string, mixed>  $v
     * @return list<array{description: string, during?: array{start?: string, end?: string}}>
     */
    private function extractNotAvailable(array $v): array
    {
        if (empty($v['not_available']) || ! is_array($v['not_available'])) {
            return [];
        }

        $result = [];
        foreach ($v['not_available'] as $entry) {
            $description = trim((string) ($entry['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            $item = ['description' => $description];
            $during = [];
            $start = $this->nullableTrimmed($entry['start'] ?? null);
            $end = $this->nullableTrimmed($entry['end'] ?? null);
            if ($start !== null) {
                $during['start'] = $start;
            }
            if ($end !== null) {
                $during['end'] = $end;
            }
            if ($during !== []) {
                $item['during'] = $during;
            }
            $result[] = $item;
        }

        return $result;
    }

    private function normalizeFhirTime(?string $time): ?string
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        $trimmed = trim($time);

        return strlen($trimmed) === 5 ? $trimmed.':00' : $trimmed;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
