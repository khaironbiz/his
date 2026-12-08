<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Contracts\InpatientRoomTariffReaderInterface;
use App\Modules\Clinical\Domain\Enums\FhirEncounterClass;
use App\Modules\Clinical\Domain\Enums\FhirEncounterPriority;
use App\Modules\Clinical\Domain\Enums\FhirEncounterStatus;
use App\Modules\Clinical\Http\Requests\StoreEncounterRequest;
use App\Modules\Clinical\Http\Requests\TransferEncounterLocationRequest;
use App\Modules\Clinical\Http\Requests\UpdateEncounterDpjpRequest;
use App\Modules\Clinical\Http\Requests\UpdateEncounterStatusRequest;
use App\Modules\Clinical\Models\Encounter;
use App\Modules\Clinical\Services\BedManagementService;
use App\Modules\Clinical\Services\EncounterAdmissionService;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Master\Domain\Enums\FhirLocationOperationalStatus;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Patient\Contracts\PatientLookupInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class EncounterController extends Controller
{
    public function __construct(
        private readonly EncounterAdmissionService $encounterService,
        private readonly BedManagementService $bedManagementService,
        private readonly EncounterMasterLookupInterface $masterLookup,
        private readonly PatientLookupInterface $patientLookup,
        private readonly InpatientRoomTariffReaderInterface $roomTariffReader,
    ) {}

    public function index(Request $request): View
    {
        $classFilter = $request->string('class')->trim()->toString();
        $statusFilter = $request->string('status')->trim()->toString();
        $search = $request->string('q')->trim()->toString();
        $preselectedPatientId = $request->string('patient_id')->trim()->toString();

        $query = Encounter::query()
            ->with(['patient', 'dpjp', 'location.parent', 'payer'])
            ->orderByDesc('admitted_at');

        if ($classFilter !== '') {
            $query->where('class', $classFilter);
        }

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        if ($search !== '') {
            $query->where(static function ($q) use ($search): void {
                $q->where('encounter_number', 'like', "%{$search}%")
                    ->orWhere('queue_number', 'like', "%{$search}%")
                    ->orWhereHas('patient', static function ($pq) use ($search): void {
                        $pq->where('mrn', 'like', "%{$search}%")
                            ->orWhere('full_name', 'like', "%{$search}%");
                    });
            });
        }

        $encounters = $query->limit(50)->get();

        $todayStart = now()->startOfDay();
        $stats = [
            'today_total' => Encounter::query()->where('admitted_at', '>=', $todayStart)->count(),
            'arrived' => Encounter::query()->where('status', FhirEncounterStatus::ARRIVED->value)->count(),
            'in_progress' => Encounter::query()->whereIn('status', [FhirEncounterStatus::TRIAGED->value, FhirEncounterStatus::IN_PROGRESS->value])->count(),
            'available_beds' => $this->masterLookup->listActiveLocations(
                [FhirLocationPhysicalType::BD],
                FhirLocationOperationalStatus::UNOCCUPIED,
            )->count(),
        ];

        $outpatientLocations = $this->masterLookup->listActiveLocations([
            FhirLocationPhysicalType::RO,
            FhirLocationPhysicalType::WA,
            FhirLocationPhysicalType::AREA,
        ]);
        $availableBeds = $this->masterLookup->listActiveLocations(
            [FhirLocationPhysicalType::BD],
            FhirLocationOperationalStatus::UNOCCUPIED,
        );

        $bedTariffIds = $availableBeds
            ->map(static fn ($bed): ?string => $bed->effectiveRoomTariffId())
            ->filter()
            ->unique()
            ->values()
            ->all();

        return view('clinical::admission.encounters.index', [
            'encounters' => $encounters,
            'stats' => $stats,
            'patients' => $this->patientLookup->search(null, 100),
            'practitioners' => $this->masterLookup->listActivePractitioners(),
            'outpatientLocations' => $outpatientLocations,
            'availableBeds' => $availableBeds,
            'bedTariffMap' => $this->roomTariffReader->findRoomTariffsByIds($bedTariffIds),
            'organizations' => $this->masterLookup->listActiveOrganizations(),
            'payers' => $this->masterLookup->listActivePayers(),
            'classes' => FhirEncounterClass::cases(),
            'statuses' => FhirEncounterStatus::cases(),
            'priorities' => FhirEncounterPriority::cases(),
            'classFilter' => $classFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'preselectedPatientId' => $preselectedPatientId,
        ]);
    }

    public function store(StoreEncounterRequest $request): RedirectResponse
    {
        $encounter = $this->encounterService->admit($request->toDto());

        return redirect()
            ->route('admission.clinical.encounters.show', $encounter)
            ->with('status', "Kunjungan {$encounter->encounter_number} berhasil didaftarkan.");
    }

    public function show(Encounter $encounter): View
    {
        $encounter->load([
            'patient',
            'appointment',
            'dpjp',
            'location.parent.parent',
            'serviceProvider',
            'payer',
            'participants.practitioner',
            'encounterLocations.location.parent',
        ]);

        $transferLocations = $encounter->class === FhirEncounterClass::RI
            ? $this->masterLookup->listActiveLocations([FhirLocationPhysicalType::BD], FhirLocationOperationalStatus::UNOCCUPIED)
            : $this->masterLookup->listActiveLocations([FhirLocationPhysicalType::RO, FhirLocationPhysicalType::WA, FhirLocationPhysicalType::AREA, FhirLocationPhysicalType::BD]);

        $tariffIds = collect([$encounter->location?->effectiveRoomTariffId()])
            ->merge($transferLocations->map(static fn ($loc): ?string => $loc->effectiveRoomTariffId()))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $tariffMap = $this->roomTariffReader->findRoomTariffsByIds($tariffIds);
        $activeTariffId = $encounter->location?->effectiveRoomTariffId();

        $transferWardHierarchy = $this->bedManagementService->buildTransferHierarchy(
            currentLocationId: $encounter->location_id,
            encounterClass: $encounter->class->value,
        );

        return view('clinical::admission.encounters.show', [
            'encounter' => $encounter,
            'allowedTransitions' => $encounter->status->allowedTransitions($encounter->class),
            'transferLocations' => $transferLocations,
            'transferWardHierarchy' => $transferWardHierarchy,
            'activeRoomTariff' => $activeTariffId ? ($tariffMap[$activeTariffId] ?? null) : null,
            'tariffMap' => $tariffMap,
            'practitioners' => $this->masterLookup->listActivePractitioners(),
            'fhirJson' => $this->encounterService->buildFhirJson($encounter),
        ]);
    }

    public function updateStatus(UpdateEncounterStatusRequest $request, Encounter $encounter): RedirectResponse
    {
        $updated = $this->encounterService->transitionStatus($encounter, $request->toDto());

        return redirect()
            ->route('admission.clinical.encounters.show', $updated)
            ->with('status', "Status kunjungan diperbarui menjadi {$updated->status->label()}.");
    }

    public function transferLocation(TransferEncounterLocationRequest $request, Encounter $encounter): RedirectResponse
    {
        $updated = $this->encounterService->transferLocation($encounter, $request->toDto());

        return redirect()
            ->route('admission.clinical.encounters.show', $updated)
            ->with('status', 'Lokasi/bed kunjungan berhasil dipindahkan.');
    }

    public function updateDpjp(UpdateEncounterDpjpRequest $request, Encounter $encounter): RedirectResponse
    {
        $updated = $this->encounterService->updateDpjp(
            $encounter,
            (string) $request->validated('dpjp_practitioner_id'),
            (string) $request->user()->id,
        );

        return redirect()
            ->route('admission.clinical.encounters.show', $updated)
            ->with('status', 'DPJP kunjungan berhasil diperbarui.');
    }

    public function fhirJson(Encounter $encounter): JsonResponse
    {
        return response()->json(
            $this->encounterService->buildFhirJson($encounter),
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }
}
