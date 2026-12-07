<?php

declare(strict_types=1);

use App\Modules\IAM\Domain\DTOs\CreateUserDto;
use App\Modules\IAM\Domain\DTOs\LoginDto;
use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\GlobalIdentity;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\AuthService;
use App\Modules\IAM\Services\TenantSwitcherService;
use App\Modules\IAM\Services\TotpService;
use App\Modules\IAM\Services\UserManagementService;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\ActiveRoleContext;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('links a doctor registered across multiple hospitals to one GlobalIdentity, shares PIN+TOTP with global OTP anti-replay, and switches tenants via single-use handoff token', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-MULTI-A',
        'name' => 'RS Harapan Bunda',
        'subdomain' => 'rs-multi-a',
        'is_active' => true,
    ]);

    $tenantB = Tenant::query()->create([
        'code' => 'RS-MULTI-B',
        'name' => 'RS Sentosa Medika',
        'subdomain' => 'rs-multi-b',
        'is_active' => true,
    ]);

    $tenantC = Tenant::query()->create([
        'code' => 'RS-MULTI-C',
        'name' => 'RS Tanpa Akses',
        'subdomain' => 'rs-multi-c',
        'is_active' => true,
    ]);

    $userService = app(UserManagementService::class);
    $authService = app(AuthService::class);
    $totpService = app(TotpService::class);
    $switcherService = app(TenantSwitcherService::class);

    // 1. Register Dr. Nadia at RS A (role: dokter)
    $resultA = TenantContext::run($tenantA->id, static function () use ($userService): array {
        $roleDokter = Role::query()->firstOrCreate(['code' => 'dokter'], ['name' => 'Dokter', 'is_system' => true]);

        return $userService->createUser(new CreateUserDto(
            name: 'dr. Nadia Sp.PD',
            email: 'dr.nadia@klinik.id',
            username: 'dr.nadia',
            pin: '849201',
            roleIds: [$roleDokter->id],
        ));
    });

    /** @var User $userA */
    $userA = $resultA['user'];
    $secretA = $resultA['totp_secret'];

    // Confirm TOTP once on RS A (syncs to GlobalIdentity)
    TenantContext::run($tenantA->id, static function () use ($userA): void {
        $confirmedAt = now();
        $userA->forceFill(['totp_confirmed_at' => $confirmedAt])->save();
        $userA->globalIdentity?->forceFill(['totp_confirmed_at' => $confirmedAt])->save();
    });

    // 2. Register the same doctor (same email) at RS B (role: apoteker) — must reuse GlobalIdentity!
    $resultB = TenantContext::run($tenantB->id, static function () use ($userService): array {
        $roleApoteker = Role::query()->firstOrCreate(['code' => 'apoteker'], ['name' => 'Apoteker', 'is_system' => true]);

        return $userService->createUser(new CreateUserDto(
            name: 'dr. Nadia Sp.PD',
            email: 'DR.NADIA@klinik.id', // Case-insensitive match
            username: 'nadia.rsb',
            pin: '991122', // Ignored because GlobalIdentity already exists with PIN 849201
            roleIds: [$roleApoteker->id],
        ));
    });

    /** @var User $userB */
    $userB = $resultB['user'];

    expect($userA->global_identity_id)->not->toBeNull()
        ->and($userB->global_identity_id)->toBe($userA->global_identity_id)
        ->and(GlobalIdentity::query()->count())->toBe(1)
        ->and($userB->hasConfirmedTotp())->toBeTrue();

    // 3. Doctor logs in at RS B using RS A's original PIN (`849201`) & TOTP secret!
    $otpNow = $totpService->currentCode($secretA);

    TenantContext::run($tenantB->id, static function () use ($authService, $otpNow): void {
        $loggedIn = $authService->attemptLogin(new LoginDto(
            username: 'nadia.rsb',
            pin: '849201',
            otp: $otpNow,
            ipAddress: '127.0.0.1',
        ));
        expect($loggedIn->username)->toBe('nadia.rsb');
    });

    // 4. Global OTP anti-replay: reusing the exact same OTP on RS A within 60s must fail
    TenantContext::run($tenantA->id, static function () use ($authService, $otpNow): void {
        expect(fn () => $authService->attemptLogin(new LoginDto(
            username: 'dr.nadia',
            pin: '849201',
            otp: $otpNow,
            ipAddress: '127.0.0.1',
        )))->toThrow(ValidationException::class);
    });

    // 5. Sidebar on RS A displays the Tenant Switcher with both RS A and RS B
    $this->actingAs($userA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('workspace.home'))
        ->assertOk()
        ->assertSee('data-testid="tenant-switcher"', false)
        ->assertSee('RS Harapan Bunda')
        ->assertSee('RS Sentosa Medika')
        ->assertDontSee('RS Tanpa Akses');

    // 6. Doctor CANNOT switch to RS C (no membership)
    $this->actingAs($userA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('auth.tenant.switch'), [
            'tenant_id' => $tenantC->id,
        ])
        ->assertForbidden();

    // 7. Initiate switch from RS A -> RS B
    $switchResponse = $this->actingAs($userA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('auth.tenant.switch'), [
            'tenant_id' => $tenantB->id,
        ]);

    $switchResponse->assertRedirect();
    $handoffUrl = (string) $switchResponse->headers->get('Location');
    expect($handoffUrl)->toContain('/auth/tenant-handoff/');

    // 8. Consume one-time handoff token on RS B
    $handoffResponse = $this->withHeader('X-Tenant-Code', $tenantB->code)
        ->get($handoffUrl);

    $handoffResponse->assertRedirect(route('apoteker.pharmacy.queue.index'))
        ->assertSessionHas(ActiveRoleContext::SESSION_KEY, 'apoteker');

    $this->assertAuthenticatedAs($userB);

    // 9. Replaying the same handoff token a second time MUST fail with 403
    $this->withHeader('X-Tenant-Code', $tenantB->code)
        ->get($handoffUrl)
        ->assertForbidden();

    // 10. Both tenants recorded append-only `auth.tenant.switched` audit events
    expect(DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenantA->id)
        ->where('event_type', AuthEventType::TENANT_SWITCHED->value)
        ->count())->toBe(1)
        ->and(DB::table(SchemaTable::name('audit.audit_events'))
            ->where('tenant_id', $tenantB->id)
            ->where('event_type', AuthEventType::TENANT_SWITCHED->value)
            ->count())->toBe(1);

    // 11. Deactivating doctor's account in RS B removes RS B from Tenant Switcher without affecting RS A
    TenantContext::run($tenantB->id, static function () use ($userB): void {
        $userB->forceFill(['is_active' => false])->save();
    });

    TenantContext::run($tenantA->id, static function () use ($switcherService, $userA, $tenantA): void {
        $accessible = $switcherService->accessibleTenantsFor($userA);
        expect($accessible)->toHaveCount(1)
            ->and($accessible->first()['id'])->toBe($tenantA->id);
    });

    $this->actingAs($userA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('auth.tenant.switch'), [
            'tenant_id' => $tenantB->id,
        ])
        ->assertForbidden();
});

it('verifies decrypted TOTP secret on linked user matches GlobalIdentity secret', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-MULTI-ENC',
        'name' => 'RS Encryption Check',
        'subdomain' => 'rs-multi-enc',
        'is_active' => true,
    ]);

    $userService = app(UserManagementService::class);
    $result = TenantContext::run($tenant->id, static function () use ($userService): array {
        $role = Role::query()->firstOrCreate(['code' => 'dokter'], ['name' => 'Dokter', 'is_system' => true]);

        return $userService->createUser(new CreateUserDto(
            name: 'dr. Rina',
            email: 'dr.rina@klinik.id',
            username: 'dr.rina',
            pin: '738291',
            roleIds: [$role->id],
        ));
    });

    /** @var User $user */
    $user = $result['user'];
    $decrypted = Crypt::decryptString((string) $user->effectiveTotpSecretEncrypted());

    expect($decrypted)->toBe($result['totp_secret']);
});
