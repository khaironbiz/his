<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Middleware;

use App\Modules\IAM\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces role-based access control on role-prefixed routes (`role:admin`, `role:dokter,perawat`).
 */
final class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->hasRole($roles)) {
            abort(403, 'Anda tidak memiliki hak akses role untuk halaman ini.');
        }

        return $next($request);
    }
}
