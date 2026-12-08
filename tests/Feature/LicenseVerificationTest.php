<?php

declare(strict_types=1);

use App\Modules\IAM\Domain\DTOs\CreateUserDto;
use App\Modules\IAM\Domain\DTOs\LoginDto;
use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Services\AuthService;
use App\Modules\IAM\Services\TotpService;
use App\Modules\IAM\Services\UserManagementService;
use App\Modules\Master\Models\Tenant;
use App\Shared\Jobs\RefreshTenantLicenseJob;
use App\Shared\Services\LicenseService;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

it('redirects to yankep.or.id activation page when license is enforced and missing, then unlocks after valid Ed25519 key activation', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.enforced', true);
    config()->set('license.public_key', base64_encode($publicKey));

    $tenant = Tenant::query()->create(['code' => 'RS-LIC', 'name' => 'RS Lisensi', 'subdomain' => 'lic', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.lic');

    // Without license, workspace redirects to /license/activate
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertRedirect(route('license.activate'));

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('license.activate'))
        ->assertOk()
        ->assertSee('https://yankep.or.id');

    // Activate with valid Ed25519 key signed by yankep.or.id private key
    $validKey = LicenseService::signPayload([
        'license_id' => 'lic-0001',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => 'RS-LIC',
        'edition' => 'enterprise',
        'max_users' => 10,
        'expires_at' => now()->addYear()->toIso8601String(),
    ], $secretKey);

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('license.activate.store'), ['license_key' => $validKey])
        ->assertRedirect(route('license.activate'))
        ->assertSessionHasNoErrors();

    // Workspace is now unlocked and license state is cached in Redis with active user count
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertOk();

    $cached = Cache::get("his:license:state:{$tenant->id}");
    expect($cached)->toBeArray()
        ->and($cached['valid'])->toBeTrue()
        ->and($cached['active_users'])->toBe(1)
        ->and($cached['max_users'])->toBe(10)
        ->and($cached['remaining_seats'])->toBe(9);
});

it('rejects tampered, expired, and wrong-tenant license keys', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.public_key', base64_encode($publicKey));

    $service = app(LicenseService::class);

    // 1. Tampered key (modified signature)
    $validKey = LicenseService::signPayload([
        'license_id' => 'lic-0002',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => 'RS-A',
        'expires_at' => now()->addMonth()->toIso8601String(),
    ], $secretKey);
    $tamperedKey = substr($validKey, 0, -2).'XX';
    expect($service->verifyKey($tamperedKey, 'RS-A')['valid'])->toBeFalse();

    // 2. Expired key
    $expiredKey = LicenseService::signPayload([
        'license_id' => 'lic-0003',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => 'RS-A',
        'expires_at' => now()->subDay()->toIso8601String(),
    ], $secretKey);
    expect($service->verifyKey($expiredKey, 'RS-A')['valid'])->toBeFalse();

    // 3. Wrong tenant_code
    expect($service->verifyKey($validKey, 'RS-B')['valid'])->toBeFalse();

    // 4. Valid for RS-A
    expect($service->verifyKey($validKey, 'RS-A')['valid'])->toBeTrue();
});

