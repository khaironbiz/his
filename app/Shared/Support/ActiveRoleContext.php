<?php

declare(strict_types=1);

namespace App\Shared\Support;

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Manages the authenticated user's single active role within the current session.
 *
 * For multi-role staff accounts, restricting both sidebar navigation and `role:*`
 * route authorization to one active role at a time keeps the workspace focused
 * and prevents accidental cross-role operations.
 */
final class ActiveRoleContext
{
    public const SESSION_KEY = 'his.active_role';

    /**
     * Deterministic fallback priority when a multi-role user has no active role stored yet.
     *
     * @var array<int, string>
     */
    private const DEFAULT_ROLE_PRIORITY = [
        'admission',
        'admin',
        'org_manager',
        'apoteker',
        'gudang_farmasi',
        'pengadaan',
        'gudang_umum',
        'gudang_gizi',
        'kasir',
        'akuntansi',
        'dokter',
        'perawat',
    ];

    /**
     * Resolve the active role code for a user.
     *
     * Always validates the session value against the user's currently assigned roles
     * so revoked roles are immediately discarded.
     */
    public static function resolve(?User $user, ?Request $request = null): ?string
    {
        if ($user === null) {
            return null;
        }

        $user->loadMissing('roles');

        if ($user->roles->isEmpty()) {
            return null;
        }

        $sessionRole = self::readFromSession($request);

        if ($sessionRole !== null && $user->hasRole($sessionRole)) {
            return $sessionRole;
        }

        return self::defaultRoleCode($user);
    }

    /**
     * Resolve the active Role model for a user.
     */
    public static function resolveRole(?User $user, ?Request $request = null): ?Role
    {
        $code = self::resolve($user, $request);

        if ($code === null || $user === null) {
            return null;
        }

        return $user->roles->first(static fn (Role $role): bool => $role->code === $code);
    }

    /**
     * Persist the chosen active role code in the user's session.
     */
    public static function set(Request $request, string $roleCode): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $roleCode);
        }
    }

    /**
     * Clear the active role from the session.
     */
    public static function clear(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    /**
     * Check whether the user's currently active role matches one of the given role codes.
     *
     * @param  string|array<int, string>  $roleCodes
     */
    public static function hasActiveRole(?User $user, string|array $roleCodes, ?Request $request = null): bool
    {
        $activeRole = self::resolve($user, $request);

        if ($activeRole === null) {
            return false;
        }

        $codes = is_array($roleCodes) ? $roleCodes : [$roleCodes];

        return in_array($activeRole, $codes, true);
    }

    /**
     * Resolve the default landing URL for a specific role code.
     */
    public static function landingUrlForRole(?string $roleCode): string
    {
        return match ($roleCode) {
            'admission' => route('admission.patient.registrations.index'),
            'admin' => route('admin.iam.users.index'),
            'apoteker' => route('apoteker.pharmacy.queue.index'),
            'gudang_farmasi' => route('gudang_farmasi.procurement.stock.index'),
            'pengadaan' => route('pengadaan.procurement.orders.index'),
            'gudang_umum' => route('gudang_umum.procurement.dashboard'),
            'gudang_gizi' => route('gudang_gizi.procurement.dashboard'),
            'kasir' => route('kasir.billing.invoices.index'),
            'akuntansi' => route('akuntansi.accounting.reports.index'),
            'dokter' => self::clinicalLandingUrl('dokter'),
            'perawat' => self::clinicalLandingUrl('perawat'),
            default => route('workspace.home'),
        };
    }

    private static function clinicalLandingUrl(string $roleCode): string
    {
        $tenantId = TenantContext::id();
        $demoEncounterId = $tenantId !== null
            ? DB::table(SchemaTable::name('clinical.encounters'))
                ->where('tenant_id', $tenantId)
                ->value('id')
            : null;

        if ($demoEncounterId !== null) {
            return $roleCode === 'dokter'
                ? route('dokter.clinical.encounters.show', $demoEncounterId)
                : route('perawat.clinical.observations.index', $demoEncounterId);
        }

        return $roleCode === 'dokter'
            ? route('dokter.clinical.encounters.index')
            : route('perawat.clinical.encounters.index');
    }

    private static function defaultRoleCode(User $user): ?string
    {
        foreach (self::DEFAULT_ROLE_PRIORITY as $priorityCode) {
            if ($user->hasRole($priorityCode)) {
                return $priorityCode;
            }
        }

        /** @var Role|null $first */
        $first = $user->roles->sortBy('code')->first();

        return $first?->code;
    }

    private static function readFromSession(?Request $request = null): ?string
    {
        $req = $request ?? (app()->bound('request') ? request() : null);

        if ($req instanceof Request && $req->hasSession()) {
            $value = $req->session()->get(self::SESSION_KEY);

            return is_string($value) && $value !== '' ? $value : null;
        }

        return null;
    }
}
