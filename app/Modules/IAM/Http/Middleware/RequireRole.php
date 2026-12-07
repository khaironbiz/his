<?php

declare(strict_types=1);

namespace App\Modules\IAM\Http\Middleware;

use App\Modules\IAM\Models\User;
use App\Shared\Support\ActiveRoleContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces role-based access control on role-prefixed routes (`role:admin`, `role:dokter,perawat`).
 *
 * For multi-role accounts, route access is strictly scoped to the user's currently active role
 * in the session so staff cannot accidentally act outside their selected workspace role.
 */
final class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            abort(403, 'Anda tidak memiliki hak akses role untuk halaman ini.');
        }

        $activeRole = ActiveRoleContext::resolve($user, $request);

        if ($activeRole !== null && in_array($activeRole, $roles, true)) {
            return $next($request);
        }

        if ($user->hasRole($roles)) {
            $activeRoleModel = ActiveRoleContext::resolveRole($user, $request);
            $activeLabel = $activeRoleModel?->name ?? $activeRole ?? 'tidak diketahui';

            abort(
                403,
                "Akses dibatasi ke peran aktif Anda saat ini ({$activeLabel}). Beralih peran melalui Switcher di sidebar untuk membuka halaman ini."
            );
        }

        abort(403, 'Anda tidak memiliki hak akses role untuk halaman ini.');
    }
}
