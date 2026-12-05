<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Shared\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Server-to-server telemetry endpoint consumed by `yankep.or.id` to read
 * current active user counts and license seat utilization without exposing PII.
 */
final class LicenseUsersApiController extends Controller
{
    public function __construct(
        private readonly LicenseService $licenseService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $token = $request->bearerToken()
            ?? $request->header('X-Api-Key')
            ?? $request->header('X-Yankep-Api-Key');

        $tokenString = is_string($token) ? $token : null;

        if (! $this->licenseService->isAuthorizedTelemetryToken($tokenString)) {
            return response()->json([
                'message' => 'Unauthorized. Sertakan Authorization: Bearer <YANKEP_API_KEY> atau header X-Api-Key yang valid.',
            ], 401);
        }

        $fresh = $request->boolean('fresh', false);

        return response()->json(
            $this->licenseService->currentUsersSummary(fresh: $fresh),
        );
    }
}
