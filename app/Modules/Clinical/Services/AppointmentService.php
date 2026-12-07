<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Domain\DTOs\BookAppointmentDto;
use App\Modules\Clinical\Domain\DTOs\CreateEncounterDto;
use App\Modules\Clinical\Domain\Enums\FhirAppointmentStatus;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Domain\Events\AppointmentBooked;
use App\Modules\Clinical\Domain\Events\AppointmentCancelled;
use App\Modules\Clinical\Models\Appointment;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Patient\Contracts\PatientLookupInterface;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AppointmentService
{
    public function __construct(
        private readonly PatientLookupInterface $patientLookup,
        private readonly EncounterMasterLookupInterface $masterLookup,
        private readonly EncounterAdmissionService $encounterService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function book(BookAppointmentDto $dto): Appointment
    {
        return DB::transaction(function () use ($dto): Appointment {
            $patient = $this->patientLookup->findOrFail($dto->patientId);
            $slot = $this->masterLookup->lockAndAssertSlotFree($dto->scheduleSlotId);

            $schedule = $slot->schedule;
            $practitionerId = $schedule?->practitionerRole?->practitioner_id;
            $locationId = $schedule?->location_id;

            if ($practitionerId === null || $locationId === null) {
                throw ValidationException::withMessages([
                    'schedule_slot_id' => 'Slot jadwal belum terhubung dengan dokter praktik atau lokasi poli.',
                ]);
            }

            if ($dto->payerId !== null && $this->masterLookup->findPayer($dto->payerId) === null) {
                throw ValidationException::withMessages([
                    'payer_id' => 'Penjamin tidak ditemukan.',
                ]);
            }

            $locCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($schedule->location?->code ?? 'POLI')) ?: 'POLI');
            $queueNumber = $this->masterLookup->nextDocumentSequence(
                docType: 'Q_RJ_'.substr($locCode, 0, 22),
                prefix: 'RJ-'.substr($locCode, 0, 6).'-',
                padding: 3,
            );

            /** @var Appointment $appointment */
            $appointment = Appointment::query()->create([
                'patient_id' => $patient->id,
                'schedule_slot_id' => $slot->id,
                'practitioner_id' => $practitionerId,
                'location_id' => $locationId,
                'payer_id' => $dto->payerId,
                'queue_number' => $queueNumber,
                'status' => FhirAppointmentStatus::BOOKED,
                'reason_text' => $dto->reasonText,
                'booked_by' => $dto->bookedByUserId,
                'scheduled_at' => $slot->start_at,
            ]);

            $appointment->recordProvenance(
                activityCode: 'BOOK_APPOINTMENT',
                reason: "Booking antrean poli {$queueNumber}",
                agentId: $dto->bookedByUserId,
            );

            event(new AppointmentBooked(
                tenantId: (string) TenantContext::id(),
                appointmentId: $appointment->id,
                scheduleSlotId: $slot->id,
                actorUserId: $dto->bookedByUserId,
            ));

            return $appointment->refresh()->load(['patient', 'practitioner', 'location', 'scheduleSlot']);
        });
    }

    /**
     * Check-in pasien dari reservasi appointment menjadi kunjungan Rawat Jalan (status FHIR: arrived, care_stage: waiting_nurse).
     *
     * @throws ValidationException
     */
    public function checkIn(Appointment $appointment, string $actorUserId, ?string $sepNumber = null): Encounter
    {
        return DB::transaction(function () use ($appointment, $actorUserId, $sepNumber): Encounter {
            /** @var Appointment $locked */
            $locked = Appointment::query()
                ->with(['scheduleSlot.schedule.practitionerRole'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== FhirAppointmentStatus::BOOKED) {
                throw ValidationException::withMessages([
                    'appointment' => 'Hanya reservasi berstatus Booked yang dapat di-check-in.',
                ]);
            }

            if ($locked->encounter()->exists()) {
                throw ValidationException::withMessages([
                    'appointment' => 'Reservasi ini sudah memiliki kunjungan terdaftar.',
                ]);
            }

            if ($locked->practitioner_id === null || $locked->location_id === null) {
                throw ValidationException::withMessages([
                    'appointment' => 'Data dokter atau lokasi poli pada reservasi belum lengkap.',
                ]);
            }

            $locked->forceFill(['status' => FhirAppointmentStatus::ARRIVED])->save();

            $locked->recordProvenance(
                activityCode: 'CHECK_IN_APPOINTMENT',
                reason: "Check-in antrean {$locked->queue_number}",
                agentId: $actorUserId,
            );

            $serviceProviderId = $locked->scheduleSlot?->schedule?->practitionerRole?->organization_id;

            return $this->encounterService->admit(new CreateEncounterDto(
                patientId: $locked->patient_id,
                class: FhirEncounterClass::RJ,
                dpjpPractitionerId: $locked->practitioner_id,
                locationId: $locked->location_id,
                registeredByUserId: $actorUserId,
                initialStatus: FhirEncounterStatus::ARRIVED,
                priority: FhirEncounterPriority::ROUTINE,
                serviceProviderId: $serviceProviderId,
                payerId: $locked->payer_id,
                sepNumber: $sepNumber,
                admissionSource: 'self',
                reasonText: $locked->reason_text,
                appointmentId: $locked->id,
                queueNumber: $locked->queue_number,
            ));
        });
    }

    /**
     * @throws ValidationException
     */
    public function cancel(Appointment $appointment, string $actorUserId, string $reason): Appointment
    {
        return DB::transaction(function () use ($appointment, $actorUserId, $reason): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== FhirAppointmentStatus::BOOKED) {
                throw ValidationException::withMessages([
                    'appointment' => 'Hanya reservasi berstatus Booked yang dapat dibatalkan.',
                ]);
            }

            $locked->forceFill([
                'status' => FhirAppointmentStatus::CANCELLED,
                'cancel_reason' => trim($reason),
            ])->save();

            $locked->recordProvenance(
                activityCode: 'CANCEL_APPOINTMENT',
                reason: trim($reason),
                agentId: $actorUserId,
            );

            event(new AppointmentCancelled(
                tenantId: (string) TenantContext::id(),
                appointmentId: $locked->id,
                scheduleSlotId: $locked->schedule_slot_id,
                actorUserId: $actorUserId,
            ));

            return $locked->refresh();
        });
    }
}
