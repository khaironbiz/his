<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Domain\Enums\InpatientCareClass;
use App\Modules\Billing\Http\Requests\StoreInpatientTariffRequest;
use App\Modules\Billing\Models\Tariff;
use App\Modules\Billing\Services\InpatientTariffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class InpatientTariffController extends Controller
{
    public function __construct(
        private readonly InpatientTariffService $tariffService,
    ) {}

    public function index(Request $request): View
    {
        $classFilterRaw = $request->string('care_class')->trim()->toString();
        $classFilter = $classFilterRaw !== '' ? InpatientCareClass::tryFrom($classFilterRaw) : null;

        $allTariffs = $this->tariffService->listAll();
        $tariffs = $classFilter !== null
            ? $allTariffs->filter(static fn (Tariff $t): bool => $t->care_class === $classFilter->value)->values()
            : $allTariffs;

        $roomCounts = $this->tariffService->roomCountsByTariffIds(
            $allTariffs->pluck('id')->all(),
        );

        $classSummaries = [];
        foreach (InpatientCareClass::ordered() as $class) {
            $classTariffs = $allTariffs->where('care_class', $class->value)->where('is_active', true);
            $minAmount = $classTariffs->min('amount');
            $maxAmount = $classTariffs->max('amount');

            $classSummaries[] = [
                'class' => $class,
                'count' => $classTariffs->count(),
                'min_amount' => $minAmount !== null ? (float) $minAmount : null,
                'max_amount' => $maxAmount !== null ? (float) $maxAmount : null,
            ];
        }

        return view('billing::admin.inpatient_tariffs.index', [
            'tariffs' => $tariffs,
            'allTariffsCount' => $allTariffs->count(),
            'careClasses' => InpatientCareClass::ordered(),
            'classFilter' => $classFilter?->value ?? '',
            'classSummaries' => $classSummaries,
            'roomCounts' => $roomCounts,
        ]);
    }

    public function store(StoreInpatientTariffRequest $request): RedirectResponse
    {
        $tariff = $this->tariffService->create(
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.billing.inpatient_tariffs.index')
            ->with('status', sprintf(
                'Tarif kamar %s (%s — Rp %s/malam) berhasil ditambahkan.',
                $tariff->name,
                $tariff->careClassEnum()?->label() ?? $tariff->care_class,
                number_format((float) $tariff->amount, 0, ',', '.'),
            ));
    }

    public function update(StoreInpatientTariffRequest $request, Tariff $tariff): RedirectResponse
    {
        $updated = $this->tariffService->update(
            $tariff,
            $request->toDto(),
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.billing.inpatient_tariffs.index')
            ->with('status', sprintf(
                'Tarif kamar %s diperbarui menjadi Rp %s/malam. Harga semua kamar dan bed terkait otomatis mengikuti.',
                $updated->name,
                number_format((float) $updated->amount, 0, ',', '.'),
            ));
    }

    public function toggle(Request $request, Tariff $tariff): RedirectResponse
    {
        $updated = $this->tariffService->toggleActive($tariff, actorUserId: $request->user()?->id);

        return redirect()
            ->route('admin.billing.inpatient_tariffs.index')
            ->with('status', sprintf(
                'Tarif kamar %s sekarang berstatus %s.',
                $updated->name,
                $updated->is_active ? 'Aktif' : 'Nonaktif',
            ));
    }

    public function seedDefaults(Request $request): RedirectResponse
    {
        $this->tariffService->seedDefaultClassTariffs(actorUserId: $request->user()?->id);

        return redirect()
            ->route('admin.billing.inpatient_tariffs.index')
            ->with('status', '7 tarif default kelas Rawat Inap (Kelas 3, 2, 1, VIP B, VIP A, VVIP, President Suite) berhasil disiapkan.');
    }
}
