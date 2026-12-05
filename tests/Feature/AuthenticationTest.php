<?php

declare(strict_types=1);

use App\Modules\IAM\Domain\Enums\AuthEventType;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\AuthService;
use App\Modules\IAM\Services\PinPolicyService;
use App\Modules\IAM\Services\TotpService;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function createAuthTestTenantAndUser(string $tenantCode = 'RS-AUTH', string $username = 'dr.sari', string $pin = '739152'): array
{
    $tenant = Tenant::query()->create([
        'code' => $tenantCode,
        'name' => 'RS '.$tenantCode,
        'subdomain' => strtolower($tenantCode),
        'is_active' => true,
    ]);

    $totp = app(TotpService::class);
    $secret = $totp->generateSecret();

    $user = TenantContext::run($tenant->id, function () use ($username, $pin, $secret): User {
        return User::query()->create([
            'name' => 'dr. Sari',
            'email' => $username.'@hospital.local',
            'username' => $username,
            'pin_hash' => Hash::make($pin),
            'totp_secret_encrypted' => Crypt::encryptString($secret),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
    });

    return [$tenant, $user, $secret];
}

it('authenticates user with valid username, PIN, and Google Authenticator TOTP and logs audit event', function (): void {
    [$tenant, $user, $secret] = createAuthTestTenantAndUser();
    $otp = app(TotpService::class)->currentCode($secret);

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post('/login', [
            'username' => 'dr.sari',
            'pin' => '739152',
            'otp' => $otp,
        ])
        ->assertRedirect(route('workspace.home'));

    $this->assertAuthenticatedAs($user);

    $logged = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->where('actor_user_id', $user->id)
        ->where('event_type', AuthEventType::LOGIN_SUCCESS->value)
        ->exists();

    expect($logged)->toBeTrue();
});

it('rejects replayed OTP code within 60-second anti-replay window', function (): void {
    [$tenant, $user, $secret] = createAuthTestTenantAndUser();
    $otp = app(TotpService::class)->currentCode($secret);

    // First login succeeds
    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post('/login', ['username' => 'dr.sari', 'pin' => '739152', 'otp' => $otp])
        ->assertRedirect(route('workspace.home'));

    // Logout and attempt to reuse the exact same OTP
    $this->withHeader('X-Tenant-Code', $tenant->code)->post('/logout');

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post('/login', ['username' => 'dr.sari', 'pin' => '739152', 'otp' => $otp])
        ->assertSessionHasErrors(['username' => AuthService::GENERIC_ERROR_MESSAGE]);

    $this->assertGuest();
});

it('returns identical generic error for wrong PIN vs wrong OTP and locks account after 5 failures', function (): void {
    [$tenant, $user, $secret] = createAuthTestTenantAndUser();
    $validOtp = app(TotpService::class)->currentCode($secret);

    // Wrong PIN
    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post('/login', ['username' => 'dr.sari', 'pin' => '999888', 'otp' => $validOtp])
        ->assertSessionHasErrors(['username' => AuthService::GENERIC_ERROR_MESSAGE]);

    // Wrong OTP (4 more attempts -> total 5 -> account locked)
    for ($i = 0; $i < 4; $i++) {
        $this->withHeader('X-Tenant-Code', $tenant->code)
            ->post('/login', ['username' => 'dr.sari', 'pin' => '739152', 'otp' => '000000'])
            ->assertSessionHasErrors(['username' => AuthService::GENERIC_ERROR_MESSAGE]);
    }

    TenantContext::run($tenant->id, function () use ($user): void {
        $fresh = $user->fresh();
        expect($fresh->failed_login_attempts)->toBe(5)
            ->and($fresh->isLocked())->toBeTrue();
    });

    $lockedAudit = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->where('event_type', AuthEventType::ACCOUNT_LOCKED->value)
        ->exists();

    expect($lockedAudit)->toBeTrue();
});

it('rejects weak PIN patterns via PinPolicyService', function (): void {
    $policy = app(PinPolicyService::class);

    expect($policy->isStrong('123456'))->toBeFalse()
        ->and($policy->isStrong('654321'))->toBeFalse()
        ->and($policy->isStrong('000000'))->toBeFalse()
        ->and($policy->isStrong('111111'))->toBeFalse()
        ->and($policy->isStrong('12345'))->toBeFalse()
        ->and($policy->isStrong('849201'))->toBeTrue();
});

it('logs out authenticated user cleanly and renders login page without redirect loop', function (): void {
    [$tenant, $user, $secret] = createAuthTestTenantAndUser();
    $otp = app(TotpService::class)->currentCode($secret);

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post('/login', ['username' => 'dr.sari', 'pin' => '739152', 'otp' => $otp])
        ->assertRedirect(route('workspace.home'));

    $this->assertAuthenticatedAs($user);

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->post('/logout')
        ->assertRedirect(route('auth.login'));

    $this->assertGuest();

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/login')
        ->assertOk()
        ->assertSee('Masuk ke Sistem');
});
