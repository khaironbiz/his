<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Middleware;

use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\AuthService;
use App\Modules\Master\Contracts\TenantSettingsInterface;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Automatically terminates idle sessions on shared hospital workstations.
 */
final class EnforceIdleTimeout
{
    public const SESSION_LAST_ACTIVITY_KEY = 'his_last_activity_at';

    public function __construct(
        private readonly AuthService $authService,
        private readonly TenantSettingsInterface $tenantSettings,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user !== null) {
            if (! $user->is_active) {
                $this->authService->recordLogout($user, $request->ip(), idleTimeout: false);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Akun Anda telah dinonaktifkan oleh Admin RS.'], 401);
                }

                return redirect()
                    ->route('auth.login')
                    ->withErrors(['username' => 'Akun Anda telah dinonaktifkan oleh Admin RS.']);
            }

            $timeoutMinutes = $this->tenantSettings->getInt(
                'security.idle_timeout_minutes',
                (int) config('his.auth.idle_timeout_minutes', 20),
            );
            $timeoutSeconds = max(1, $timeoutMinutes) * 60;
            $lastActivity = $request->session()->get(self::SESSION_LAST_ACTIVITY_KEY);
            $now = now()->timestamp;

            if (is_int($lastActivity) && ($now - $lastActivity) > $timeoutSeconds) {
                $this->authService->recordLogout($user, $request->ip(), idleTimeout: true);
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Sesi berakhir karena tidak aktif.'], 401);
                }

                return redirect()
                    ->route('auth.login')
                    ->with('status', 'Sesi berakhir otomatis karena tidak aktif. Silakan login kembali.');
            }

            $request->session()->put(self::SESSION_LAST_ACTIVITY_KEY, $now);
        }

        return $next($request);
    }
}
