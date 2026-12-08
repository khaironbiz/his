<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Http\Controllers\OrgManager;

use App\Http\Controllers\Controller;
use App\Modules\Master\Contracts\OrganizationScopeInterface;
use App\Modules\Procurement\Models\PurchaseRequisition;
use App\Modules\Procurement\Services\PurchaseRequisitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PurchaseRequisitionController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeInterface $organizationScope,
        private readonly PurchaseRequisitionService $requisitionService,
    ) {}

    public function index(Request $request): View
    {
        $userId = (string) $request->user()?->id;
        $approvableOrgIds = $this->organizationScope->managedOrganizationIds(
            $userId,
            OrganizationScopeInterface::CAPABILITY_APPROVE_PR,
        );

        $statusFilter = $request->string('status')->trim()->toString();

        $requisitions = $approvableOrgIds === []
            ? collect()
            : PurchaseRequisition::query()
                ->whereIn('organization_id', $approvableOrgIds)
                ->when($statusFilter !== '', static fn ($q) => $q->where('status', $statusFilter))
                ->with(['warehouse', 'items.item'])
                ->latest()
                ->limit(100)
                ->get();

        return view('procurement::org_manager.requisitions.index', [
            'requisitions' => $requisitions,
            'hasApproveCapability' => $approvableOrgIds !== [],
            'statusFilter' => $statusFilter,
        ]);
    }

    public function approve(Request $request, PurchaseRequisition $purchaseRequisition): RedirectResponse
    {
        $userId = (string) $request->user()?->id;

        abort_if(
            $purchaseRequisition->organization_id === null
            || ! $this->organizationScope->canManageOrganization(
                $userId,
                $purchaseRequisition->organization_id,
                OrganizationScopeInterface::CAPABILITY_APPROVE_PR,
            ),
            403,
            'PR ini berada di luar cakupan organisasi approval Anda atau Anda tidak memiliki delegasi Approve PR.'
        );

        $this->requisitionService->approve($purchaseRequisition, $userId);

        return redirect()
            ->route('org_manager.procurement.requisitions.index')
            ->with('status', sprintf('Usulan Pembelian %s berhasil disetujui oleh Manager Organisasi.', $purchaseRequisition->pr_number));
    }

    public function reject(Request $request, PurchaseRequisition $purchaseRequisition): RedirectResponse
    {
        $userId = (string) $request->user()?->id;

        abort_if(
            $purchaseRequisition->organization_id === null
            || ! $this->organizationScope->canManageOrganization(
                $userId,
                $purchaseRequisition->organization_id,
                OrganizationScopeInterface::CAPABILITY_APPROVE_PR,
            ),
            403,
            'PR ini berada di luar cakupan organisasi approval Anda atau Anda tidak memiliki delegasi Approve PR.'
        );

        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:500'],
        ]);

        $this->requisitionService->reject(
            $purchaseRequisition,
            $userId,
            (string) $validated['rejected_reason'],
        );

        return redirect()
            ->route('org_manager.procurement.requisitions.index')
            ->with('status', sprintf('Usulan Pembelian %s ditolak.', $purchaseRequisition->pr_number));
    }
}
