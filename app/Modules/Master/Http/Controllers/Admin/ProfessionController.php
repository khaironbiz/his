<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Http\Requests\StoreProfessionRequest;
use App\Modules\Master\Models\Profession;
use App\Modules\Master\Services\ProfessionManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ProfessionController extends Controller
{
    public function __construct(
        private readonly ProfessionManagementService $professionService,
    ) {}

    public function index(Request $request): View
    {
        $selectedType = is_string($request->query('type')) ? trim($request->query('type')) : '';
        $selectedStatus = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $professions = Profession::query()
            ->withCount('practitioners')
            ->when(
                $selectedType === 'clinical',
                static fn ($query) => $query->where('is_clinical', true),
            )
            ->when(
                $selectedType === 'non_clinical',
                static fn ($query) => $query->where('is_clinical', false),
            )
            ->when(
                $selectedStatus === 'active',
                static fn ($query) => $query->where('is_active', true),
            )
            ->when(
                $selectedStatus === 'inactive',
                static fn ($query) => $query->where('is_active', false),
            )
            ->when(
                $search !== '',
                static function ($query) use ($search): void {
                    $like = '%'.strtolower($search).'%';
                    $query->where(static function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(code) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(fhir_code, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$like]);
                    });
                },
            )
            ->orderByDesc('is_clinical')
            ->orderBy('code')
            ->get();

        $allProfessions = Profession::query()->get(['is_clinical', 'is_active']);

        return view('master::admin.professions.index', [
            'professions' => $professions,
            'selectedType' => $selectedType,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'stats' => [
                'total' => $allProfessions->count(),
                'active' => $allProfessions->where('is_active', true)->count(),
                'clinical' => $allProfessions->where('is_clinical', true)->count(),
                'non_clinical' => $allProfessions->where('is_clinical', false)->count(),
            ],
        ]);
    }

    public function store(StoreProfessionRequest $request): RedirectResponse
    {
        $profession = $this->professionService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.professions.index')
            ->with('status', sprintf('Profesi %s (%s) berhasil ditambahkan.', $profession->name, $profession->code));
    }

    public function update(StoreProfessionRequest $request, Profession $profession): RedirectResponse
    {
        $updated = $this->professionService->update(
            $profession,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.professions.index')
            ->with('status', sprintf('Profesi %s (%s) berhasil diperbarui.', $updated->name, $updated->code));
    }

    public function toggle(Request $request, Profession $profession): RedirectResponse
    {
        $updated = $this->professionService->toggle(
            $profession,
            actorUserId: $request->user()?->id,
        );

        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.professions.index')
            ->with('status', sprintf('Profesi %s (%s) berhasil %s.', $updated->name, $updated->code, $state));
    }

    public function destroy(Request $request, Profession $profession): RedirectResponse
    {
        $name = $profession->name;
        $code = $profession->code;

        $this->professionService->delete(
            $profession,
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.professions.index')
            ->with('status', sprintf('Profesi %s (%s) berhasil dihapus.', $name, $code));
    }
}
