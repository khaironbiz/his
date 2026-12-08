<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Master\Domain\Enums\TenantSettingGroup;
use App\Modules\Master\Http\Requests\UpdateTenantSettingGroupRequest;
use App\Modules\Master\Services\TenantSettingService;
use App\Modules\Master\Support\UiColorPalette;
use App\Shared\Services\LicenseService;
use App\Shared\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class TenantSettingController extends Controller
{
    public function __construct(
        private readonly TenantSettingService $settingService,
        private readonly LicenseService $licenseService,
    ) {}

    public function index(Request $request): View
    {
        $requestedGroup = (string) $request->query('group', TenantSettingGroup::HOSPITAL->value);
        $activeGroup = TenantSettingGroup::tryFrom($requestedGroup) ?? TenantSettingGroup::HOSPITAL;

        return view('master::admin.settings.index', [
            'groups' => TenantSettingGroup::cases(),
            'activeGroup' => $activeGroup,
            'items' => $activeGroup->isReadOnly()
                ? []
                : $this->settingService->buildGroupViewItems($activeGroup),
            'summary' => $this->settingService->buildDashboardSummary(),
            'recentLogs' => $this->settingService->recentAuditLogs(10),
            'tenant' => TenantContext::tenant(),
            'licenseState' => $this->licenseService->currentStatus(),
            'portalUrl' => (string) config('license.portal_url', 'https://yankep.or.id'),
            'colorPresets' => UiColorPalette::presets(),
            'lightBgPresets' => UiColorPalette::lightBgPresets(),
            'sidebarBgPresets' => UiColorPalette::sidebarBgPresets(),
            'cardBgPresets' => UiColorPalette::cardBgPresets(),
        ]);
    }

    public function updateGroup(UpdateTenantSettingGroupRequest $request, string $group): RedirectResponse
    {
        $dto = $request->toDto();
        $changedKeys = $this->settingService->updateGroup($dto, $request->user()?->id);

        $message = $changedKeys === []
            ? "Tidak ada perubahan pada grup {$dto->group->label()}."
            : sprintf('Pengaturan %s berhasil diperbarui (%d parameter diubah).', $dto->group->label(), count($changedKeys));

        return redirect()
            ->route('admin.master.settings.index', ['group' => $dto->group->value])
            ->with('status', $message);
    }

    public function resetGroup(Request $request, string $group): RedirectResponse
    {
        $groupEnum = TenantSettingGroup::tryFrom($group);

        if ($groupEnum === null || $groupEnum->isReadOnly()) {
            throw ValidationException::withMessages([
                'group' => 'Grup pengaturan tidak valid atau bersifat hanya-baca.',
            ]);
        }

        $deletedCount = $this->settingService->resetGroup($groupEnum, $request->user()?->id);

        $message = $deletedCount === 0
            ? "Grup {$groupEnum->label()} sudah menggunakan seluruh nilai default sistem."
            : sprintf('Grup %s berhasil dikembalikan ke default sistem (%d parameter direset).', $groupEnum->label(), $deletedCount);

        return redirect()
            ->route('admin.master.settings.index', ['group' => $groupEnum->value])
            ->with('status', $message);
    }

    public function activateLicense(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'license_key' => ['required', 'string', 'min:8'],
        ]);

        $this->licenseService->activate(
            rawKey: (string) $validated['license_key'],
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('admin.master.settings.index', ['group' => TenantSettingGroup::SYSTEM->value])
            ->with('status', 'License Key resmi dari yankep.or.id berhasil diaktivasi.');
    }
}
