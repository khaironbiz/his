<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\FhirLocationPhysicalType;
use App\Modules\Master\Domain\Enums\FhirPractitionerRoleCode;
use App\Modules\Master\Domain\Enums\PractitionerCredentialStatus;
use App\Modules\Master\Domain\Enums\PractitionerEmploymentType;
use App\Modules\Master\Http\Requests\LinkPractitionerUserRequest;
use App\Modules\Master\Http\Requests\SavePractitionerRequest;
use App\Modules\Master\Models\HealthcareService;
use App\Modules\Master\Models\Location;
use App\Modules\Master\Models\Organization;
use App\Modules\Master\Models\Practitioner;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Models\Schedule;
use App\Modules\Master\Services\FhirPractitionerPayloadBuilder;
use App\Modules\Master\Services\PractitionerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

final class PractitionerController extends Controller
{
    public function __construct(
        private readonly PractitionerService $practitionerService,
        private readonly FhirPractitionerPayloadBuilder $fhirBuilder,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->string('q'));
        $professionId = trim((string) $request->string('profession_id'));
        $status = trim((string) $request->string('status'));
        $credential = trim((string) $request->string('credential'));
        $iamLink = trim((string) $request->string('iam_link'));

        $allPractitioners = Practitioner::query()
            ->with([
                'profession',
                'user:id,name,username,email,is_active',
                'primaryRole.organization:id,code,name',
                'primaryRole.healthcareService:id,code,name',
            ])
            ->withCount([
                'practitionerRoles as active_roles_count' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderByDesc('is_active')
            ->orderBy('full_name')
            ->get();

        $today = Carbon::today();
        $kpi = [
            'active_count' => $allPractitioners->where('is_active', true)->count(),
            'credential_alert_count' => $allPractitioners->filter(
                fn (Practitioner $p): bool => $p->is_active && in_array(
                    $p->credentialStatus($today),
                    [PractitionerCredentialStatus::EXPIRED, PractitionerCredentialStatus::EXPIRING_SOON],
                    true,
                ),
            )->count(),
            'unlinked_iam_count' => $allPractitioners->where('is_active', true)->whereNull('user_id')->count(),
            'unassigned_role_count' => $allPractitioners->where('is_active', true)->where('active_roles_count', 0)->count(),
        ];

        $filtered = $allPractitioners->filter(function (Practitioner $p) use ($search, $professionId, $status, $credential, $iamLink, $today): bool {
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower(implode(' ', array_filter([
                    $p->full_name,
                    $p->formattedName(),
                    $p->str_number,
                    $p->sip_number,
                    $p->ihs_practitioner_id,
                    $p->bpjs_dpjp_code,
                    $p->specialty,
                    $p->user?->username,
                ])));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            if ($professionId !== '' && $p->profession_id !== $professionId) {
                return false;
            }

            if ($status === 'active' && ! $p->is_active) {
                return false;
            }
            if ($status === 'inactive' && $p->is_active) {
                return false;
            }

            if ($credential !== '') {
                $credStatus = $p->credentialStatus($today);
                if ($credential === 'alert') {
                    if (! in_array($credStatus, [PractitionerCredentialStatus::EXPIRED, PractitionerCredentialStatus::EXPIRING_SOON], true)) {
                        return false;
                    }
                } elseif ($credStatus->value !== $credential) {
                    return false;
                }
            }

            if ($iamLink === 'linked' && $p->user_id === null) {
                return false;
            }
            if ($iamLink === 'unlinked' && $p->user_id !== null) {
                return false;
            }

            return true;
        })->values();

        return view('master::admin.practitioners.index', [
            'practitioners' => $filtered,
            'kpi' => $kpi,
            'professions' => Profession::query()->where('is_active', true)->orderBy('name')->get(),
            'employmentTypes' => PractitionerEmploymentType::cases(),
            'credentialStatuses' => PractitionerCredentialStatus::cases(),
            'linkableUsers' => $this->practitionerService->searchLinkableUsers(limit: 50),
            'filters' => [
                'q' => $search,
                'profession_id' => $professionId,
                'status' => $status,
                'credential' => $credential,
                'iam_link' => $iamLink,
            ],
        ]);
    }

    public function store(SavePractitionerRequest $request): RedirectResponse
    {
        $practitioner = $this->practitionerService->create(
            dto: $request->toDto(),
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', $practitioner)
            ->with('status', sprintf('Profil praktisi %s berhasil ditambahkan.', $practitioner->formattedName()));
    }

    public function show(Practitioner $practitioner): View
    {
        $practitioner->load([
            'profession',
            'user:id,name,username,email,is_active',
            'practitionerRoles' => fn ($q) => $q
                ->with(['organization:id,code,name', 'healthcareService:id,code,name,organization_id', 'location:id,code,name,physical_type'])
                ->withCount(['schedules as active_schedules_count' => fn ($sq) => $sq->where('is_active', true)])
                ->withCount('schedules')
                ->orderByDesc('is_primary')
                ->orderByDesc('is_active')
                ->orderBy('created_at'),
        ]);

        $roleIds = $practitioner->practitionerRoles->pluck('id')->all();
        $schedules = $roleIds === []
            ? collect()
            : Schedule::query()
                ->whereIn('practitioner_role_id', $roleIds)
                ->with(['practitionerRole.organization:id,code,name', 'practitionerRole.healthcareService:id,code,name', 'location:id,code,name'])
                ->orderByDesc('is_active')
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get();

        $fhirPractitioner = $this->fhirBuilder->build($practitioner, includeRawNik: false);

        return view('master::admin.practitioners.show', [
            'practitioner' => $practitioner,
            'schedules' => $schedules,
            'professions' => Profession::query()->where('is_active', true)->orderBy('name')->get(),
            'employmentTypes' => PractitionerEmploymentType::cases(),
            'roleCodes' => FhirPractitionerRoleCode::cases(),
            'organizations' => Organization::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'healthcareServices' => HealthcareService::query()->where('is_active', true)->orderBy('name')->get(['id', 'organization_id', 'code', 'name']),
            'assignableLocations' => Location::query()
                ->where('fhir_status', 'active')
                ->where('physical_type', '!=', FhirLocationPhysicalType::BD->value)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'physical_type', 'organization_id']),
            'linkableUsers' => $this->practitionerService->searchLinkableUsers(
                currentPractitionerId: $practitioner->id,
                limit: 50,
            ),
            'fhirPractitionerJson' => json_encode($fhirPractitioner, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function update(SavePractitionerRequest $request, Practitioner $practitioner): RedirectResponse
    {
        $updated = $this->practitionerService->update(
            practitioner: $practitioner,
            dto: $request->toDto(),
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', $updated)
            ->with('status', sprintf('Profil praktisi %s berhasil diperbarui.', $updated->formattedName()));
    }

    public function toggle(Request $request, Practitioner $practitioner): RedirectResponse
    {
        $updated = $this->practitionerService->toggleActive(
            practitioner: $practitioner,
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->back()
            ->with('status', sprintf(
                'Status praktisi %s kini %s.',
                $updated->formattedName(),
                $updated->is_active ? 'AKTIF' : 'NONAKTIF',
            ));
    }

    public function linkUser(LinkPractitionerUserRequest $request, Practitioner $practitioner): RedirectResponse
    {
        $userId = $request->filled('user_id') ? $request->string('user_id')->toString() : null;

        $this->practitionerService->syncUserLink(
            practitioner: $practitioner,
            userId: $userId,
            actorUserId: (string) $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.practitioners.show', ['practitioner' => $practitioner, 'tab' => 'profile'])
            ->with('status', $userId !== null
                ? 'Akun IAM berhasil ditautkan ke profil praktisi.'
                : 'Tautan akun IAM berhasil dilepaskan dari profil praktisi.');
    }

    public function searchUsers(Request $request): JsonResponse
    {
        $search = trim((string) $request->string('q'));
        $excludePractitionerId = $request->filled('practitioner_id')
            ? $request->string('practitioner_id')->toString()
            : null;

        $users = $this->practitionerService->searchLinkableUsers(
            search: $search,
            currentPractitionerId: $excludePractitionerId,
            limit: 20,
        );

        return response()->json([
            'data' => $users->map(static fn ($u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
            ])->values(),
        ]);
    }

    public function fhirJson(Practitioner $practitioner): JsonResponse
    {
        $payload = $this->fhirBuilder->build($practitioner, includeRawNik: false);

        return response()->json($payload, 200, [
            'Content-Type' => 'application/fhir+json; charset=utf-8',
        ]);
    }
}
