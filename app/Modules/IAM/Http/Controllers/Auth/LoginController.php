<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\IAM\Http\Middleware\EnforceIdleTimeout;
use App\Modules\IAM\Http\Requests\LoginRequest;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\AuthService;
use App\Shared\Services\LicenseService;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

        if (! $user->hasConfirmedTotp()) {
            return redirect()->route('auth.totp.setup');
        }

        return redirect()->intended($this->landingUrlFor($user));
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

        return redirect()->to($this->landingUrlFor($user))
            ->with('status', "Dev Quick Login aktif sebagai {$user->name} ({$validated['role']}).");
    }

    private function landingUrlFor(User $user): string
    {
        if ($user->hasRole('admission')) {
            return route('admission.patient.registrations.index');
        }
        if ($user->hasRole('admin')) {
            return route('admin.iam.users.index');
        }
        if ($user->hasRole('apoteker')) {
            return route('apoteker.pharmacy.queue.index');
        }
        if ($user->hasRole('gudang_farmasi')) {
            return route('gudang_farmasi.procurement.stock.index');
        }
        if ($user->hasRole('pengadaan')) {
            return route('pengadaan.procurement.orders.index');
        }
        if ($user->hasRole('gudang_umum')) {
            return route('gudang_umum.procurement.dashboard');
        }
        if ($user->hasRole('gudang_gizi')) {
            return route('gudang_gizi.procurement.dashboard');
        }
        if ($user->hasRole('kasir')) {
            return route('kasir.billing.invoices.index');
        }
        if ($user->hasRole('akuntansi')) {
            return route('akuntansi.accounting.reports.index');
        }

        $demoEncounterId = DB::table(SchemaTable::name('clinical.encounters'))
            ->where('tenant_id', TenantContext::id())
            ->value('id');

        if ($demoEncounterId && $user->hasRole('dokter')) {
            return route('dokter.clinical.encounters.show', $demoEncounterId);
        }
        if ($demoEncounterId && $user->hasRole('perawat')) {
            return route('perawat.clinical.observations.index', $demoEncounterId);
        }

        return route('workspace.home');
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
