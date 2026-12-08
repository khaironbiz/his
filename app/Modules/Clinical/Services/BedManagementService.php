<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Services;

use App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface;
use App\Modules\Billing\Domain\DTOs\InpatientRoomTariffDto;
use App\Modules\Clinical\Domain\DTOs\AssignEncounterToBedDto;
use App\Modules\Clinical\Domain\DTOs\CreateEncounterDto;
use App\Modules\Clinical\Domain\DTOs\TransferEncounterLocationDto;
use App\Modules\Clinical\Domain\Enums\EncounterCareStage;
use App\Modules\Clinical\Domain\Enums\FhirAppointmentStatus;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Domain\Events\EncounterDischarged;
use App\Modules\Clinical\Domain\Events\EncounterLocationAssigned;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Models\EncounterLocation;
use App\Modules\Master\Contracts\BedBoardLookupInterface;
use App\Modules\Master\Contracts\BedStatusTransitionInterface;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Models\Location;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BedManagementService
{
    public function __construct(
        private readonly BedBoardLookupInterface $bedBoardLookup,
        private readonly BedStatusTransitionInterface $bedStatusTransition,
        private readonly EncounterMasterLookupInterface $masterLookup,
        private readonly InpatientRoomTariffReaderInterface $roomTariffReader,
        private readonly EncounterAdmissionService $encounterAdmissionService,
        private readonly FhirEncounterPayloadBuilder $fhirBuilder,
    ) {}

    /**
     * Menyusun data lengkap papan Manajemen Bed (Ward -> Room -> Bed) beserta KPI, BOR,
     * tarif kamar warisan, dan informasi penghuni encounter aktif.
     *
     * @return array{
     *     all_wards: Collection<int, Location>,
     *     wards: array<int, array<string, mixed>>,
     *     stats: array{total: int, available: int, occupied: int, housekeeping: int, unavailable: int, bor_percent: float},
     *     candidate_encounters: array<int, array<string, mixed>>,
     * }
     */
    public function buildBoardData(
        ?string $wardId = null,
        ?string $statusFilter = null,
        ?string $careClassFilter = null,
        ?string $search = null,
        ?string $encounterClassFilter = null,
    ): array {
        $allWards = $this->bedBoardLookup->listActiveWards();
        $scopedWards = $this->bedBoardLookup->listWardsWithRoomsAndBeds($wardId);

        $normalizedEncounterClass = trim((string) $encounterClassFilter);
        if ($normalizedEncounterClass !== '') {
            $scopedWards = $scopedWards
                ->filter(static fn (Location $w): bool => $w->encounter_class?->value === $normalizedEncounterClass)
                ->values();
        }

        $allBedIds = [];
        $roomTariffIds = [];

        foreach ($scopedWards as $ward) {
            foreach ($ward->children as $child) {
                if ($child->physical_type === FhirLocationPhysicalType::RO) {
                    if ($child->room_tariff_id !== null) {
                        $roomTariffIds[] = $child->room_tariff_id;
                    }
                    foreach ($child->children as $bed) {
                        if ($bed->physical_type === FhirLocationPhysicalType::BD) {
                            $allBedIds[] = $bed->id;
                        }
                    }
                } elseif ($child->physical_type === FhirLocationPhysicalType::BD) {
                    $allBedIds[] = $child->id;
                }
            }
        }

        $roomTariffMap = $this->roomTariffReader->findRoomTariffsByIds(array_values(array_unique($roomTariffIds)));

        /** @var Collection<string, Encounter> $occupantByBedId */
        $occupantByBedId = $allBedIds === []
            ? collect()
            : Encounter::query()
                ->with(['patient', 'dpjp', 'payer'])
                ->whereIn('location_id', $allBedIds)
                ->whereNotIn('status', [
                    FhirEncounterStatus::FINISHED->value,
                    FhirEncounterStatus::CANCELLED->value,
                ])
                ->orderByDesc('admitted_at')
                ->get()
                ->keyBy('location_id');

        $stats = [
            'total' => 0,
            'available' => 0,
            'occupied' => 0,
            'housekeeping' => 0,
            'unavailable' => 0,
            'closed' => 0,
        ];

        $normalizedSearch = mb_strtolower(trim((string) $search));
        $normalizedStatus = trim((string) $statusFilter);
        $normalizedCareClass = trim((string) $careClassFilter);

        $wardGroups = [];

        foreach ($scopedWards as $ward) {
            $rooms = [];
            $directBeds = [];
            $wardTotalBeds = 0;
            $wardOccupiedBeds = 0;
            $wardAvailableBeds = 0;

            foreach ($ward->children as $child) {
                if ($child->physical_type === FhirLocationPhysicalType::RO) {
                    $tariff = $child->room_tariff_id !== null ? ($roomTariffMap[$child->room_tariff_id] ?? null) : null;
                    $roomBeds = $child->children
                        ->filter(static fn (Location $b): bool => $b->physical_type === FhirLocationPhysicalType::BD)
                        ->values();

                    $builtRoom = $this->buildRoomPayload(
                        ward: $ward,
                        room: $child,
                        beds: $roomBeds,
                        tariff: $tariff,
                        occupantByBedId: $occupantByBedId,
                        stats: $stats,
                        wardTotalBeds: $wardTotalBeds,
                        wardOccupiedBeds: $wardOccupiedBeds,
                        wardAvailableBeds: $wardAvailableBeds,
                        statusFilter: $normalizedStatus,
                        careClassFilter: $normalizedCareClass,
                        search: $normalizedSearch,
                    );

                    if ($builtRoom !== null) {
                        $rooms[] = $builtRoom;
                    }
                } elseif ($child->physical_type === FhirLocationPhysicalType::BD) {
                    $directBeds[] = $child;
                }
            }

            if ($directBeds !== []) {
                $builtVirtualRoom = $this->buildRoomPayload(
                    ward: $ward,
                    room: null,
                    beds: collect($directBeds),
                    tariff: null,
                    occupantByBedId: $occupantByBedId,
                    stats: $stats,
                    wardTotalBeds: $wardTotalBeds,
                    wardOccupiedBeds: $wardOccupiedBeds,
                    wardAvailableBeds: $wardAvailableBeds,
                    statusFilter: $normalizedStatus,
                    careClassFilter: $normalizedCareClass,
                    search: $normalizedSearch,
                );

                if ($builtVirtualRoom !== null) {
                    $rooms[] = $builtVirtualRoom;
                }
            }

            if ($rooms !== [] || ($normalizedStatus === '' && $normalizedCareClass === '' && $normalizedSearch === '')) {
                $breadcrumbParts = array_values(array_filter([
                    $ward->parent?->parent?->name,
                    $ward->parent?->name,
                ]));

                $wardGroups[] = [
                    'id' => $ward->id,
                    'code' => $ward->code,
                    'name' => $ward->name,
                    'encounter_class' => $ward->encounter_class,
                    'encounter_class_value' => $ward->encounter_class?->value,
                    'encounter_class_label' => $ward->encounter_class?->shortLabel(),
                    'organization_name' => $ward->organization?->name,
                    'breadcrumb' => implode(' → ', $breadcrumbParts),
                    'total_beds' => $wardTotalBeds,
                    'occupied_beds' => $wardOccupiedBeds,
                    'available_beds' => $wardAvailableBeds,
                    'is_full' => $wardTotalBeds > 0 && $wardAvailableBeds === 0,
                    'rooms' => $rooms,
                ];
            }
        }

        $operationalDenominator = max(0, $stats['total'] - $stats['closed']);
        $borPercent = $operationalDenominator > 0
            ? round(($stats['occupied'] / $operationalDenominator) * 100, 1)
            : 0.0;

        return [
            'all_wards' => $allWards,
            'wards' => $wardGroups,
            'stats' => [
                'total' => $stats['total'],
                'available' => $stats['available'],
                'occupied' => $stats['occupied'],
                'housekeeping' => $stats['housekeeping'],
                'unavailable' => $stats['unavailable'],
                'bor_percent' => $borPercent,
            ],
            'candidate_encounters' => $this->listCandidateEncounters(),
        ];
    }

    /**
     * Daftar encounter aktif yang dapat dipilih untuk dimasukkan ke bed kosong:
     * - Encounter RI aktif (untuk penempatan bed baru / transfer bed).
     * - Encounter IGD/RJ/Penunjang aktif milik pasien yang belum memiliki encounter RI aktif
     *   (akan otomatis dieskalasi menjadi Encounter RI baru).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listCandidateEncounters(): array
    {
        $activeEncounters = Encounter::query()
            ->with(['patient', 'dpjp', 'location.parent', 'payer'])
            ->whereNotIn('status', [
                FhirEncounterStatus::FINISHED->value,
                FhirEncounterStatus::CANCELLED->value,
            ])
            ->orderByDesc('admitted_at')
            ->limit(150)
            ->get();

        $patientsWithActiveRi = $activeEncounters
            ->filter(static fn (Encounter $enc): bool => $enc->class === FhirEncounterClass::RI)
            ->pluck('patient_id')
            ->unique()
            ->all();

        $candidates = [];

        foreach ($activeEncounters as $encounter) {
            if ($encounter->class !== FhirEncounterClass::RI && in_array($encounter->patient_id, $patientsWithActiveRi, true)) {
                continue;
            }

            $patient = $encounter->patient;
            $ageLabel = $patient?->birth_date !== null ? $patient->birth_date->age.' th' : null;
            $locationLabel = trim(implode(' → ', array_filter([
                $encounter->location?->parent?->name,
                $encounter->location?->name,
            ])));

            $actionMode = match (true) {
                $encounter->class !== FhirEncounterClass::RI => 'escalate',
                $encounter->status === FhirEncounterStatus::PLANNED || $encounter->location_id === null => 'assign',
                default => 'transfer',
            };

            $candidates[] = [
                'id' => $encounter->id,
                'encounter_number' => $encounter->encounter_number,
                'class' => $encounter->class->value,
                'class_label' => $encounter->class->shortLabel(),
                'status' => $encounter->status->value,
                'status_label' => $encounter->status->label(),
                'action_mode' => $actionMode,
                'patient_id' => $encounter->patient_id,
                'patient_name' => $patient?->full_name ?? '-',
                'patient_mrn' => $patient?->mrn ?? '-',
                'patient_gender' => $patient?->gender ?? 'unknown',
                'patient_age' => $ageLabel,
                'dpjp_id' => $encounter->dpjp_practitioner_id,
                'dpjp_name' => $encounter->dpjp?->full_name ?? '-',
                'payer_name' => $encounter->payer?->name ?? 'Umum / Pribadi',
                'sep_number' => $encounter->sep_number,
                'current_location_id' => $encounter->location_id,
                'current_location_label' => $locationLabel !== '' ? $locationLabel : '-',
                'admitted_at' => $encounter->admitted_at?->format('d/m/Y H:i'),
                'search_blob' => mb_strtolower(implode(' ', array_filter([
                    $encounter->encounter_number,
                    $patient?->full_name,
                    $patient?->mrn,
                    $encounter->class->shortLabel(),
                    $encounter->dpjp?->full_name,
                ]))),
            ];
        }

        return $candidates;
    }

    /**
     * Memasukkan pasien yang telah memiliki Encounter aktif ke bed yang belum terokupasi (`U`)
     * secara atomik (ACID + row-level lock).
     *
     * @return array{encounter: Encounter, mode: 'assigned'|'transferred'|'escalated', source_encounter: ?Encounter}
     *
     * @throws ValidationException
     */
    public function assignEncounterToBed(AssignEncounterToBedDto $dto): array
    {
        return DB::transaction(function () use ($dto): array {
            $bed = $this->masterLookup->lockAndAssertBedAvailable($dto->bedLocationId);

            $hasActiveOccupant = Encounter::query()
                ->where('location_id', $bed->id)
                ->whereNotIn('status', [
                    FhirEncounterStatus::FINISHED->value,
                    FhirEncounterStatus::CANCELLED->value,
                ])
                ->exists();

            if ($hasActiveOccupant) {
                throw ValidationException::withMessages([
                    'bed_id' => 'Bed yang dipilih masih memiliki kunjungan aktif yang menempati lokasi tersebut.',
                ]);
            }

            /** @var Encounter|null $encounter */
            $encounter = Encounter::query()
                ->with(['patient', 'dpjp', 'location'])
                ->whereKey($dto->encounterId)
                ->lockForUpdate()
                ->first();

            if ($encounter === null) {
                throw ValidationException::withMessages([
                    'encounter_id' => 'Kunjungan (Encounter) pasien tidak ditemukan.',
                ]);
            }

            if ($encounter->status->isTerminal()) {
                throw ValidationException::withMessages([
                    'encounter_id' => 'Kunjungan yang sudah selesai atau dibatalkan tidak dapat ditempatkan ke bed.',
                ]);
            }

            $bedWardClass = $bed->effectiveEncounterClass();
            if ($bedWardClass !== null && $bedWardClass->value !== $encounter->class->value) {
                throw ValidationException::withMessages([
                    'encounter_id' => "Pasien dengan jenis kunjungan {$encounter->class->shortLabel()} hanya dapat ditempatkan di Ward {$encounter->class->shortLabel()}. Bed tujuan berada di Ward {$bedWardClass->label()}.",
                ]);
            }

            // Kasus A & B: Encounter bertipe sama dengan Ward tujuan (RI, atau RJ/IGD pada Ward RJ/IGD)
            if ($encounter->class === FhirEncounterClass::RI || ($bedWardClass !== null && $bedWardClass->value === $encounter->class->value)) {
                if ($encounter->location_id === $bed->id) {
                    throw ValidationException::withMessages([
                        'bed_id' => 'Pasien sudah menempati bed yang dipilih.',
                    ]);
                }

                // Kasus A: Encounter berstatus planned / belum menempati lokasi aktif
                if ($encounter->status === FhirEncounterStatus::PLANNED || $encounter->location_id === null) {
                    $now = now();

                    EncounterLocation::query()
                        ->where('encounter_id', $encounter->id)
                        ->whereNull('ended_at')
                        ->update([
                            'status' => 'completed',
                            'ended_at' => $now,
                            'updated_at' => $now,
                        ]);

                    EncounterLocation::query()->create([
                        'encounter_id' => $encounter->id,
                        'location_id' => $bed->id,
                        'status' => 'active',
                        'started_at' => $now,
                    ]);

                    $history = $this->appendStatusHistory(
                        $encounter->status_history ?? [],
                        FhirEncounterStatus::IN_PROGRESS->value,
                        $now->toIso8601String(),
                    );

                    $encounter->forceFill([
                        'location_id' => $bed->id,
                        'service_provider_id' => $bed->organization_id ?? $encounter->service_provider_id,
                        'status' => FhirEncounterStatus::IN_PROGRESS,
                        'care_stage' => $encounter->class->initialCareStage(FhirEncounterStatus::IN_PROGRESS),
                        'status_history' => $history,
                    ])->save();

                    $this->rebuildAndPersistFhirPayload($encounter);

                    $encounter->recordProvenance(
                        activityCode: 'ASSIGN_ENCOUNTER_BED',
                        reason: $dto->reason ?: "Penempatan kunjungan {$encounter->class->value} ({$encounter->encounter_number}) ke bed {$bed->code}",
                        agentId: $dto->actorUserId,
                    );

                    event(new EncounterLocationAssigned(
                        tenantId: (string) TenantContext::id(),
                        encounterId: $encounter->id,
                        locationId: $bed->id,
                        encounterClass: $encounter->class->value,
                        actorUserId: $dto->actorUserId,
                    ));

                    return [
                        'encounter' => $encounter->refresh()->load(['patient', 'dpjp', 'location.parent']),
                        'mode' => 'assigned',
                        'source_encounter' => null,
                    ];
                }

                // Kasus B: Encounter aktif yang pindah ke bed tujuan (bed lama -> H bila bertipe bed, bed baru -> O)
                $transferred = $this->encounterAdmissionService->transferLocation(
                    $encounter,
                    new TransferEncounterLocationDto(
                        newLocationId: $bed->id,
                        actorUserId: $dto->actorUserId,
                        reason: $dto->reason ?: "Pindah bed melalui Manajemen Bed ke {$bed->code}",
                    ),
                );

                return [
                    'encounter' => $transferred,
                    'mode' => 'transferred',
                    'source_encounter' => null,
                ];
            }

            // Kasus C: Encounter IGD / RJ / Penunjang -> Eskalasi ke Rawat Inap (RI)
            $hasActiveRi = Encounter::query()
                ->where('patient_id', $encounter->patient_id)
                ->where('class', FhirEncounterClass::RI->value)
                ->whereNotIn('status', [
                    FhirEncounterStatus::FINISHED->value,
                    FhirEncounterStatus::CANCELLED->value,
                ])
                ->exists();

            if ($hasActiveRi) {
                throw ValidationException::withMessages([
                    'encounter_id' => 'Pasien sudah memiliki kunjungan Rawat Inap (RI) yang aktif.',
                ]);
            }

            $targetDpjpId = $dto->dpjpPractitionerId ?: $encounter->dpjp_practitioner_id;
            $dpjp = $targetDpjpId !== null ? $this->masterLookup->findPractitioner($targetDpjpId) : null;

            if ($dpjp === null || ! $dpjp->is_active) {
                throw ValidationException::withMessages([
                    'dpjp_practitioner_id' => 'DPJP Rawat Inap tidak ditemukan atau tidak aktif.',
                ]);
            }

            $now = now();
            $sourceHistory = $this->appendStatusHistory(
                $encounter->status_history ?? [],
                FhirEncounterStatus::FINISHED->value,
                $now->toIso8601String(),
            );

            // Tutup encounter IGD/RJ asal dengan disposisi admitted_inpatient
            EncounterLocation::query()
                ->where('encounter_id', $encounter->id)
                ->whereNull('ended_at')
                ->update([
                    'status' => 'completed',
                    'ended_at' => $now,
                    'updated_at' => $now,
                ]);

            $encounter->forceFill([
                'status' => FhirEncounterStatus::FINISHED,
                'care_stage' => EncounterCareStage::COMPLETED,
                'discharged_at' => $now,
                'discharge_disposition' => 'admitted_inpatient',
                'status_history' => $sourceHistory,
            ])->save();

            if ($encounter->appointment_id !== null) {
                $encounter->appointment()
                    ->whereIn('status', [FhirAppointmentStatus::BOOKED->value, FhirAppointmentStatus::ARRIVED->value])
                    ->update([
                        'status' => FhirAppointmentStatus::FULFILLED->value,
                        'updated_at' => $now,
                    ]);
            }

            $this->rebuildAndPersistFhirPayload($encounter);

            // Buat Encounter RI baru di bed tujuan (atomic + auto-occupy bed U -> O)
            $reasonText = $dto->reason !== null && trim($dto->reason) !== ''
                ? trim($dto->reason)
                : trim("Rujukan Rawat Inap dari {$encounter->encounter_number}".($encounter->reason_text ? " — {$encounter->reason_text}" : ''));

            $inpatientEncounter = $this->encounterAdmissionService->admit(new CreateEncounterDto(
                patientId: $encounter->patient_id,
                class: FhirEncounterClass::RI,
                dpjpPractitionerId: $dpjp->id,
                locationId: $bed->id,
                registeredByUserId: $dto->actorUserId,
                serviceProviderId: $bed->organization_id ?? $encounter->service_provider_id,
                payerId: $encounter->payer_id,
                sepNumber: $dto->sepNumber !== null && trim($dto->sepNumber) !== '' ? trim($dto->sepNumber) : $encounter->sep_number,
                priority: $encounter->priority_code,
                admissionSource: strtolower($encounter->class->value),
                reasonText: $reasonText,
                initialStatus: FhirEncounterStatus::IN_PROGRESS,
            ));

            $encounter->recordProvenance(
                activityCode: 'ESCALATE_TO_INPATIENT',
                reason: "Dieskalasi ke Rawat Inap ({$inpatientEncounter->encounter_number}) pada bed {$bed->code}",
                agentId: $dto->actorUserId,
            );

            event(new EncounterDischarged(
                tenantId: (string) TenantContext::id(),
                encounterId: $encounter->id,
                locationId: $encounter->location_id,
                encounterClass: $encounter->class->value,
                actorUserId: $dto->actorUserId,
            ));

            return [
                'encounter' => $inpatientEncounter,
                'mode' => 'escalated',
                'source_encounter' => $encounter->refresh(),
            ];
        });
    }

    /**
     * Menandai bed berstatus Housekeeping (H) menjadi Unoccupied (U) siap ditempati.
     *
     * @throws ValidationException
     */
    public function markBedReady(string $bedLocationId, string $actorUserId): Location
    {
        $hasActiveOccupant = Encounter::query()
            ->where('location_id', $bedLocationId)
            ->whereNotIn('status', [
                FhirEncounterStatus::FINISHED->value,
                FhirEncounterStatus::CANCELLED->value,
            ])
            ->exists();

        if ($hasActiveOccupant) {
            throw ValidationException::withMessages([
                'bed_id' => 'Bed masih memiliki kunjungan aktif sehingga tidak dapat ditandai tersedia.',
            ]);
        }

        return $this->bedStatusTransition->markHousekeepingBedReady($bedLocationId, $actorUserId);
    }

    /**
     * @param  Collection<int, Location>  $beds
     * @param  Collection<string, Encounter>  $occupantByBedId
     * @param  array{total: int, available: int, occupied: int, housekeeping: int, unavailable: int, closed: int}  $stats
     * @return array<string, mixed>|null
     */
    private function buildRoomPayload(
        Location $ward,
        ?Location $room,
        Collection $beds,
        ?InpatientRoomTariffDto $tariff,
        Collection $occupantByBedId,
        array &$stats,
        int &$wardTotalBeds,
        int &$wardOccupiedBeds,
        int &$wardAvailableBeds,
        string $statusFilter,
        string $careClassFilter,
        string $search,
    ): ?array {
        $roomName = $room?->name ?? 'Area Bangsal (Tanpa Kamar)';
        $roomCode = $room?->code ?? $ward->code;

        $occupantGenders = [];
        $allBedCards = [];
        $roomTotal = 0;
        $roomOccupied = 0;
        $roomAvailable = 0;

        foreach ($beds as $bed) {
            $opStatus = $bed->operational_status ?? FhirLocationOperationalStatus::UNOCCUPIED;
            /** @var Encounter|null $occupant */
            $occupant = $occupantByBedId->get($bed->id);

            $stats['total']++;
            $wardTotalBeds++;
            $roomTotal++;

            match ($opStatus) {
                FhirLocationOperationalStatus::UNOCCUPIED => (function () use (&$stats, &$wardAvailableBeds, &$roomAvailable): void {
                    $stats['available']++;
                    $wardAvailableBeds++;
                    $roomAvailable++;
                })(),
                FhirLocationOperationalStatus::OCCUPIED => (function () use (&$stats, &$wardOccupiedBeds, &$roomOccupied): void {
                    $stats['occupied']++;
                    $wardOccupiedBeds++;
                    $roomOccupied++;
                })(),
                FhirLocationOperationalStatus::HOUSEKEEPING => $stats['housekeeping']++,
                FhirLocationOperationalStatus::CLOSED => (function () use (&$stats): void {
                    $stats['unavailable']++;
                    $stats['closed']++;
                })(),
                FhirLocationOperationalStatus::CONTAMINATED, FhirLocationOperationalStatus::ISOLATED => $stats['unavailable']++,
            };

            if ($occupant?->patient?->gender !== null && in_array($occupant->patient->gender, ['male', 'female'], true)) {
                $occupantGenders[] = $occupant->patient->gender;
            }

            $canAssign = $opStatus === FhirLocationOperationalStatus::UNOCCUPIED && $occupant === null;
            $canMarkReady = $opStatus === FhirLocationOperationalStatus::HOUSEKEEPING && $occupant === null;

            $losDays = $occupant?->admitted_at !== null
                ? max(1, (int) $occupant->admitted_at->startOfDay()->diffInDays(now()->startOfDay()) + 1)
                : null;

            $allBedCards[] = [
                'id' => $bed->id,
                'code' => $bed->code,
                'name' => $bed->name,
                'operational_status' => $opStatus,
                'can_assign' => $canAssign,
                'can_mark_ready' => $canMarkReady,
                'occupant' => $occupant !== null ? [
                    'encounter_id' => $occupant->id,
                    'encounter_number' => $occupant->encounter_number,
                    'class_label' => $occupant->class->shortLabel(),
                    'status_label' => $occupant->status->label(),
                    'patient_name' => $occupant->patient?->full_name ?? '-',
                    'patient_mrn' => $occupant->patient?->mrn ?? '-',
                    'patient_gender' => $occupant->patient?->gender ?? 'unknown',
                    'patient_age' => $occupant->patient?->birth_date !== null ? $occupant->patient->birth_date->age.' th' : null,
                    'dpjp_name' => $occupant->dpjp?->full_name ?? '-',
                    'payer_name' => $occupant->payer?->name ?? 'Umum / Pribadi',
                    'admitted_at' => $occupant->admitted_at?->format('d/m/Y H:i'),
                    'los_days' => $losDays,
                ] : null,
            ];
        }

        // Filter berdasarkan kelas kamar
        if ($careClassFilter !== '' && $tariff?->careClass->value !== $careClassFilter) {
            return null;
        }

        // Filter berdasarkan status bed & pencarian
        $wardRoomMatchesSearch = $search === ''
            || str_contains(mb_strtolower($ward->name.' '.$ward->code.' '.$roomName.' '.$roomCode), $search);

        $filteredBeds = array_values(array_filter(
            $allBedCards,
            static function (array $bedCard) use ($statusFilter, $search, $wardRoomMatchesSearch): bool {
                /** @var FhirLocationOperationalStatus $op */
                $op = $bedCard['operational_status'];

                if ($statusFilter !== '') {
                    if ($statusFilter === 'unavailable') {
                        if (! in_array($op, [
                            FhirLocationOperationalStatus::CLOSED,
                            FhirLocationOperationalStatus::CONTAMINATED,
                            FhirLocationOperationalStatus::ISOLATED,
                        ], true)) {
                            return false;
                        }
                    } elseif ($op->value !== $statusFilter) {
                        return false;
                    }
                }

                if ($search !== '' && ! $wardRoomMatchesSearch) {
                    $occ = $bedCard['occupant'];
                    $bedBlob = mb_strtolower(implode(' ', array_filter([
                        $bedCard['code'],
                        $bedCard['name'],
                        $occ['patient_name'] ?? null,
                        $occ['patient_mrn'] ?? null,
                        $occ['encounter_number'] ?? null,
                        $occ['dpjp_name'] ?? null,
                    ])));

                    if (! str_contains($bedBlob, $search)) {
                        return false;
                    }
                }

                return true;
            },
        ));

        if ($filteredBeds === [] && ($statusFilter !== '' || $search !== '')) {
            return null;
        }

        return [
            'id' => $room?->id,
            'code' => $roomCode,
            'name' => $roomName,
            'is_virtual' => $room === null,
            'tariff' => $tariff,
            'occupant_genders' => array_values(array_unique($occupantGenders)),
            'total_beds' => $roomTotal,
            'occupied_beds' => $roomOccupied,
            'available_beds' => $roomAvailable,
            'is_full' => $roomTotal > 0 && $roomAvailable === 0,
            'beds' => $filteredBeds,
        ];
    }

    /**
     * Menyusun hierarki berjenjang Ward -> Ruangan -> Bed untuk form Transfer Bed di detail kunjungan,
     * lengkap dengan indikator `is_full` per Ruangan (semua bed terisi/tidak tersedia) dan per Ward
     * (semua ruangan full).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildTransferHierarchy(?string $currentLocationId = null, ?string $encounterClass = null): array
    {
        $board = $this->buildBoardData();
        $hierarchy = [];

        foreach ($board['wards'] as $ward) {
            if ($encounterClass !== null && $ward['encounter_class_value'] !== null && $ward['encounter_class_value'] !== $encounterClass) {
                continue;
            }
            $rooms = [];
            $wardTotalBeds = 0;
            $wardAvailableBeds = 0;

            foreach ($ward['rooms'] as $room) {
                $beds = [];
                $roomTotalBeds = 0;
                $roomAvailableBeds = 0;

                foreach ($room['beds'] as $bed) {
                    /** @var FhirLocationOperationalStatus $op */
                    $op = $bed['operational_status'];
                    $isCurrent = $currentLocationId !== null && $bed['id'] === $currentLocationId;
                    $isAvailable = (bool) $bed['can_assign'] && ! $isCurrent;

                    $roomTotalBeds++;
                    $wardTotalBeds++;
                    if ($isAvailable) {
                        $roomAvailableBeds++;
                        $wardAvailableBeds++;
                    }

                    $beds[] = [
                        'id' => $bed['id'],
                        'code' => $bed['code'],
                        'name' => $bed['name'],
                        'operational_status' => $op->value,
                        'status_label' => $isCurrent ? 'Bed Saat Ini' : $op->labelId(),
                        'is_available' => $isAvailable,
                        'is_current' => $isCurrent,
                        'occupant_name' => $bed['occupant']['patient_name'] ?? null,
                    ];
                }

                if ($beds === []) {
                    continue;
                }

                /** @var InpatientRoomTariffDto|null $tariff */
                $tariff = $room['tariff'];
                $tariffLabel = $tariff !== null
                    ? $tariff->careClass->label().' • Rp '.number_format($tariff->amount, 0, ',', '.').'/malam'
                    : null;

                $rooms[] = [
                    'id' => $room['id'] ?? '__direct__'.$ward['id'],
                    'code' => $room['code'],
                    'name' => $room['name'],
                    'tariff_label' => $tariffLabel,
                    'total_beds' => $roomTotalBeds,
                    'available_beds' => $roomAvailableBeds,
                    'is_full' => $roomTotalBeds > 0 && $roomAvailableBeds === 0,
                    'beds' => $beds,
                ];
            }

            if ($rooms === []) {
                continue;
            }

            $allRoomsFull = collect($rooms)->every(static fn (array $r): bool => $r['is_full'] === true);

            $hierarchy[] = [
                'id' => $ward['id'],
                'code' => $ward['code'],
                'name' => $ward['name'],
                'breadcrumb' => $ward['breadcrumb'],
                'total_beds' => $wardTotalBeds,
                'available_beds' => $wardAvailableBeds,
                'is_full' => $allRoomsFull || ($wardTotalBeds > 0 && $wardAvailableBeds === 0),
                'rooms' => $rooms,
            ];
        }

        return $hierarchy;
    }

    private function rebuildAndPersistFhirPayload(Encounter $encounter): void
    {
        $encounter->unsetRelations();
        $payload = $this->fhirBuilder->build($encounter);
        $encounter->forceFill(['fhir_payload' => $payload])->save();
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
}
