<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Modules\Clinical\Domain\Enums\FhirAppointmentStatus;
use App\Modules\Clinical\Http\Requests\CancelAppointmentRequest;
use App\Modules\Clinical\Http\Requests\StoreAppointmentRequest;
use App\Modules\Clinical\Models\Appointment;
use App\Modules\Clinical\Services\AppointmentService;
use App\Modules\Master\Contracts\EncounterMasterLookupInterface;
use App\Modules\Patient\Contracts\PatientLookupInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointmentService,
        private readonly EncounterMasterLookupInterface $masterLookup,
        private readonly PatientLookupInterface $patientLookup,
    ) {}

    public function index(Request $request): View
    {
        $statusFilter = $request->string('status')->trim()->toString();
        $dateFilter = $request->string('date')->trim()->toString();
        $preselectedPatientId = $request->string('patient_id')->trim()->toString();

        $query = Appointment::query()
            ->with(['patient', 'practitioner', 'location', 'payer', 'scheduleSlot', 'encounter'])
            ->orderByDesc('scheduled_at');

        if ($statusFilter !== '') {
            $query->where('status', $statusFilter);
        }

        if ($dateFilter !== '') {
            $query->whereDate('scheduled_at', $dateFilter);
        }

        return view('clinical::admission.appointments.index', [
            'appointments' => $query->limit(50)->get(),
            'availableSlots' => $this->masterLookup->listAvailableScheduleSlots($dateFilter !== '' ? $dateFilter : null),
            'patients' => $this->patientLookup->search(null, 100),
            'payers' => $this->masterLookup->listActivePayers(),
            'statuses' => FhirAppointmentStatus::cases(),
            'statusFilter' => $statusFilter,
            'dateFilter' => $dateFilter,
            'preselectedPatientId' => $preselectedPatientId,
        ]);
    }

    public function store(StoreAppointmentRequest $request): RedirectResponse
    {
        $appointment = $this->appointmentService->book($request->toDto());

        return redirect()
            ->route('admission.clinical.appointments.index')
            ->with('status', "Booking slot berhasil dibuat dengan nomor antrean {$appointment->queue_number}.");
    }

    public function checkIn(Request $request, Appointment $appointment): RedirectResponse
    {
        $sepNumber = $request->string('sep_number')->trim()->toString();
        $encounter = $this->appointmentService->checkIn(
            $appointment,
            (string) $request->user()->id,
            $sepNumber !== '' ? $sepNumber : null,
        );

        return redirect()
            ->route('admission.clinical.encounters.show', $encounter)
            ->with('status', "Pasien berhasil check-in. Kunjungan {$encounter->encounter_number} siap diperiksa perawat poli.");
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): RedirectResponse
    {
        $this->appointmentService->cancel(
            $appointment,
            (string) $request->user()->id,
            (string) $request->validated('cancel_reason'),
        );

        return redirect()
            ->route('admission.clinical.appointments.index')
            ->with('status', 'Reservasi jadwal dibatalkan dan slot praktik dikembalikan menjadi tersedia.');
    }
}
