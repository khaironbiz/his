<?php

declare(strict_types=1);

namespace App\Modules\Master\Services;

use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\Master\Domain\DTOs\BlockDoctorLeaveDto;
use App\Modules\Master\Domain\DTOs\GenerateSlotsDto;
use App\Modules\Master\Domain\DTOs\SaveScheduleDto;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\PractitionerRole;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\ScheduleSlot;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ScheduleSlotService
{
    public function __construct(
        private readonly FhirScheduleSlotPayloadBuilder $fhirBuilder,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function createSchedule(SaveScheduleDto $dto, ?string $actorUserId = null): Schedule
    {
        return DB::transaction(function () use ($dto, $actorUserId): Schedule {
            $practitioner = Practitioner::query()->find($dto->practitionerId);
            if ($practitioner === null || ! $practitioner->is_active) {
                throw ValidationException::withMessages([
                    'practitioner_id' => 'Dokter / tenaga medis tidak ditemukan atau tidak aktif.',
                ]);
            }

            $location = Location::query()->find($dto->locationId);
            if ($location === null || $location->fhir_status !== 'active') {
                throw ValidationException::withMessages([
                    'location_id' => 'Lokasi poliklinik tidak ditemukan atau tidak aktif.',
                ]);
            }

            $this->assertNoScheduleOverlap(
                practitionerId: $practitioner->id,
                dayOfWeek: $dto->dayOfWeek,
                startTime: $dto->startTime,
                endTime: $dto->endTime,
            );

            $practitionerRole = PractitionerRole::query()->firstOrCreate(
                [
                    'practitioner_id' => $practitioner->id,
                    'organization_id' => $location->organization_id,
                ],
                ['is_active' => true],
            );

            /** @var Schedule $schedule */
            $schedule = Schedule::query()->create([
                'practitioner_role_id' => $practitionerRole->id,
                'location_id' => $location->id,
                'day_of_week' => $dto->dayOfWeek,
                'start_time' => $this->normalizeTime($dto->startTime),
                'end_time' => $this->normalizeTime($dto->endTime),
                'quota' => $dto->quota,
                'slot_duration_minutes' => $dto->slotDurationMinutes,
                'is_active' => $dto->isActive,
                'comment' => $dto->comment,
                'fhir_id' => $dto->fhirId,
            ]);

            $schedule->forceFill([
                'fhir_payload' => $this->fhirBuilder->buildSchedule($schedule),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.schedule.created',
                actorUserId: $actorUserId,
                metadata: [
                    'schedule_id' => $schedule->id,
                    'practitioner_id' => $practitioner->id,
                    'location_id' => $location->id,
                    'day_of_week' => $dto->dayOfWeek,
                ],
            );

            return $schedule->refresh()->load(['practitionerRole.practitioner', 'location']);
        });
    }

    /**
     * @throws ValidationException
     */
    public function updateSchedule(Schedule $schedule, SaveScheduleDto $dto, ?string $actorUserId = null): Schedule
    {
        return DB::transaction(function () use ($schedule, $dto, $actorUserId): Schedule {
            $practitioner = Practitioner::query()->find($dto->practitionerId);
            if ($practitioner === null || ! $practitioner->is_active) {
                throw ValidationException::withMessages([
                    'practitioner_id' => 'Dokter / tenaga medis tidak ditemukan atau tidak aktif.',
                ]);
            }

            $location = Location::query()->find($dto->locationId);
            if ($location === null || $location->fhir_status !== 'active') {
                throw ValidationException::withMessages([
                    'location_id' => 'Lokasi poliklinik tidak ditemukan atau tidak aktif.',
                ]);
            }

            $this->assertNoScheduleOverlap(
                practitionerId: $practitioner->id,
                dayOfWeek: $dto->dayOfWeek,
                startTime: $dto->startTime,
                endTime: $dto->endTime,
                ignoreScheduleId: $schedule->id,
            );

            $practitionerRole = PractitionerRole::query()->firstOrCreate(
                [
                    'practitioner_id' => $practitioner->id,
                    'organization_id' => $location->organization_id,
                ],
                ['is_active' => true],
            );

            $schedule->forceFill([
                'practitioner_role_id' => $practitionerRole->id,
                'location_id' => $location->id,
                'day_of_week' => $dto->dayOfWeek,
                'start_time' => $this->normalizeTime($dto->startTime),
                'end_time' => $this->normalizeTime($dto->endTime),
                'quota' => $dto->quota,
                'slot_duration_minutes' => $dto->slotDurationMinutes,
                'is_active' => $dto->isActive,
                'comment' => $dto->comment,
                'fhir_id' => $dto->fhirId,
            ])->save();

            $schedule->unsetRelations();
            $schedule->forceFill([
                'fhir_payload' => $this->fhirBuilder->buildSchedule($schedule),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.schedule.updated',
                actorUserId: $actorUserId,
                metadata: [
                    'schedule_id' => $schedule->id,
                    'day_of_week' => $dto->dayOfWeek,
                ],
            );

            return $schedule->refresh()->load(['practitionerRole.practitioner', 'location']);
        });
    }

    public function toggleScheduleActive(Schedule $schedule, ?string $actorUserId = null): Schedule
    {
        return DB::transaction(function () use ($schedule, $actorUserId): Schedule {
            $schedule->forceFill(['is_active' => ! $schedule->is_active])->save();
            $schedule->forceFill([
                'fhir_payload' => $this->fhirBuilder->buildSchedule($schedule),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.schedule.toggled',
                actorUserId: $actorUserId,
                metadata: [
                    'schedule_id' => $schedule->id,
                    'is_active' => $schedule->is_active,
                ],
            );

            return $schedule->refresh();
        });
    }

    /**
     * Auto-generate slot harian/mingguan dari jadwal aktif secara idempoten (skip duplikat).
     *
     * @return array{created: int, skipped: int}
     *
     * @throws ValidationException
     */
    public function generateSlots(GenerateSlotsDto $dto, ?string $actorUserId = null): array
    {
        $startDate = Carbon::parse($dto->startDate)->startOfDay();
        $endDate = Carbon::parse($dto->endDate)->startOfDay();

        if ($endDate->lt($startDate)) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal akhir tidak boleh sebelum tanggal mulai.',
            ]);
        }

        if ($startDate->diffInDays($endDate) > 60) {
            throw ValidationException::withMessages([
                'end_date' => 'Rentang generate slot maksimal 60 hari dalam sekali proses.',
            ]);
        }

        $schedulesQuery = Schedule::query()->where('is_active', true);
        if ($dto->scheduleId !== null && $dto->scheduleId !== '') {
            $schedulesQuery->whereKey($dto->scheduleId);
        }

        $schedules = $schedulesQuery->get();
        if ($schedules->isEmpty()) {
            throw ValidationException::withMessages([
                'schedule_id' => 'Tidak ada jadwal praktik aktif yang ditemukan untuk di-generate.',
            ]);
        }

        return DB::transaction(function () use ($schedules, $startDate, $endDate, $actorUserId): array {
            $created = 0;
            $skipped = 0;

            $period = CarbonPeriod::create($startDate, $endDate);

            foreach ($schedules as $schedule) {
                $duration = max(5, (int) ($schedule->slot_duration_minutes ?: 15));
                $quota = max(1, (int) $schedule->quota);

                foreach ($period as $day) {
                    if ($day->dayOfWeekIso !== (int) $schedule->day_of_week) {
                        continue;
                    }

                    $cursor = Carbon::parse($day->format('Y-m-d').' '.$schedule->start_time);
                    $dayEnd = Carbon::parse($day->format('Y-m-d').' '.$schedule->end_time);
                    $generatedForDay = 0;

                    while ($generatedForDay < $quota && $cursor->copy()->addMinutes($duration)->lte($dayEnd)) {
                        $slotStart = $cursor->copy();
                        $slotEnd = $cursor->copy()->addMinutes($duration);

                        $exists = ScheduleSlot::query()
                            ->where('schedule_id', $schedule->id)
                            ->where('start_at', $slotStart)
                            ->exists();

                        if ($exists) {
                            $skipped++;
                        } else {
                            /** @var ScheduleSlot $slot */
                            $slot = ScheduleSlot::query()->create([
                                'schedule_id' => $schedule->id,
                                'start_at' => $slotStart,
                                'end_at' => $slotEnd,
                                'status' => 'free',
                            ]);

                            $slot->forceFill([
                                'fhir_payload' => $this->fhirBuilder->buildSlot($slot),
                            ])->save();

                            $created++;
                        }

                        $generatedForDay++;
                        $cursor->addMinutes($duration);
                    }
                }
            }

            $this->auditLogger->log(
                eventType: 'master.schedule_slots.generated',
                actorUserId: $actorUserId,
                metadata: [
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'created' => $created,
                    'skipped' => $skipped,
                ],
            );

            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    /**
     * Blokir atau buka kembali 1 slot (tidak boleh mengubah slot `busy` yang sudah dipesan pasien).
     *
     * @throws ValidationException
     */
    public function toggleSlotBlock(ScheduleSlot $slot, ?string $reason = null, ?string $actorUserId = null): ScheduleSlot
    {
        return DB::transaction(function () use ($slot, $reason, $actorUserId): ScheduleSlot {
            /** @var ScheduleSlot $locked */
            $locked = ScheduleSlot::query()->whereKey($slot->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'busy') {
                throw ValidationException::withMessages([
                    'slot' => 'Slot sudah terpesan oleh pasien (status: busy) dan tidak dapat diblokir langsung.',
                ]);
            }

            $isBlocking = $locked->status === 'free';
            $locked->forceFill([
                'status' => $isBlocking ? 'blocked' : 'free',
                'block_reason' => $isBlocking ? (trim((string) $reason) ?: 'Diblokir oleh Admin') : null,
            ])->save();

            $locked->forceFill([
                'fhir_payload' => $this->fhirBuilder->buildSlot($locked),
            ])->save();

            $this->auditLogger->log(
                eventType: 'master.schedule_slot.status_updated',
                actorUserId: $actorUserId,
                metadata: [
                    'slot_id' => $locked->id,
                    'status' => $locked->status,
                    'block_reason' => $locked->block_reason,
                ],
            );

            return $locked->refresh();
        });
    }

    /**
     * Blokir massal seluruh slot `free` milik dokter pada rentang tanggal cuti.
     * Slot `busy` yang sudah dipesan pasien dibiarkan utuh dan dilaporkan sebagai `skipped_busy`.
     *
     * @return array{blocked: int, skipped_busy: int}
     *
     * @throws ValidationException
     */
    public function blockSlotsForLeave(BlockDoctorLeaveDto $dto, ?string $actorUserId = null): array
    {
        $startAt = Carbon::parse($dto->startDate)->startOfDay();
        $endAt = Carbon::parse($dto->endDate)->endOfDay();

        if ($endAt->lt($startAt)) {
            throw ValidationException::withMessages([
                'end_date' => 'Tanggal akhir cuti tidak boleh sebelum tanggal mulai.',
            ]);
        }

        $practitioner = Practitioner::query()->find($dto->practitionerId);
        if ($practitioner === null) {
            throw ValidationException::withMessages([
                'practitioner_id' => 'Dokter tidak ditemukan.',
            ]);
        }

        return DB::transaction(function () use ($dto, $practitioner, $startAt, $endAt, $actorUserId): array {
            $scheduleIds = Schedule::query()
                ->whereHas('practitionerRole', static fn ($q) => $q->where('practitioner_id', $practitioner->id))
                ->when($dto->scheduleId !== null && $dto->scheduleId !== '', static fn ($q) => $q->whereKey($dto->scheduleId))
                ->pluck('id');

            if ($scheduleIds->isEmpty()) {
                return ['blocked' => 0, 'skipped_busy' => 0];
            }

            $slots = ScheduleSlot::query()
                ->whereIn('schedule_id', $scheduleIds)
                ->whereBetween('start_at', [$startAt, $endAt])
                ->lockForUpdate()
                ->get();

            $blocked = 0;
            $skippedBusy = 0;

            foreach ($slots as $slot) {
                if ($slot->status === 'busy') {
                    $skippedBusy++;

                    continue;
                }

                if ($slot->status === 'blocked') {
                    continue;
                }

                $slot->forceFill([
                    'status' => 'blocked',
                    'block_reason' => trim($dto->reason),
                ])->save();

                $slot->forceFill([
                    'fhir_payload' => $this->fhirBuilder->buildSlot($slot),
                ])->save();

                $blocked++;
            }

            $this->auditLogger->log(
                eventType: 'master.schedule_slots.leave_blocked',
                actorUserId: $actorUserId,
                metadata: [
                    'practitioner_id' => $practitioner->id,
                    'start_date' => $startAt->toDateString(),
                    'end_date' => $endAt->toDateString(),
                    'reason' => trim($dto->reason),
                    'blocked' => $blocked,
                    'skipped_busy' => $skippedBusy,
                ],
            );

            return ['blocked' => $blocked, 'skipped_busy' => $skippedBusy];
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertNoScheduleOverlap(
        string $practitionerId,
        int $dayOfWeek,
        string $startTime,
        string $endTime,
        ?string $ignoreScheduleId = null,
    ): void {
        $start = $this->normalizeTime($startTime);
        $end = $this->normalizeTime($endTime);

        if ($end <= $start) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai harus lebih besar dari jam mulai.',
            ]);
        }

        $overlap = Schedule::query()
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->whereHas('practitionerRole', static fn ($q) => $q->where('practitioner_id', $practitionerId))
            ->when($ignoreScheduleId !== null, static fn ($q) => $q->whereKeyNot($ignoreScheduleId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_time' => 'Jadwal praktik bertabrakan dengan jadwal dokter yang sudah ada pada hari yang sama.',
            ]);
        }
    }

    private function normalizeTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
