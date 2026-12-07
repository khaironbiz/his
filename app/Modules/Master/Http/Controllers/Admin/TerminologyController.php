<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Http\Requests\StoreCodeSystemRequest;
use App\Modules\Master\Http\Requests\StoreTerminologyConceptRequest;
use App\Modules\Master\Models\CodeSystem;
use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\TerminologyManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class TerminologyController extends Controller
{
    public function __construct(
        private readonly TerminologyManagementService $terminologyService,
    ) {}

    public function index(Request $request): View
    {
        $selectedCodeSystemId = is_string($request->query('code_system_id')) ? trim($request->query('code_system_id')) : '';
        $selectedStatus = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $codeSystems = CodeSystem::query()
            ->withCount('concepts')
            ->orderBy('code')
            ->get();

        $concepts = TerminologyConcept::query()
            ->with('codeSystem')
            ->when(
                $selectedCodeSystemId !== '',
                static fn ($query) => $query->where('code_system_id', $selectedCodeSystemId),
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
                            ->orWhereRaw('LOWER(display) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(parent_code, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(definition, \'\')) LIKE ?', [$like]);
                    });
                },
            )
            ->orderBy('code')
            ->paginate(25)
            ->withQueryString();

        $totalConcepts = TerminologyConcept::query()->count();
        $activeConcepts = TerminologyConcept::query()->where('is_active', true)->count();

        return view('master::admin.terminology.index', [
            'codeSystems' => $codeSystems,
            'concepts' => $concepts,
            'selectedCodeSystemId' => $selectedCodeSystemId,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'stats' => [
                'total_systems' => $codeSystems->count(),
                'total_concepts' => $totalConcepts,
                'active_concepts' => $activeConcepts,
                'inactive_concepts' => $totalConcepts - $activeConcepts,
            ],
        ]);
    }

    public function storeCodeSystem(StoreCodeSystemRequest $request): RedirectResponse
    {
        $system = $this->terminologyService->createCodeSystem(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.code_systems.index')
            ->with('status', sprintf('CodeSystem %s (%s) berhasil ditambahkan.', $system->name, $system->code));
    }

    public function updateCodeSystem(StoreCodeSystemRequest $request, CodeSystem $codeSystem): RedirectResponse
    {
        $updated = $this->terminologyService->updateCodeSystem(
            $codeSystem,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.code_systems.index')
            ->with('status', sprintf('CodeSystem %s (%s) berhasil diperbarui.', $updated->name, $updated->code));
    }

    public function storeConcept(StoreTerminologyConceptRequest $request): RedirectResponse
    {
        $concept = $this->terminologyService->createConcept(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.code_systems.index', ['code_system_id' => $concept->code_system_id])
            ->with('status', sprintf('Concept %s (%s) berhasil ditambahkan.', $concept->display, $concept->code));
    }

    public function updateConcept(StoreTerminologyConceptRequest $request, TerminologyConcept $concept): RedirectResponse
    {
        $updated = $this->terminologyService->updateConcept(
            $concept,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.code_systems.index', ['code_system_id' => $updated->code_system_id])
            ->with('status', sprintf('Concept %s (%s) berhasil diperbarui.', $updated->display, $updated->code));
    }

    public function toggleConcept(Request $request, TerminologyConcept $concept): RedirectResponse
    {
        $updated = $this->terminologyService->toggleConcept(
            $concept,
            actorUserId: $request->user()?->id,
        );

        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.code_systems.index', ['code_system_id' => $updated->code_system_id])
            ->with('status', sprintf('Concept %s (%s) berhasil %s.', $updated->display, $updated->code, $state));
    }
}
