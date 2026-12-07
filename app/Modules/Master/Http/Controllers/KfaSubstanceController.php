<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers;

use App\Modules\Master\Http\Requests\SaveKfaSubstanceRequest;
use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

class KfaSubstanceController extends Controller
{
    public function __construct(
        private readonly KfaSubstanceService $service,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->query('q');
        $concepts = $this->service->listAll(is_string($search) ? $search : null);

        return view('master::kfa_substances.index', [
            'concepts' => $concepts,
            'search' => is_string($search) ? $search : '',
        ]);
    }

    public function store(SaveKfaSubstanceRequest $request): RedirectResponse
    {
        $concept = $this->service->create($request->validated());

        return redirect()
            ->route('master.kfa_substances.index')
            ->with('status', "Zat aktif KFA BZA {$concept->display} ({$concept->code}) berhasil ditambahkan.");
    }

    public function update(SaveKfaSubstanceRequest $request, TerminologyConcept $concept): RedirectResponse
    {
        $updated = $this->service->update($concept, $request->validated());

        return redirect()
            ->route('master.kfa_substances.index')
            ->with('status', "Zat aktif KFA BZA {$updated->display} ({$updated->code}) berhasil diperbarui.");
    }

    public function toggle(TerminologyConcept $concept): RedirectResponse
    {
        $updated = $this->service->toggleStatus($concept);
        $label = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('master.kfa_substances.index')
            ->with('status', "Zat aktif {$updated->display} berhasil {$label}.");
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 3) {
            return response()->json([
                'data' => [],
                'meta' => ['min_length' => 3],
            ]);
        }

        $results = $this->service->listActive($q, 20);

        return response()->json([
            'data' => $results,
            'meta' => ['min_length' => 3],
        ]);
    }
}
