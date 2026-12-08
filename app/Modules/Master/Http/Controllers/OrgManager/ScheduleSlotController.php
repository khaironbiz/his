<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\OrgManager;

use App\Http\Controllers\Controller;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Http\Requests\GenerateSlotsRequest;
use App\Modules\Master\Http\Requests\SaveScheduleRequest;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\ScheduleSlot;
use App\Modules\Master\Services\ScheduleSlotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ScheduleSlotController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
        private readonly ScheduleSlotService $scheduleSlotService,
    ) {}

    public function index(Request $request): View
    {
        $userId = (string) $request->user()?->id;
        $managedIds = $this->organizationScope->managedOrganizationIds($userId, OrganizationScopeInterface::CAPABILITY_SCHEDULES);

        $schedules = $managedIds === []
            ? collect()
            : Schedule::query()
                ->whereHas('location', static fn ($q) => $q->whereIn('organization_id', $managedIds))
                ->with(['practitionerRole.practitioner', 'location.organization'])
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get();

        $slots = $managedIds === []
            ? collect()
            : ScheduleSlot::query()
                ->whereHas('schedule.location', static fn ($q) => $q->whereIn('organization_id', $managedIds))
                ->where('start_at', '>=', now()->startOfDay())
                ->with(['schedule.practitionerRole.practitioner', 'schedule.location'])
                ->orderBy('start_at')
                ->limit(100)
                ->get();

        $locations = $managedIds === []
            ? collect()
            : Location::query()
                ->whereIn('organization_id', $managedIds)
                ->where('fhir_status', 'active')
                ->whereIn('physical_type', [
                    FhirLocationPhysicalType::RO->value,
                    FhirLocationPhysicalType::WA->value,
                    FhirLocationPhysicalType::AREA->value,
                ])
                ->orderBy('name')
                ->get();

        return view('master::org_manager.schedules.index', [
            'schedules' => $schedules,
            'slots' => $slots,
            'practitioners' => Practitioner::query()->where('is_active', true)->orderBy('full_name')->get(),
            'locations' => $locations,
            'days' => [
                1 => 'Senin',
                2 => 'Selasa',
                3 => 'Rabu',
                4 => 'Kamis',
                5 => 'Jumat',
                6 => 'Sabtu',
                7 => 'Minggu',
            ],
        ]);
    }

    public function store(SaveScheduleRequest $request): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $dto = $request->toDto();

        /** @var Location|null $location */
        $location = Location::query()->find($dto->locationId);

        abort_if(
            $location === null
            || $location->organization_id === null
            || ! $this->organizationScope->canManageOrganization($userId, $location->organization_id, OrganizationScopeInterface::CAPABILITY_SCHEDULES),
            403,
            'Lokasi jadwal berada di luar cakupan pengelolaan jadwal Anda.'
        );

        $this->scheduleSlotService->createSchedule($dto, actorUserId: $userId);

        return redirect()
            ->route('org_manager.schedules.index')
            ->with('status', 'Jadwal praktik unit berhasil ditambahkan.');
    }

    public function toggle(Request $request, Schedule $schedule): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $schedule->loadMissing('location');

        abort_if(
            $schedule->location?->organization_id === null
            || ! $this->organizationScope->canManageOrganization($userId, $schedule->location->organization_id, OrganizationScopeInterface::CAPABILITY_SCHEDULES),
            403,
            'Jadwal ini berada di luar cakupan pengelolaan Anda.'
        );

        $updated = $this->scheduleSlotService->toggleSchedule($schedule, actorUserId: $userId);

        return redirect()
            ->route('org_manager.schedules.index')
            ->with('status', sprintf('Jadwal praktik kini %s.', $updated->is_active ? 'AKTIF' : 'NONAKTIF'));
    }

    public function generateSlots(GenerateSlotsRequest $request): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $dto = $request->toDto();

        abort_if($dto->scheduleId === null, 403, 'Manager organisasi wajib memilih jadwal unit tertentu.');

        /** @var Schedule|null $schedule */
        $schedule = Schedule::query()->with('location')->find($dto->scheduleId);

        abort_if(
            $schedule?->location?->organization_id === null
            || ! $this->organizationScope->canManageOrganization($userId, $schedule->location->organization_id, OrganizationScopeInterface::CAPABILITY_SCHEDULES),
            403,
            'Jadwal yang dipilih berada di luar cakupan pengelolaan Anda.'
        );

        $result = $this->scheduleSlotService->generateSlots($dto, actorUserId: $userId);

        return redirect()
            ->route('org_manager.schedules.index')
            ->with('status', sprintf('Berhasil generate %d slot baru (lewati %d slot eksisting).', $result['created'], $result['skipped']));
    }

    public function toggleSlotBlock(Request $request, ScheduleSlot $slot): RedirectResponse
    {
        $userId = (string) $request->user()?->id;
        $slot->loadMissing('schedule.location');
        $orgId = $slot->schedule?->location?->organization_id;

        abort_if(
            $orgId === null
            || ! $this->organizationScope->canManageOrganization($userId, $orgId, OrganizationScopeInterface::CAPABILITY_SCHEDULES),
            403,
            'Slot jadwal ini berada di luar cakupan pengelolaan Anda.'
        );

        $this->scheduleSlotService->toggleSlotBlock(
            $slot,
            reason: $request->filled('reason') ? $request->string('reason')->trim()->toString() : null,
            actorUserId: $userId,
        );

        return redirect()
            ->route('org_manager.schedules.index')
            ->with('status', 'Status blokir slot jadwal unit berhasil diperbarui.');
    }
}
