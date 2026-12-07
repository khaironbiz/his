<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\PayerType;
use App\Modules\Master\Http\Requests\StorePayerPlanRequest;
use App\Modules\Master\Http\Requests\StorePayerRequest;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\PayerPlan;
use App\Modules\Master\Services\PayerManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PayerController extends Controller
{
    public function __construct(
        private readonly PayerManagementService $payerService,
    ) {}

    public function index(Request $request): View
    {
        $selectedType = is_string($request->query('type')) ? trim($request->query('type')) : '';
        $selectedStatus = is_string($request->query('status')) ? trim($request->query('status')) : '';
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';

        $payers = Payer::query()
            ->with('plans')
            ->withCount('plans')
            ->when(
                $selectedType !== '' && PayerType::tryFrom($selectedType) !== null,
                static fn ($query) => $query->where('type', $selectedType),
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
                            ->orWhereHas('plans', static function ($planQuery) use ($like): void {
                                $planQuery->whereRaw('LOWER(class_name) LIKE ?', [$like]);
                            });
                    });
                },
            )
            ->orderBy('type')
            ->orderBy('code')
            ->get();

        $allPayers = Payer::query()->get(['type', 'is_active']);
        $allPlans = PayerPlan::query()->get(['is_active']);

        return view('master::admin.payers.index', [
            'payers' => $payers,
            'payerTypes' => PayerType::cases(),
            'selectedType' => $selectedType,
            'selectedStatus' => $selectedStatus,
            'search' => $search,
            'stats' => [
                'total_payers' => $allPayers->count(),
                'active_payers' => $allPayers->where('is_active', true)->count(),
                'total_plans' => $allPlans->count(),
                'active_plans' => $allPlans->where('is_active', true)->count(),
            ],
        ]);
    }

    public function store(StorePayerRequest $request): RedirectResponse
    {
        $payer = $this->payerService->createPayer(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.payers.index')
            ->with('status', sprintf('Penjamin %s (%s) berhasil ditambahkan.', $payer->name, $payer->code));
    }

    public function update(StorePayerRequest $request, Payer $payer): RedirectResponse
    {
        $updated = $this->payerService->updatePayer(
            $payer,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.payers.index')
            ->with('status', sprintf('Penjamin %s (%s) berhasil diperbarui.', $updated->name, $updated->code));
    }

    public function toggle(Request $request, Payer $payer): RedirectResponse
    {
        $updated = $this->payerService->togglePayer(
            $payer,
            actorUserId: $request->user()?->id,
        );

        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.payers.index')
            ->with('status', sprintf('Penjamin %s (%s) berhasil %s.', $updated->name, $updated->code, $state));
    }

    public function storePlan(StorePayerPlanRequest $request, Payer $payer): RedirectResponse
    {
        $plan = $this->payerService->createPlan(
            $payer,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.payers.index')
            ->with('status', sprintf('Payplan %s pada penjamin %s berhasil ditambahkan.', $plan->class_name, $payer->name));
    }

    public function updatePlan(StorePayerPlanRequest $request, PayerPlan $payerPlan): RedirectResponse
    {
        $updated = $this->payerService->updatePlan(
            $payerPlan,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.payers.index')
            ->with('status', sprintf('Payplan %s berhasil diperbarui.', $updated->class_name));
    }

    public function togglePlan(Request $request, PayerPlan $payerPlan): RedirectResponse
    {
        $updated = $this->payerService->togglePlan(
            $payerPlan,
            actorUserId: $request->user()?->id,
        );

        $state = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()
            ->route('admin.master.payers.index')
            ->with('status', sprintf('Payplan %s berhasil %s.', $updated->class_name, $state));
    }
}
