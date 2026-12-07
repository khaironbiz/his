<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Contracts\AuditEventLoggerInterface;
use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\TotpService;
use App\Shared\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

final class TotpSetupController extends Controller
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly AuditEventLoggerInterface $auditLogger,
    ) {}

    public function show(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('globalIdentity');

        $encryptedSecret = $user->effectiveTotpSecretEncrypted();
        $secret = $encryptedSecret
            ? Crypt::decryptString($encryptedSecret)
            : $this->totpService->generateSecret();

        if (! $encryptedSecret) {
            $newEncrypted = Crypt::encryptString($secret);
            $user->forceFill(['totp_secret_encrypted' => $newEncrypted])->save();
            $user->globalIdentity?->forceFill(['totp_secret_encrypted' => $newEncrypted])->save();
        }

        $tenantName = TenantContext::tenant()?->name ?? config('app.name');

        return view('iam::auth.totp-setup', [
            'secret' => $secret,
            'provisioningUri' => $this->totpService->provisioningUri($tenantName, $user->username, $secret),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate(['otp' => ['required', 'digits:6']]);

        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('globalIdentity');
        $secret = Crypt::decryptString((string) $user->effectiveTotpSecretEncrypted());

        if (! $this->totpService->consumeCode($user->totpThrottleKey(), $secret, (string) $validated['otp'])) {
            return back()->withErrors(['otp' => 'Kode OTP Google Authenticator tidak valid atau sudah digunakan.']);
        }

        $confirmedAt = now();
        $user->forceFill(['totp_confirmed_at' => $confirmedAt])->save();
        $user->globalIdentity?->forceFill(['totp_confirmed_at' => $confirmedAt])->save();

        $this->auditLogger->log(
            AuthEventType::TOTP_CONFIRMED->value,
            actorUserId: $user->id,
            metadata: ['username' => $user->username],
            ipAddress: $request->ip(),
        );

        return redirect()->route('workspace.home')->with('status', 'Google Authenticator berhasil dikonfirmasi.');
    }
}
