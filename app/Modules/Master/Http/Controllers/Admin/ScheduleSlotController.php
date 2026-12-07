<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Http\Requests\BlockDoctorLeaveRequest;
use App\Modules\Master\Http\Requests\GenerateSlotsRequest;
use App\Modules\Master\Http\Requests\SaveScheduleRequest;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Models\ScheduleSlot;
use App\Modules\Master\Services\FhirScheduleSlotPayloadBuilder;
use App\Modules\Master\Services\ScheduleSlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ScheduleSlotController extends Controller
{
    public function __construct(
        private readonly ScheduleSlotService $scheduleSlotService,
        private readonly FhirScheduleSlotPayloadBuilder $fhirBuilder,
    ) {}

    public function index(Request $request): View
    {
        $practitionerFilter = $request->string('practitioner_id')->trim()->toString();
        $slotDateFilter = $request->string('slot_date')->trim()->toString();
        $slotStatusFilter = $request->string('slot_status')->trim()->toString();

        $schedulesQuery = Schedule::query()
            ->with(['practitionerRole.practitioner', 'location'])
            ->orderBy('day_of_week')
            ->orderBy('start_time');

        if ($practitionerFilter !== '') {
            $schedulesQuery->whereHas('practitionerRole', static fn ($q) => $q->where('practitioner_id', $practitionerFilter));
        }

        $slotsQuery = ScheduleSlot::query()
            ->with(['schedule.practitionerRole.practitioner', 'schedule.location'])
            ->orderBy('start_at');

        if ($practitionerFilter !== '') {
            $slotsQuery->whereHas('schedule.practitionerRole', static fn ($q) => $q->where('practitioner_id', $practitionerFilter));
        }

        if ($slotDateFilter !== '') {
            $slotsQuery->whereDate('start_at', $slotDateFilter);
        } else {
            $slotsQuery->where('start_at', '>=', now()->startOfDay());
        }

        if ($slotStatusFilter !== '') {
            $slotsQuery->where('status', $slotStatusFilter);
        }

        return view('master::admin.schedules.index', [
            'schedules' => $schedulesQuery->get(),
            'slots' => $slotsQuery->limit(120)->get(),
            'practitioners' => Practitioner::query()->where('is_active', true)->orderBy('full_name')->get(),
            'locations' => Location::query()
                ->where('fhir_status', 'active')
                ->whereIn('physical_type', [
                    FhirLocationPhysicalType::RO->value,
                    FhirLocationPhysicalType::WA->value,
                    FhirLocationPhysicalType::AREA->value,
                ])
                ->orderBy('name')
                ->get(),
            'practitionerFilter' => $practitionerFilter,
            'slotDateFilter' => $slotDateFilter,
            'slotStatusFilter' => $slotStatusFilter,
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
        $schedule = $this->scheduleSlotService->createSchedule($request->toDto(), (string) $request->user()->id);

        return redirect()
            ->route('admin.master.schedules.index')
            ->with('status', "Jadwal praktik hari {$schedule->dayLabel()} berhasil ditambahkan.");
    }

    public function update(SaveScheduleRequest $request, Schedule $schedule): RedirectResponse
    {
        $updated = $this->scheduleSlotService->updateSchedule($schedule, $request->toDto(), (string) $request->user()->id);

        return redirect()
            ->route('admin.master.schedules.index')
            ->with('status', "Jadwal praktik hari {$updated->dayLabel()} berhasil diperbarui.");
    }

    public function toggle(Request $request, Schedule $schedule): RedirectResponse
    {
        $updated = $this->scheduleSlotService->toggleScheduleActive($schedule, (string) $request->user()->id);
        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.schedules.index')
            ->with('status', "Jadwal praktik berhasil {$state}.");
    }

    public function generateSlots(GenerateSlotsRequest $request): RedirectResponse
    {
        $result = $this->scheduleSlotService->generateSlots($request->toDto(), (string) $request->user()->id);

        return redirect()
            ->route('admin.master.schedules.index')
            ->with('status', "Generate slot selesai: {$result['created']} slot baru dibuat, {$result['skipped']} slot eksisting dilewati.");
    }

    public function toggleSlotBlock(Request $request, ScheduleSlot $slot): RedirectResponse
    {
        $reason = $request->string('block_reason')->trim()->toString();
        $updated = $this->scheduleSlotService->toggleSlotBlock($slot, $reason !== '' ? $reason : null, (string) $request->user()->id);
        $label = $updated->status === 'blocked' ? 'diblokir (busy-unavailable)' : 'dibuka kembali (free)';

        return redirect()
            ->route('admin.master.schedules.index')
            ->with('status', "Slot {$updated->start_at->format('d/m H:i')} berhasil {$label}.");
    }

    public function blockDoctorLeave(BlockDoctorLeaveRequest $request): RedirectResponse
    {
        $result = $this->scheduleSlotService->blockSlotsForLeave($request->toDto(), (string) $request->user()->id);

        $msg = "Blokir cuti dokter selesai: {$result['blocked']} slot diblokir.";
        if ($result['skipped_busy'] > 0) {
            $msg .= " ({$result['skipped_busy']} slot sudah terpesan pasien dan perlu penjadwalan ulang).";
        }

        return redirect()
            ->route('admin.master.schedules.index')
            ->with('status', $msg);
    }

    public function scheduleFhirJson(Schedule $schedule): JsonResponse
    {
        return response()->json(
            $this->fhirBuilder->buildSchedule($schedule),
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }

    public function slotFhirJson(ScheduleSlot $slot): JsonResponse
    {
        return response()->json(
            $this->fhirBuilder->buildSlot($slot),
            200,
            ['Content-Type' => 'application/fhir+json'],
        );
    }
}
