<?php

declare(strict_types=1);

namespace App\Modules\Patient\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Modules\Patient\Domain\Enums\KemenkesCodebook;
use App\Modules\Patient\Http\Requests\RegisterPatientRequest;
use App\Modules\Patient\Models\Patient;
use App\Modules\Patient\Services\PatientRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PatientRegistrationController extends Controller
{
    public function __construct(
        private readonly PatientRegistrationService $registrationService,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $patients = Patient::query()
            ->with(['identifiers', 'contacts'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('mrn', 'like', "%{$search}%")
                        ->orWhere('full_name', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('patient::admission.registrations.index', [
            'patients' => $patients,
            'search' => $search,
            'religions' => KemenkesCodebook::RELIGIONS,
            'maritalStatuses' => KemenkesCodebook::MARITAL_STATUSES,
            'educations' => KemenkesCodebook::EDUCATIONS,
            'occupations' => KemenkesCodebook::OCCUPATIONS,
        ]);
    }

    public function store(RegisterPatientRequest $request): RedirectResponse
    {
        $patient = $this->registrationService->register($request->toDto());

        return redirect()
            ->route('admission.patient.registrations.index')
            ->with('status', sprintf('Pasien %s berhasil didaftarkan dengan No. RM %s.', $patient->full_name, $patient->mrn));
    }
}
