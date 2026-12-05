<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\IAM\Domain\DTOs\LoginDto;
use App\Modules\IAM\Services\AuthService;
use App\Shared\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class LicenseController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenseService,
        private readonly AuthService $authService,
    ) {}

    public function show(): View
    {
        return view('license.activate', [
            'status' => $this->licenseService->currentStatus(),
            'portalUrl' => (string) config('license.portal_url', 'https://yankep.or.id'),
            'enforced' => (bool) config('license.enforced', false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'license_key' => ['required', 'string', 'min:8'],
        ]);

        $this->licenseService->activate(
            rawKey: (string) $validated['license_key'],
            actorUserId: $request->user()?->id,
        );

        return redirect()
            ->route('license.activate')
            ->with('status', 'License Key resmi dari yankep.or.id berhasil diaktivasi.');
    }

    /**
     * Emergency Admin RS license renewal when `valid_to` has expired (login blocked, no SSH needed).
     */
    public function recover(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string'],
            'pin' => ['required', 'string', 'min:6'],
            'otp' => ['required', 'string', 'size:6'],
            'license_key' => ['required', 'string', 'min:8'],
        ]);

        $admin = $this->authService->verifyAdminCredentialsForLicenseRecovery(new LoginDto(
            username: (string) $validated['username'],
            pin: (string) $validated['pin'],
            otp: (string) $validated['otp'],
            ipAddress: $request->ip(),
        ));

        $this->licenseService->activate(
            rawKey: (string) $validated['license_key'],
            actorUserId: $admin->id,
        );

        return redirect()
            ->route('auth.login')
            ->with('status', 'License Key baru berhasil diaktivasi oleh Admin RS. Seluruh user kini dapat login kembali.');
    }
}
