<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Domain\DTOs\RecordObservationDto;
use App\Modules\Clinical\Models\Observation;
use Illuminate\Support\Facades\DB;

/**
 * Records clinical observations (LOINC vital signs & anthropometry) with automatic
 * abnormal interpretation flagging and append-only FHIR Provenance.
 */
final class ObservationService
{
    /**
     * Standard LOINC vital signs definitions for quick clinical entry.
     *
     * @return array<string, array{display: string, unit: string}>
     */
    public static function standardVitals(): array
    {
        return [
            '8480-6' => ['display' => 'Tekanan Darah Sistolik', 'unit' => 'mmHg'],
            '8462-4' => ['display' => 'Tekanan Darah Diastolik', 'unit' => 'mmHg'],
            '8867-4' => ['display' => 'Denyut Nadi', 'unit' => '/menit'],
            '8310-5' => ['display' => 'Suhu Tubuh', 'unit' => '°C'],
            '9279-1' => ['display' => 'Laju Pernapasan (RR)', 'unit' => '/menit'],
            '59408-5' => ['display' => 'Saturasi Oksigen (SpO2)', 'unit' => '%'],
            '29463-7' => ['display' => 'Berat Badan', 'unit' => 'kg'],
            '8302-2' => ['display' => 'Tinggi Badan', 'unit' => 'cm'],
        ];
    }

    public function record(RecordObservationDto $dto): Observation
    {
        $interpretation = $this->evaluateInterpretation($dto->loincCode, $dto->valueNumeric);

        return DB::transaction(function () use ($dto, $interpretation): Observation {
            /** @var Observation $observation */
            $observation = Observation::query()->create([
                'encounter_id' => $dto->encounterId,
                'patient_id' => $dto->patientId,
                'loinc_code' => $dto->loincCode,
                'display_name' => $dto->displayName,
                'value_numeric' => $dto->valueNumeric,
                'value_string' => $dto->valueString,
                'unit' => $dto->unit,
                'interpretation' => $interpretation,
                'recorded_by' => $dto->recordedBy,
                'effective_at' => now(),
            ]);

            $observation->recordProvenance(
                activityCode: 'CREATE_OBSERVATION',
                reason: sprintf('%s (%s)', $dto->displayName, $dto->loincCode),
                agentId: $dto->recordedBy,
            );

            return $observation;
        });
    }

    private function evaluateInterpretation(string $loincCode, ?float $value): string
    {
        if ($value === null) {
            return 'normal';
        }

        return match ($loincCode) {
            '59408-5' => $value < 90.0 ? 'critical' : ($value < 95.0 ? 'low' : 'normal'),
            '8310-5' => $value >= 39.5 ? 'critical' : ($value >= 38.0 ? 'high' : ($value < 36.0 ? 'low' : 'normal')),
            '8480-6' => $value >= 180.0 ? 'critical' : ($value >= 140.0 ? 'high' : ($value < 90.0 ? 'low' : 'normal')),
            '8462-4' => $value >= 120.0 ? 'critical' : ($value >= 90.0 ? 'high' : ($value < 60.0 ? 'low' : 'normal')),
            '8867-4' => ($value > 130.0 || $value < 45.0) ? 'critical' : (($value > 100.0 || $value < 60.0) ? 'high' : 'normal'),
            default => 'normal',
        };
    }
}
