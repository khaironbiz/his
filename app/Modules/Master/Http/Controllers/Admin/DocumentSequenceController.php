<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Http\Requests\StoreDocumentSequenceRequest;
use App\Modules\Master\Models\DocumentSequence;
use App\Modules\Master\Services\DocumentSequenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class DocumentSequenceController extends Controller
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
    ) {}

    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $selectedDocType = is_string($request->query('doc_type')) ? strtoupper(trim($request->query('doc_type'))) : '';
        $selectedYear = is_string($request->query('year')) && ctype_digit(trim($request->query('year')))
            ? (int) trim($request->query('year'))
            : null;
        $selectedMonthRaw = is_string($request->query('month')) ? trim($request->query('month')) : '';
        $selectedMonth = $selectedMonthRaw !== '' && ctype_digit($selectedMonthRaw)
            ? (int) $selectedMonthRaw
            : null;

        $sequences = DocumentSequence::query()
            ->when(
                $selectedDocType !== '',
                static fn ($query) => $query->where('doc_type', $selectedDocType),
            )
            ->when(
                $selectedYear !== null,
                static fn ($query) => $query->where('year', $selectedYear),
            )
            ->when(
                $selectedMonth !== null,
                static fn ($query) => $query->where('month', $selectedMonth),
            )
            ->when(
                $search !== '',
                static function ($query) use ($search): void {
                    $like = '%'.strtolower($search).'%';
                    $query->where(static function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(doc_type) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(prefix) LIKE ?', [$like]);
                    });
                },
            )
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderBy('doc_type')
            ->get();

        $allSequences = DocumentSequence::query()->get(['doc_type', 'year', 'month', 'last_number']);
        $currentYear = (int) now()->format('Y');
        $currentMonth = (int) now()->format('n');

        $availableYears = $allSequences
            ->pluck('year')
            ->push($currentYear)
            ->unique()
            ->sortDesc()
            ->values();

        $availableDocTypes = $allSequences
            ->pluck('doc_type')
            ->merge(array_keys(DocumentSequence::STANDARD_DOC_TYPES))
            ->unique()
            ->sort()
            ->values();

        return view('master::admin.document_sequences.index', [
            'sequences' => $sequences,
            'search' => $search,
            'selectedDocType' => $selectedDocType,
            'selectedYear' => $selectedYear,
            'selectedMonth' => $selectedMonth,
            'availableYears' => $availableYears,
            'availableDocTypes' => $availableDocTypes,
            'standardDocTypes' => DocumentSequence::STANDARD_DOC_TYPES,
            'currentYear' => $currentYear,
            'currentMonth' => $currentMonth,
            'stats' => [
                'total' => $allSequences->count(),
                'current_period' => $allSequences
                    ->filter(static fn (DocumentSequence $seq): bool => $seq->year === $currentYear && ($seq->month === $currentMonth || $seq->month === 0))
                    ->count(),
                'total_issued' => (int) $allSequences->sum('last_number'),
                'unique_doc_types' => $allSequences->pluck('doc_type')->unique()->count(),
            ],
        ]);
    }

    public function store(StoreDocumentSequenceRequest $request): RedirectResponse
    {
        $sequence = $this->sequenceService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.document_sequences.index')
            ->with('status', sprintf(
                'Sequence %s periode %s berhasil ditambahkan (prefix: %s, counter: %d).',
                $sequence->doc_type,
                $sequence->periodLabel(),
                $sequence->prefix !== '' ? $sequence->prefix : '—',
                $sequence->last_number,
            ));
    }

    public function update(StoreDocumentSequenceRequest $request, DocumentSequence $documentSequence): RedirectResponse
    {
        $updated = $this->sequenceService->update(
            $documentSequence,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.document_sequences.index')
            ->with('status', sprintf(
                'Sequence %s periode %s berhasil diperbarui (prefix: %s, counter: %d).',
                $updated->doc_type,
                $updated->periodLabel(),
                $updated->prefix !== '' ? $updated->prefix : '—',
                $updated->last_number,
            ));
    }

    public function destroy(Request $request, DocumentSequence $documentSequence): RedirectResponse
    {
        $docType = $documentSequence->doc_type;
        $period = $documentSequence->periodLabel();

        $this->sequenceService->delete(
            $documentSequence,
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.document_sequences.index')
            ->with('status', sprintf('Sequence %s periode %s berhasil dihapus.', $docType, $period));
    }
}
