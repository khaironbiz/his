<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateHealthcareServiceHoursRequest extends FormRequest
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
        return [
            'available_times' => ['nullable', 'array'],
            'available_times.*.daysOfWeek' => ['required', 'array', 'min:1'],
            'available_times.*.daysOfWeek.*' => ['string', Rule::in(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'])],
            'available_times.*.allDay' => ['nullable', 'boolean'],
            'available_times.*.availableStartTime' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'available_times.*.availableEndTime' => ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],

            'not_available' => ['nullable', 'array'],
            'not_available.*.description' => ['required', 'string', 'max:255'],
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
                        if ($start === null || $end === null) {
                            $v->errors()->add("available_times.{$idx}.availableStartTime", 'Jam buka dan jam tutup wajib diisi jika bukan 24 jam.');
                        } elseif ($start >= $end) {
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
                        $v->errors()->add("not_available.{$idx}.end", 'Tanggal selesai harus sama atau setelah tanggal mulai.');
                    }
                }
            }
        });
    }

    /**
     * @return list<array{daysOfWeek: list<string>, allDay: bool, availableStartTime?: string, availableEndTime?: string}>
     */
    public function availableTimesPayload(): array
    {
        $blocks = $this->validated()['available_times'] ?? [];
        $result = [];

        foreach ($blocks as $block) {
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

    /**
     * @return list<array{description: string, during?: array{start?: string, end?: string}}>
     */
    public function notAvailablePayload(): array
    {
        $entries = $this->validated()['not_available'] ?? [];
        $result = [];

        foreach ($entries as $entry) {
            $description = trim((string) ($entry['description'] ?? ''));
            if ($description === '') {
                continue;
            }

            $item = ['description' => $description];
            $during = [];
            if (! empty($entry['start'])) {
                $during['start'] = trim((string) $entry['start']);
            }
            if (! empty($entry['end'])) {
                $during['end'] = trim((string) $entry['end']);
            }
            if ($during !== []) {
                $item['during'] = $during;
            }
            $result[] = $item;
        }

        return $result;
    }

    public function availabilityExceptionsValue(): ?string
    {
        $raw = $this->validated()['availability_exceptions'] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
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
