<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\CreateEncounterDto;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreEncounterRequest extends FormRequest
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
        return [
            'patient_id' => ['required', 'uuid'],
            'class' => ['required', Rule::in(array_map(static fn (FhirEncounterClass $c): string => $c->value, FhirEncounterClass::cases()))],
            'dpjp_practitioner_id' => ['required', 'uuid'],
            'location_id' => ['required', 'uuid'],
            'service_provider_id' => ['nullable', 'uuid'],
            'payer_id' => ['nullable', 'uuid'],
            'sep_number' => ['nullable', 'string', 'max:64'],
            'initial_status' => ['nullable', Rule::in([FhirEncounterStatus::PLANNED->value, FhirEncounterStatus::ARRIVED->value])],
            'priority_code' => ['nullable', Rule::in(array_map(static fn (FhirEncounterPriority $p): string => $p->value, FhirEncounterPriority::cases()))],
            'admission_source' => ['nullable', Rule::in(['self', 'referral', 'igd_transfer', 'outpatient_transfer'])],
            'reason_text' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toDto(): CreateEncounterDto
    {
        $validated = $this->validated();

        return new CreateEncounterDto(
            patientId: (string) $validated['patient_id'],
            class: FhirEncounterClass::from((string) $validated['class']),
            dpjpPractitionerId: (string) $validated['dpjp_practitioner_id'],
            locationId: (string) $validated['location_id'],
            registeredByUserId: (string) $this->user()->id,
            initialStatus: isset($validated['initial_status'])
                ? FhirEncounterStatus::from((string) $validated['initial_status'])
                : FhirEncounterStatus::ARRIVED,
            priority: isset($validated['priority_code'])
                ? FhirEncounterPriority::from((string) $validated['priority_code'])
                : FhirEncounterPriority::ROUTINE,
            serviceProviderId: $validated['service_provider_id'] ?? null,
            payerId: $validated['payer_id'] ?? null,
            sepNumber: isset($validated['sep_number']) && trim((string) $validated['sep_number']) !== '' ? trim((string) $validated['sep_number']) : null,
            admissionSource: (string) ($validated['admission_source'] ?? 'self'),
            reasonText: isset($validated['reason_text']) && trim((string) $validated['reason_text']) !== '' ? trim((string) $validated['reason_text']) : null,
        );
    }
}
