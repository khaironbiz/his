<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use App\Shared\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces an official yankep.or.id License Key when `config('license.enforced')` is true.
 */
final class EnsureValidLicense
{
    public function __construct(
        private readonly LicenseService $licenseService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('license.enforced', false)) {
            return $next($request);
        }

        if ($request->routeIs('license.*', 'auth.*', 'up')) {
            return $next($request);
        }

        $status = $this->licenseService->currentStatus();

        if (! $status['valid']) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $status['reason'],
                    'portal_url' => config('license.portal_url'),
                ], 402);
            }

            return redirect()->route('license.activate');
        }

        return $next($request);
    }
}