it('verifies license key online against https://yankep.or.id/api/licences, caches 24h in Redis, and handles grace period vs revocation', function (): void {
    config()->set('license.verify_mode', 'online');
    config()->set('license.verify_endpoint', 'https://yankep.or.id/api/licences');
    config()->set('license.cache_ttl_hours', 24);
    config()->set('license.api_key', 'yankep-outbound-api-key-test');

    $tenant = Tenant::query()->create(['code' => 'RS-LIVE', 'name' => 'RS Online', 'subdomain' => 'live', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.live');

    Http::fake([
        'https://yankep.or.id/api/licences' => Http::sequence()
            ->push([
                'valid' => true,
                'data' => [
                    'license_id' => 'yankep-live-001',
                    'tenant_code' => 'RS-LIVE',
                    'edition' => 'enterprise',
                    'max_users' => 25,
                    'expires_at' => now()->addYear()->toIso8601String(),
                ],
            ], 200)
            // Second call: simulate temporary 503 outage (should preserve 24h grace period)
            ->push(['message' => 'Service Unavailable'], 503)
            // Third call: simulate explicit revocation 403 (should immediately invalidate)
            ->push([
                'valid' => false,
                'message' => 'License Key telah dicabut oleh yankep.or.id.',
            ], 403),
    ]);

    TenantContext::set($tenant->id);

    $service = app(LicenseService::class);
    $service->activate('YANKEP-LIVE-KEY-2026', $admin->id);

    // 1. Initial activation stored in Redis with active user count
    $state1 = Cache::get($service->cacheKey($tenant->id));
    expect($state1['valid'])->toBeTrue()
        ->and($state1['active_users'])->toBe(1)
        ->and($state1['max_users'])->toBe(25)
        ->and($state1['remaining_seats'])->toBe(24)
        ->and($state1['sync_error'])->toBeNull();

    // 2. Hourly background job runs during 503 outage -> grace period keeps valid=true + sets sync_error
    (new RefreshTenantLicenseJob($tenant->id, forceOnline: true))->handle();
    $state2 = Cache::get($service->cacheKey($tenant->id));
    expect($state2['valid'])->toBeTrue()
        ->and($state2['sync_error'])->not->toBeNull();

    // 3. Next hourly job receives explicit 403 revocation -> immediately marks invalid
    (new RefreshTenantLicenseJob($tenant->id, forceOnline: true))->handle();
    $state3 = Cache::get($service->cacheKey($tenant->id));
    expect($state3['valid'])->toBeFalse()
        ->and($state3['reason'])->toContain('dicabut');

    Http::assertSent(static fn ($request): bool => $request->url() === 'https://yankep.or.id/api/licences'
        && $request->hasHeader('X-API-KEY', 'yankep-outbound-api-key-test')
        && $request['active_users_count'] === 1
        && $request['tenant_code'] === 'RS-LIVE');

    TenantContext::clear();
});

it('automatically refreshes Redis license state on user creation and enforces max_users quota', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.public_key', base64_encode($publicKey));
    config()->set('license.verify_mode', 'offline');

    $tenant = Tenant::query()->create(['code' => 'RS-QUOTA', 'name' => 'RS Kuota', 'subdomain' => 'quota', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.quota');

    TenantContext::set($tenant->id);
    $dokterRole = Role::query()->create(['code' => 'dokter', 'name' => 'Dokter', 'is_system' => true]);

    $licenseService = app(LicenseService::class);
    $key = LicenseService::signPayload([
        'license_id' => 'lic-quota-01',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => 'RS-QUOTA',
        'edition' => 'starter',
        'max_users' => 2, // Only 2 active users allowed (1 admin already exists -> 1 seat remaining)
        'expires_at' => now()->addYear()->toIso8601String(),
    ], $secretKey);

    $licenseService->activate($key, $admin->id);

    $before = Cache::get($licenseService->cacheKey($tenant->id));
    expect($before['active_users'])->toBe(1)
        ->and($before['remaining_seats'])->toBe(1);

    // Create 2nd user -> succeeds and immediately updates Redis license state
    $userService = app(UserManagementService::class);
    $userService->createUser(new CreateUserDto(
        name: 'dr. Budi Santoso',
        email: 'budi@rs-quota.id',
        username: 'dr.budi',
        pin: '482917',
        roleIds: [$dokterRole->id],
    ), $admin->id);

    $after = Cache::get($licenseService->cacheKey($tenant->id));
    expect($after['active_users'])->toBe(2)
        ->and($after['remaining_seats'])->toBe(0);

    // Attempt to create 3rd user -> rejected by license max_users quota
    expect(fn () => $userService->createUser(new CreateUserDto(
        name: 'dr. Citra Lestari',
        email: 'citra@rs-quota.id',
        username: 'dr.citra',
        pin: '739154',
        roleIds: [$dokterRole->id],
    ), $admin->id))->toThrow(ValidationException::class);

    TenantContext::clear();
});

it('dispatches hourly RefreshTenantLicenseJob for every active tenant via license:sync command', function (): void {
    Queue::fake();

    $activeTenant = Tenant::query()->create(['code' => 'RS-ACT', 'name' => 'RS Aktif', 'subdomain' => 'act', 'is_active' => true]);
    $inactiveTenant = Tenant::query()->create(['code' => 'RS-OFF', 'name' => 'RS Nonaktif', 'subdomain' => 'off', 'is_active' => false]);

    $this->artisan('license:sync')->assertExitCode(0);

    Queue::assertPushed(RefreshTenantLicenseJob::class, static fn (RefreshTenantLicenseJob $job): bool => $job->tenantId === $activeTenant->id);
    Queue::assertNotPushed(RefreshTenantLicenseJob::class, static fn (RefreshTenantLicenseJob $job): bool => $job->tenantId === $inactiveTenant->id);
});

it('exposes authenticated GET /api/license/current-users for yankep.or.id using dedicated YANKEP_API_KEY without PII', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.public_key', base64_encode($publicKey));
    config()->set('license.verify_mode', 'offline');
    config()->set('license.api_key', 'yankep-dedicated-api-key-2026');

    $tenant = Tenant::query()->create(['code' => 'RS-API', 'name' => 'RS API Telemetry', 'subdomain' => 'api-rs', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.api');
    $dokter = setupClinicalActor($tenant, 'dokter', 'dokter.api');

    // Create 1 inactive user to verify inactive_users vs active_users separation
    $inactive = setupClinicalActor($tenant, 'perawat', 'perawat.off');
    TenantContext::set($tenant->id);
    $inactive->update(['is_active' => false]);

    $licenseKey = LicenseService::signPayload([
        'license_id' => 'lic-api-01',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => 'RS-API',
        'edition' => 'enterprise',
        'max_users' => 20,
        'expires_at' => now()->addYear()->toIso8601String(),
    ], $secretKey);

    app(LicenseService::class)->activate($licenseKey, $admin->id);
    TenantContext::clear();

    // 1. Rejects unauthenticated, invalid token, AND raw License Key (strict key separation)
    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->getJson('/api/license/current-users')
        ->assertUnauthorized();

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->withToken($licenseKey)
        ->getJson('/api/license/current-users')
        ->assertUnauthorized();

    // 2. Accepts dedicated Bearer YANKEP_API_KEY and returns accurate counts + role breakdown without PII
    $response = $this->withHeader('X-Tenant-Code', $tenant->code)
        ->withToken('yankep-dedicated-api-key-2026')
        ->getJson('/api/license/current-users')
        ->assertOk()
        ->assertJson([
            'tenant_code' => 'RS-API',
            'tenant_name' => 'RS API Telemetry',
            'license_valid' => true,
            'edition' => 'enterprise',
            'active_users' => 2,
            'inactive_users' => 1,
            'total_users' => 3,
            'max_users' => 20,
            'remaining_seats' => 18,
            'over_quota' => false,
            'roles_breakdown' => [
                'admin' => 1,
                'dokter' => 1,
            ],
        ]);

    expect($response->getContent())
        ->not->toContain($admin->username)
        ->not->toContain($dokter->email);

    // 3. Also accepts X-Api-Key header
    $this->withHeaders([
        'X-Tenant-Code' => $tenant->code,
        'X-Api-Key' => 'yankep-dedicated-api-key-2026',
    ])
        ->getJson('/api/license/current-users?fresh=1')
        ->assertOk()
        ->assertJsonPath('active_users', 2)
        ->assertJsonPath('current_user', 2)
        ->assertJsonPath('max_user', 20);
});

it('parses the 6-field yankep.or.id response and blocks user login when valid_to is expired', function (): void {
    config()->set('license.verify_mode', 'online');
    config()->set('license.verify_endpoint', 'https://yankep.or.id/api/licences');
    config()->set('license.env_key', 'YANKEP-EXPIRY-KEY-2026');

    $tenant = Tenant::query()->create(['code' => 'RS-EXP', 'name' => 'RS Expired Test', 'subdomain' => 'exp', 'is_active' => true]);
    $user = setupClinicalActor($tenant, 'dokter', 'dr.exp');

    Http::fake([
        'https://yankep.or.id/api/licences' => Http::sequence()
            // 1. Active response with the exact 6 fields
            ->push([
                'license' => 'YANKEP-EXPIRY-KEY-2026',
                'tenant_code' => 'RS-EXP',
                'tenant_name' => 'RS Expired Test',
                'max_user' => 30,
                'current_user' => 1,
                'valid_to' => now()->addDays(10)->toDateString(),
            ], 200)
            // 2. Expired response (valid_to in the past)
            ->push([
                'license' => 'YANKEP-EXPIRY-KEY-2026',
                'tenant_code' => 'RS-EXP',
                'tenant_name' => 'RS Expired Test',
                'max_user' => 30,
                'current_user' => 1,
                'valid_to' => now()->subDay()->toDateString(),
            ], 200),
    ]);

    TenantContext::set($tenant->id);
    $licenseService = app(LicenseService::class);

    // 1. Sync active license -> valid and all 6 fields stored in Redis
    $activeState = $licenseService->refreshTenantLicense($tenant->id, forceOnline: true);
    expect($activeState['valid'])->toBeTrue()
        ->and($activeState['expired'])->toBeFalse()
        ->and($activeState['license'])->toBe('YANKEP-EXPIRY-KEY-2026')
        ->and($activeState['tenant_code'])->toBe('RS-EXP')
        ->and($activeState['tenant_name'])->toBe('RS Expired Test')
        ->and($activeState['max_user'])->toBe(30)
        ->and($activeState['current_user'])->toBe(1)
        ->and($activeState['valid_to'])->toBe(now()->addDays(10)->toDateString());

    // 2. Sync expired license -> valid=false, expired=true
    $expiredState = $licenseService->refreshTenantLicense($tenant->id, forceOnline: true);
    expect($expiredState['valid'])->toBeFalse()
        ->and($expiredState['expired'])->toBeTrue();

    // 3. User CANNOT login even with valid username + PIN + TOTP when valid_to is expired
    $totpSecret = Crypt::decryptString((string) $user->totp_secret_encrypted);
    $validOtp = app(TotpService::class)->currentCode($totpSecret);

    expect(fn () => app(AuthService::class)->attemptLogin(new LoginDto(
        username: $user->username,
        pin: '849201',
        otp: $validOtp,
        ipAddress: '127.0.0.1',
    )))->toThrow(ValidationException::class, 'kedaluwarsa');

    TenantContext::clear();
});

it('verifies Ed25519 signed online responses, sends instance_id, shows H-14 warning, and allows Admin recovery renewal without SSH', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.verify_mode', 'online');
    config()->set('license.verify_endpoint', 'https://yankep.or.id/api/licences');
    config()->set('license.public_key', base64_encode($publicKey));
    config()->set('license.require_signed_response', true);
    config()->set('license.warning_days', 14);
    config()->set('license.instance_id', 'his-rs-ent-001');

    $tenant = Tenant::query()->create(['code' => 'RS-ENT', 'name' => 'RS Enterprise', 'subdomain' => 'ent', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.ent');
    $dokter = setupClinicalActor($tenant, 'dokter', 'dr.ent');

    $validBody = json_encode([
        'license' => 'YANKEP-SIGNED-2026',
        'tenant_code' => 'RS-ENT',
        'tenant_name' => 'RS Enterprise',
        'max_user' => 50,
        'current_user' => 2,
        'valid_to' => now()->addDays(7)->toDateString(), // H-7 -> triggers expiring_soon warning!
    ], JSON_THROW_ON_ERROR);
    $nowTs = (string) time();
    $validSig = LicenseService::signResponseBody($validBody, $nowTs, $secretKey);

    $expiredBody = json_encode([
        'license' => 'YANKEP-EXPIRED-2026',
        'tenant_code' => 'RS-ENT',
        'tenant_name' => 'RS Enterprise',
        'max_user' => 50,
        'current_user' => 2,
        'valid_to' => now()->subDay()->toDateString(),
    ], JSON_THROW_ON_ERROR);
    $expiredSig = LicenseService::signResponseBody($expiredBody, $nowTs, $secretKey);

    Http::fake([
        'https://yankep.or.id/api/licences' => Http::sequence()
            // 1. Unsigned spoofed response -> must be rejected
            ->push($validBody, 200, ['Content-Type' => 'application/json'])
            // 2. Properly signed response with H-7 valid_to -> accepted + expiring_soon=true
            ->push($validBody, 200, [
                'Content-Type' => 'application/json',
                'X-Yankep-Timestamp' => $nowTs,
                'X-Yankep-Signature' => $validSig,
            ])
            // 3. Expired signed response -> locks login
            ->push($expiredBody, 200, [
                'Content-Type' => 'application/json',
                'X-Yankep-Timestamp' => $nowTs,
                'X-Yankep-Signature' => $expiredSig,
            ])
            // 4. Renewed signed response via Admin recovery
            ->push($validBody, 200, [
                'Content-Type' => 'application/json',
                'X-Yankep-Timestamp' => $nowTs,
                'X-Yankep-Signature' => $validSig,
            ]),
    ]);

    TenantContext::set($tenant->id);
    $licenseService = app(LicenseService::class);

    // 1. Spoofed unsigned response rejected
    $spoofed = $licenseService->verifyKey('YANKEP-SIGNED-2026', 'RS-ENT', forceOnline: true);
    expect($spoofed['valid'])->toBeFalse()
        ->and($spoofed['reason'])->toContain('tanda tangan');

    // 2. Signed H-7 response accepted, flags expiring_soon=true, and sends instance_id
    $licenseService->activate('YANKEP-SIGNED-2026', $admin->id);
    $h7State = $licenseService->currentStatus($tenant->id);
    expect($h7State['valid'])->toBeTrue()
        ->and($h7State['expiring_soon'])->toBeTrue()
        ->and($h7State['days_remaining'])->toBeLessThanOrEqual(8)
        ->and($h7State['instance_id'])->toBe('his-rs-ent-001');

    Http::assertSent(static fn ($request): bool => $request['instance_id'] === 'his-rs-ent-001');

    // 3. Workspace shows H-14/H-7 expiry warning banner
    TenantContext::clear();
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertOk()
        ->assertSee('Peringatan Masa Berlaku Lisensi');

    // 4. License expires -> non-admin cannot recover, Admin RS CAN recover via POST /license/recover without SSH
    TenantContext::set($tenant->id);
    $licenseService->refreshTenantLicense($tenant->id, forceOnline: true);
    expect($licenseService->isExpired($tenant->id))->toBeTrue();
    TenantContext::clear();

    $dokterOtp = app(TotpService::class)->currentCode(Crypt::decryptString((string) $dokter->totp_secret_encrypted));
    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('license.recover'), [
            'username' => $dokter->username,
            'pin' => '849201',
            'otp' => $dokterOtp,
            'license_key' => 'YANKEP-SIGNED-2026',
        ])
        ->assertSessionHasErrors('username');

    $adminOtp = app(TotpService::class)->currentCode(Crypt::decryptString((string) $admin->totp_secret_encrypted));
    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('license.recover'), [
            'username' => $admin->username,
            'pin' => '849201',
            'otp' => $adminOtp,
            'license_key' => 'YANKEP-SIGNED-2026',
        ])
        ->assertRedirect(route('auth.login'))
        ->assertSessionHasNoErrors();

    TenantContext::set($tenant->id);
    expect($licenseService->isExpired($tenant->id))->toBeFalse();
    TenantContext::clear();
});

it('displays navbar alert when tenant license is invalid and hides it when active with tenant isolation', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.enforced', false);
    config()->set('license.public_key', base64_encode($publicKey));

    $tenantValid = Tenant::query()->create(['code' => 'RS-NAV-OK', 'name' => 'RS Lisensi Aktif', 'subdomain' => 'nav-ok', 'is_active' => true]);
    $tenantInvalid = Tenant::query()->create(['code' => 'RS-NAV-NO', 'name' => 'RS Belum Lisensi', 'subdomain' => 'nav-no', 'is_active' => true]);

    $adminValid = setupClinicalActor($tenantValid, 'admin', 'admin.navok');
    $adminInvalid = setupClinicalActor($tenantInvalid, 'admin', 'admin.navno');
    $dokterInvalid = setupClinicalActor($tenantInvalid, 'dokter', 'dokter.navno');

    // Activate license only for Tenant A
    $validKey = LicenseService::signPayload([
        'license_id' => 'lic-nav-001',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => 'RS-NAV-OK',
        'edition' => 'enterprise',
        'max_users' => 25,
        'valid_to' => now()->addYear()->toDateString(),
    ], $secretKey);

    TenantContext::set($tenantValid->id, $tenantValid);
    app(LicenseService::class)->activate($validKey, $adminValid->id);
    TenantContext::clear();

    // Tenant A (valid license) does not see the inactive license alert in navbar
    $this->actingAs($adminValid)
        ->withHeader('X-Tenant-Code', $tenantValid->code)
        ->get('/')
        ->assertOk()
        ->assertDontSee('data-testid="navbar-license-alert"', false)
        ->assertDontSee('Lisensi tidak aktif');

    // Tenant B (invalid/missing license) Admin sees alert linking to Pengaturan RS
    $this->actingAs($adminInvalid)
        ->withHeader('X-Tenant-Code', $tenantInvalid->code)
        ->get('/')
        ->assertOk()
        ->assertSee('data-testid="navbar-license-alert"', false)
        ->assertSee('Lisensi tidak aktif')
        ->assertSee(route('admin.master.settings.index', ['group' => 'system']), false);

    // Tenant B non-admin sees alert linking to /license/activate
    $this->actingAs($dokterInvalid)
        ->withHeader('X-Tenant-Code', $tenantInvalid->code)
        ->get('/')
        ->assertOk()
        ->assertSee('data-testid="navbar-license-alert"', false)
        ->assertSee('Lisensi tidak aktif')
        ->assertSee(route('license.activate'), false);
});
