<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Clinical\Domain\DTOs\CreateEncounterDto;
use App\Modules\Clinical\Domain\DTOs\TransferEncounterLocationDto;
use App\Modules\Clinical\Domain\DTOs\TransitionEncounterStatusDto;
use App\Modules\Clinical\Domain\Enums\EncounterCareStage;
use App\Modules\Clinical\Domain\Enums\FhirAppointmentStatus;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Domain\Events\EncounterCancelled;
use App\Modules\Clinical\Domain\Events\EncounterDischarged;
use App\Modules\Clinical\Domain\Events\EncounterLocationAssigned;
use App\Modules\Clinical\Domain\Events\EncounterLocationTransferred;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterLocation;
use App\Modules\Clinical\Models\EncounterParticipant;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Modules\Patient\Contracts\PatientLookupInterface;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EncounterAdmissionService
{
    public function __construct(
        private readonly PatientLookupInterface $patientLookup,
        private readonly EncounterMasterLookupInterface $masterLookup,
        private readonly FhirEncounterPayloadBuilder $fhirBuilder,
    ) {}

    /**
     * @throws ValidationException
     */
    public function admit(CreateEncounterDto $dto): Encounter
    {
        return DB::transaction(function () use ($dto): Encounter {
            $patient = $this->patientLookup->findOrFail($dto->patientId);

            $dpjp = $this->masterLookup->findPractitioner($dto->dpjpPractitionerId);
            if ($dpjp === null || ! $dpjp->is_active) {
                throw ValidationException::withMessages([
                    'dpjp_practitioner_id' => 'DPJP yang dipilih tidak ditemukan atau tidak aktif.',
                ]);
            }

            if ($dto->class === FhirEncounterClass::RI) {
                $this->assertNoActiveInpatientEncounter($patient->id);
                $location = $this->masterLookup->lockAndAssertBedAvailable($dto->locationId);
            } else {
                $location = $this->masterLookup->findLocation($dto->locationId);
                if ($location === null || $location->fhir_status !== 'active') {
                    throw ValidationException::withMessages([
                        'location_id' => 'Lokasi layanan yang dipilih tidak ditemukan atau tidak aktif.',
                    ]);
                }

                if ($location->physical_type === FhirLocationPhysicalType::BD) {
                    $location = $this->masterLookup->lockAndAssertBedAvailable($dto->locationId);
                }
            }

            $this->assertLocationMatchesEncounterClass($location, $dto->class);

            if ($dto->payerId !== null && $this->masterLookup->findPayer($dto->payerId) === null) {
                throw ValidationException::withMessages([
                    'payer_id' => 'Penjamin yang dipilih tidak ditemukan.',
                ]);
            }

            $serviceProviderId = $dto->serviceProviderId ?: $location->organization_id;
            if ($serviceProviderId !== null && $this->masterLookup->findOrganization($serviceProviderId) === null) {
                throw ValidationException::withMessages([
                    'service_provider_id' => 'Organisasi penyedia layanan tidak ditemukan.',
                ]);
            }

            $now = now();
            $dateStamp = $now->format('Ymd');
            $encounterNumber = $this->masterLookup->nextDocumentSequence(
                docType: 'ENC_'.$dto->class->sequenceCode(),
                prefix: 'ENC-'.$dto->class->sequenceCode().'-'.$dateStamp.'-',
                padding: 4,
            );

            $queueNumber = $dto->queueNumber;
            if ($queueNumber === null && $dto->class !== FhirEncounterClass::RI) {
                $locSlug = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $location->code) ?: 'POLI');
                $queueDocType = 'Q_'.substr($dto->class->sequenceCode().'_'.$locSlug, 0, 26);
                $queueNumber = $this->masterLookup->nextDocumentSequence(
                    docType: $queueDocType,
                    prefix: $dto->class->sequenceCode().'-'.substr($locSlug, 0, 6).'-',
                    padding: 3,
                );
            }

            $initialStatus = $dto->initialStatus;
            if ($initialStatus === FhirEncounterStatus::TRIAGED && $dto->class !== FhirEncounterClass::IGD) {
                throw ValidationException::withMessages([
                    'status' => 'Status triaged hanya berlaku untuk kunjungan IGD.',
                ]);
            }

            $careStage = $dto->class->initialCareStage($initialStatus);
            $statusHistory = [
                [
                    'status' => $initialStatus->value,
                    'period' => ['start' => $now->toIso8601String()],
                ],
            ];

            /** @var Encounter $encounter */
            $encounter = Encounter::query()->create([
                'patient_id' => $patient->id,
                'appointment_id' => $dto->appointmentId,
                'encounter_number' => $encounterNumber,
                'class' => $dto->class,
                'status' => $initialStatus,
                'priority_code' => $dto->priority,
                'care_stage' => $careStage,
                'admission_source' => $dto->admissionSource,
                'reason_text' => $dto->reasonText,
                'queue_number' => $queueNumber,
                'status_history' => $statusHistory,
                'dpjp_practitioner_id' => $dpjp->id,
                'location_id' => $location->id,
                'service_provider_id' => $serviceProviderId,
                'payer_id' => $dto->payerId,
                'sep_number' => $dto->sepNumber,
                'registered_by' => $dto->registeredByUserId,
                'admitted_at' => $now,
            ]);

            EncounterParticipant::query()->create([
                'encounter_id' => $encounter->id,
                'practitioner_id' => $dpjp->id,
                'role' => 'dpjp',
            ]);

            EncounterLocation::query()->create([
                'encounter_id' => $encounter->id,
                'location_id' => $location->id,
                'status' => $initialStatus === FhirEncounterStatus::PLANNED ? 'planned' : 'active',
                'started_at' => $now,
            ]);

            $this->rebuildAndPersistFhirPayload($encounter);

            $encounter->recordProvenance(
                activityCode: 'ADMIT_ENCOUNTER',
                reason: "Pendaftaran kunjungan {$dto->class->value} ({$encounterNumber})",
                agentId: $dto->registeredByUserId,
            );

            if ($initialStatus !== FhirEncounterStatus::PLANNED) {
                event(new EncounterLocationAssigned(
                    tenantId: (string) TenantContext::id(),
                    encounterId: $encounter->id,
                    locationId: $location->id,
                    encounterClass: $dto->class->value,
                    actorUserId: $dto->registeredByUserId,
                ));
            }

            return $encounter->refresh()->load(['patient', 'dpjp', 'location', 'serviceProvider', 'payer']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function transitionStatus(Encounter $encounter, TransitionEncounterStatusDto $dto): Encounter
    {
        return DB::transaction(function () use ($encounter, $dto): Encounter {
            /** @var Encounter $locked */
            $locked = Encounter::query()->whereKey($encounter->id)->lockForUpdate()->firstOrFail();

            $class = $locked->class;
            $currentStatus = $locked->status;
            $targetStatus = $dto->targetStatus;

            if (! $currentStatus->canTransitionTo($targetStatus, $class)) {
                throw ValidationException::withMessages([
                    'status' => "Transisi status dari {$currentStatus->value} ke {$targetStatus->value} tidak diizinkan untuk kelas {$class->value}.",
                ]);
            }

            if ($targetStatus === FhirEncounterStatus::CANCELLED) {
                $this->assertCanCancel($locked, $dto->cancelReason);
            }

            $now = now();
            $history = $this->appendStatusHistory($locked->status_history ?? [], $targetStatus->value, $now->toIso8601String());
            $nextCareStage = $class->initialCareStage($targetStatus);

            $wasOccupied = $currentStatus !== FhirEncounterStatus::PLANNED;
            $updatePayload = [
                'status' => $targetStatus,
                'care_stage' => $nextCareStage,
                'status_history' => $history,
            ];

            if ($targetStatus === FhirEncounterStatus::FINISHED) {
                $updatePayload['discharged_at'] = $now;
                $updatePayload['discharge_disposition'] = $dto->dischargeDisposition ?: 'home';
            }

            if ($targetStatus === FhirEncounterStatus::CANCELLED) {
                $updatePayload['cancel_reason'] = trim((string) $dto->cancelReason);
            }

            $locked->forceFill($updatePayload)->save();

            if ($currentStatus === FhirEncounterStatus::PLANNED && $targetStatus === FhirEncounterStatus::ARRIVED) {
                EncounterLocation::query()
                    ->where('encounter_id', $locked->id)
                    ->whereNull('ended_at')
                    ->update(['status' => 'active', 'updated_at' => $now]);

                if ($locked->location_id !== null) {
                    event(new EncounterLocationAssigned(
                        tenantId: (string) TenantContext::id(),
                        encounterId: $locked->id,
                        locationId: $locked->location_id,
                        encounterClass: $class->value,
                        actorUserId: $dto->actorUserId,
                    ));
                }
            }

            if ($targetStatus === FhirEncounterStatus::IN_PROGRESS || $targetStatus === FhirEncounterStatus::FINISHED) {
                $this->markLinkedAppointmentFulfilled($locked);
            }

            if ($targetStatus->isTerminal()) {
                EncounterLocation::query()
                    ->where('encounter_id', $locked->id)
                    ->whereNull('ended_at')
                    ->update(['status' => 'completed', 'ended_at' => $now, 'updated_at' => $now]);
            }

            $this->rebuildAndPersistFhirPayload($locked);

            $locked->recordProvenance(
                activityCode: 'TRANSITION_ENCOUNTER_STATUS',
                reason: "Status {$currentStatus->value} -> {$targetStatus->value}",
                agentId: $dto->actorUserId,
            );

            if ($targetStatus === FhirEncounterStatus::FINISHED) {
                event(new EncounterDischarged(
                    tenantId: (string) TenantContext::id(),
                    encounterId: $locked->id,
                    locationId: $locked->location_id,
                    encounterClass: $class->value,
                    actorUserId: $dto->actorUserId,
                ));
            } elseif ($targetStatus === FhirEncounterStatus::CANCELLED) {
                event(new EncounterCancelled(
                    tenantId: (string) TenantContext::id(),
                    encounterId: $locked->id,
                    locationId: $locked->location_id,
                    encounterClass: $class->value,
                    wasOccupied: $wasOccupied,
                    actorUserId: $dto->actorUserId,
                ));
            }

            return $locked->refresh()->load(['patient', 'dpjp', 'location', 'serviceProvider', 'payer']);
        });
    }

    /**
     * Transisi tahap layanan klinis (mis. RJ: waiting_nurse -> nurse_assessment -> waiting_doctor -> doctor_exam -> completed;
     * IGD: waiting_triage -> triage -> doctor_exam -> completed).
     *
     * @throws ValidationException
     */
    public function transitionCareStage(
        Encounter $encounter,
        EncounterCareStage $targetStage,
        string $actorUserId,
        ?string $dischargeDisposition = null,
    ): Encounter {
        return DB::transaction(function () use ($encounter, $targetStage, $actorUserId, $dischargeDisposition): Encounter {
            /** @var Encounter $locked */
            $locked = Encounter::query()->whereKey($encounter->id)->lockForUpdate()->firstOrFail();

            $class = $locked->class;
            $currentStage = $locked->care_stage ?? $class->initialCareStage($locked->status);

            if (! $currentStage->canTransitionTo($targetStage, $class)) {
                throw ValidationException::withMessages([
                    'care_stage' => "Transisi tahap dari {$currentStage->label()} ke {$targetStage->label()} tidak diizinkan untuk kelas {$class->value}.",
                ]);
            }

            $now = now();
            $targetFhirStatus = $targetStage->targetFhirStatus();
            $history = $locked->status_history ?? [];

            if ($targetFhirStatus !== $locked->status) {
                $history = $this->appendStatusHistory($history, $targetFhirStatus->value, $now->toIso8601String());
            }

            $updatePayload = [
                'care_stage' => $targetStage,
                'status' => $targetFhirStatus,
                'status_history' => $history,
            ];

            if ($targetStage === EncounterCareStage::COMPLETED) {
                $updatePayload['discharged_at'] = $now;
                $updatePayload['discharge_disposition'] = $dischargeDisposition ?: 'home';

                EncounterLocation::query()
                    ->where('encounter_id', $locked->id)
                    ->whereNull('ended_at')
                    ->update(['status' => 'completed', 'ended_at' => $now, 'updated_at' => $now]);
            }

            $locked->forceFill($updatePayload)->save();

            // Catat perawat pemeriksa ke encounter_participants (FHIR SPRF) jika memiliki profil Practitioner
            if (in_array($targetStage, [EncounterCareStage::NURSE_ASSESSMENT, EncounterCareStage::WAITING_DOCTOR, EncounterCareStage::TRIAGE], true)) {
                $nursePractitioner = $this->masterLookup->findPractitionerByUserId($actorUserId);
                if ($nursePractitioner !== null) {
                    EncounterParticipant::query()->firstOrCreate([
                        'encounter_id' => $locked->id,
                        'practitioner_id' => $nursePractitioner->id,
                        'role' => 'primary_nurse',
                    ]);
                }
            }

            if ($targetFhirStatus === FhirEncounterStatus::IN_PROGRESS || $targetFhirStatus === FhirEncounterStatus::FINISHED) {
                $this->markLinkedAppointmentFulfilled($locked);
            }

            $this->rebuildAndPersistFhirPayload($locked);

            $locked->recordProvenance(
                activityCode: 'UPDATE_CARE_STAGE',
                reason: "Tahap klinis {$currentStage->value} -> {$targetStage->value}",
                agentId: $actorUserId,
            );

            if ($targetStage === EncounterCareStage::COMPLETED) {
                event(new EncounterDischarged(
                    tenantId: (string) TenantContext::id(),
                    encounterId: $locked->id,
                    locationId: $locked->location_id,
                    encounterClass: $class->value,
                    actorUserId: $actorUserId,
                ));
            }

            return $locked->refresh()->load(['patient', 'dpjp', 'location', 'participants.practitioner']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function transferLocation(Encounter $encounter, TransferEncounterLocationDto $dto): Encounter
    {
        return DB::transaction(function () use ($encounter, $dto): Encounter {
            /** @var Encounter $locked */
            $locked = Encounter::query()->whereKey($encounter->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'location_id' => 'Tidak dapat memindahkan lokasi kunjungan yang sudah selesai atau dibatalkan.',
                ]);
            }

            if ($locked->location_id === $dto->newLocationId) {
                throw ValidationException::withMessages([
                    'location_id' => 'Lokasi tujuan sama dengan lokasi saat ini.',
                ]);
            }

            $previousLocationId = $locked->location_id;

            if ($locked->class === FhirEncounterClass::RI) {
                $newLocation = $this->masterLookup->lockAndAssertBedAvailable($dto->newLocationId);
            } else {
                $newLocation = $this->masterLookup->findLocation($dto->newLocationId);
                if ($newLocation === null || $newLocation->fhir_status !== 'active') {
                    throw ValidationException::withMessages([
                        'location_id' => 'Lokasi tujuan tidak ditemukan atau tidak aktif.',
                    ]);
                }

                if ($newLocation->physical_type === FhirLocationPhysicalType::BD) {
                    $newLocation = $this->masterLookup->lockAndAssertBedAvailable($dto->newLocationId);
                }
            }

            $this->assertLocationMatchesEncounterClass($newLocation, $locked->class);

            $now = now();

            EncounterLocation::query()
                ->where('encounter_id', $locked->id)
                ->whereNull('ended_at')
                ->update([
                    'status' => 'completed',
                    'ended_at' => $now,
                    'updated_at' => $now,
                ]);

            EncounterLocation::query()->create([
                'encounter_id' => $locked->id,
                'location_id' => $newLocation->id,
                'status' => 'active',
                'started_at' => $now,
            ]);

            $locked->forceFill([
                'location_id' => $newLocation->id,
                'service_provider_id' => $newLocation->organization_id ?? $locked->service_provider_id,
            ])->save();

            $this->rebuildAndPersistFhirPayload($locked);

            $locked->recordProvenance(
                activityCode: 'TRANSFER_ENCOUNTER_LOCATION',
                reason: $dto->reason ?: "Transfer lokasi ke {$newLocation->name}",
                agentId: $dto->actorUserId,
            );

            event(new EncounterLocationTransferred(
                tenantId: (string) TenantContext::id(),
                encounterId: $locked->id,
                previousLocationId: $previousLocationId,
                newLocationId: $newLocation->id,
                encounterClass: $locked->class->value,
                actorUserId: $dto->actorUserId,
            ));

            return $locked->refresh()->load(['patient', 'dpjp', 'location', 'encounterLocations.location']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function updateDpjp(Encounter $encounter, string $newDpjpPractitionerId, string $actorUserId): Encounter
    {
        return DB::transaction(function () use ($encounter, $newDpjpPractitionerId, $actorUserId): Encounter {
            /** @var Encounter $locked */
            $locked = Encounter::query()->whereKey($encounter->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'dpjp_practitioner_id' => 'Tidak dapat mengubah DPJP pada kunjungan yang sudah selesai atau dibatalkan.',
                ]);
            }

            $dpjp = $this->masterLookup->findPractitioner($newDpjpPractitionerId);
            if ($dpjp === null || ! $dpjp->is_active) {
                throw ValidationException::withMessages([
                    'dpjp_practitioner_id' => 'DPJP baru tidak ditemukan atau tidak aktif.',
                ]);
            }

            $locked->forceFill(['dpjp_practitioner_id' => $dpjp->id])->save();

            EncounterParticipant::query()->firstOrCreate([
                'encounter_id' => $locked->id,
                'practitioner_id' => $dpjp->id,
                'role' => 'dpjp',
            ]);

            $this->rebuildAndPersistFhirPayload($locked);

            $locked->recordProvenance(
                activityCode: 'UPDATE_ENCOUNTER_DPJP',
                reason: "Perubahan DPJP ke {$dpjp->full_name}",
                agentId: $actorUserId,
            );

            return $locked->refresh()->load(['patient', 'dpjp', 'participants.practitioner']);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function buildFhirJson(Encounter $encounter): array
    {
        return $this->fhirBuilder->build($encounter);
    }

    private function rebuildAndPersistFhirPayload(Encounter $encounter): void
    {
        $encounter->unsetRelations();
        $payload = $this->fhirBuilder->build($encounter);
        $encounter->forceFill(['fhir_payload' => $payload])->save();
    }

    /**
     * Memastikan lokasi tujuan (Ward / Ruangan / Bed) yang berada di bawah Ward berklasifikasi
     * memiliki kode encounter yang sama dengan jenis encounter pasien.
     *
     * @throws ValidationException
     */
    private function assertLocationMatchesEncounterClass(Location $location, FhirEncounterClass $encounterClass): void
    {
        $wardEncounterClass = $location->effectiveEncounterClass();

        if ($wardEncounterClass === null) {
            return;
        }

        if ($wardEncounterClass->value !== $encounterClass->value) {
            throw ValidationException::withMessages([
                'location_id' => "Pasien dengan jenis kunjungan {$encounterClass->shortLabel()} hanya dapat ditempatkan di Ward {$encounterClass->shortLabel()}. Lokasi tujuan berada di Ward {$wardEncounterClass->label()}.",
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertNoActiveInpatientEncounter(string $patientId): void
    {
        $hasActiveRi = Encounter::query()
            ->where('patient_id', $patientId)
            ->where('class', FhirEncounterClass::RI->value)
            ->whereNotIn('status', [FhirEncounterStatus::FINISHED->value, FhirEncounterStatus::CANCELLED->value])
            ->exists();

        if ($hasActiveRi) {
            throw ValidationException::withMessages([
                'patient_id' => 'Pasien masih memiliki kunjungan Rawat Inap (RI) yang aktif.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertCanCancel(Encounter $encounter, ?string $cancelReason): void
    {
        if ($cancelReason === null || trim($cancelReason) === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => 'Alasan pembatalan kunjungan wajib diisi.',
            ]);
        }

        if ($encounter->status === FhirEncounterStatus::IN_PROGRESS) {
            $hasClinicalRecords = $encounter->clinicalNotes()->exists()
                || $encounter->observations()->exists()
                || $encounter->conditions()->exists();

            if ($hasClinicalRecords) {
                throw ValidationException::withMessages([
                    'status' => 'Kunjungan yang sudah memiliki CPPT, observasi tanda vital, atau diagnosis tidak dapat dibatalkan.',
                ]);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $history
     * @return array<int, array<string, mixed>>
     */
    private function appendStatusHistory(array $history, string $newStatus, string $timestamp): array
    {
        if ($history !== []) {
            $lastIndex = count($history) - 1;
            if (! isset($history[$lastIndex]['period']['end'])) {
                $history[$lastIndex]['period']['end'] = $timestamp;
            }
        }

        $history[] = [
            'status' => $newStatus,
            'period' => ['start' => $timestamp],
        ];

        return $history;
    }

    private function markLinkedAppointmentFulfilled(Encounter $encounter): void
    {
        if ($encounter->appointment_id === null) {
            return;
        }

        $encounter->appointment()
            ->whereIn('status', [FhirAppointmentStatus::BOOKED->value, FhirAppointmentStatus::ARRIVED->value])
            ->update([
                'status' => FhirAppointmentStatus::FULFILLED->value,
                'updated_at' => now(),
            ]);
    }
}
