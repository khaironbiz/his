<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Middleware\EnforceIdleTimeout;
use App\Modules\IAM\Http\Requests\LoginRequest;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\AuthService;
use App\Shared\Services\LicenseService;
use App\Shared\Support\ActiveRoleContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class LoginController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly LicenseService $licenseService,
    ) {}

    public function create(): View
    {
        return view('iam::auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $this->authService->attemptLogin($request->toDto());

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(EnforceIdleTimeout::SESSION_LAST_ACTIVITY_KEY, now()->timestamp);

        $activeRole = ActiveRoleContext::resolve($user, $request);
        if ($activeRole !== null) {
            ActiveRoleContext::set($request, $activeRole);
        }

        if (! $user->hasConfirmedTotp()) {
            return redirect()->route('auth.totp.setup');
        }

        return redirect()->intended(ActiveRoleContext::landingUrlForRole($activeRole));
    }

    /**
     * Local-development-only 1-click login by role (disabled outside APP_ENV=local).
     */
    public function devQuickLogin(Request $request): RedirectResponse
    {
        abort_unless(app()->isLocal(), 404);

        $this->licenseService->assertLicenseNotExpiredForLogin();

        $validated = $request->validate([
            'role' => ['required', 'in:admin,admission,dokter,perawat,apoteker,gudang_farmasi,pengadaan,gudang_umum,gudang_gizi,kasir,akuntansi'],
        ]);

        /** @var User|null $user */
        $user = User::query()
            ->with('roles')
            ->where('is_active', true)
            ->whereHas('roles', static fn ($q) => $q->where('code', $validated['role']))
            ->first();

        if ($user === null) {
            return back()->withErrors(['username' => "Akun demo untuk role '{$validated['role']}' belum di-seed."]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(EnforceIdleTimeout::SESSION_LAST_ACTIVITY_KEY, now()->timestamp);
        ActiveRoleContext::set($request, $validated['role']);

        return redirect()->to(ActiveRoleContext::landingUrlForRole($validated['role']))
            ->with('status', "Dev Quick Login aktif sebagai {$user->name} ({$validated['role']}).");
    }

    public function destroy(Request $request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            $this->authService->recordLogout($user, $request->ip());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('auth.login');
    }
}
