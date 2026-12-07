<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Middleware\EnforceIdleTimeout;
use App\Modules\IAM\Http\Requests\SwitchTenantRequest;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\TenantSwitcherService;
use App\Shared\Middleware\SetTenantContext;
use App\Shared\Support\ActiveRoleContext;
use App\Shared\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

final class TenantSwitchController extends Controller
{
    public function __construct(
        private readonly TenantSwitcherService $switcherService,
    ) {}

    public function initiate(SwitchTenantRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $this->switcherService->initiateSwitch($user, $request->tenantId(), $request);

        return redirect()->away($result['redirect_url']);
    }

    public function handoff(Request $request, string $token): RedirectResponse
    {
        $targetUser = $this->switcherService->consumeHandoff($token, $request);

        Auth::login($targetUser);
        $request->session()->regenerate();
        $request->session()->put(EnforceIdleTimeout::SESSION_LAST_ACTIVITY_KEY, now()->timestamp);
        ActiveRoleContext::clear($request);

        $activeRole = ActiveRoleContext::resolve($targetUser, $request);
        if ($activeRole !== null) {
            ActiveRoleContext::set($request, $activeRole);
        }

        $tenant = TenantContext::tenant();
        $tenantName = $tenant?->name ?? 'Rumah Sakit';

        $response = redirect()
            ->to(ActiveRoleContext::landingUrlForRole($activeRole))
            ->with('status', "Berhasil beralih ke {$tenantName}.");

        // In local/testing environments without subdomains, persist selected tenant in a cookie
        // so subsequent requests stay bound to the chosen hospital tenant.
        if (app()->environment(['local', 'testing']) && $tenant !== null) {
            $response->withCookie(Cookie::make(
                SetTenantContext::LOCAL_TENANT_COOKIE,
                $tenant->code,
                60 * 12,
                '/',
                null,
                false,
                true,
                false,
                'lax',
            ));
        }

        return $response;
    }
}
