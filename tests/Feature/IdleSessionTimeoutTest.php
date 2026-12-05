<?php

declare(strict_types=1);

use App\Modules\IAM\Http\Middleware\EnforceIdleTimeout;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

it('automatically logs out user when session exceeds idle timeout threshold', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-IDLE',
        'name' => 'RS Idle Test',
        'subdomain' => 'idle',
        'is_active' => true,
    ]);

    $user = TenantContext::run($tenant->id, fn (): User => User::query()->create([
        'name' => 'Perawat Shift',
        'email' => 'perawat@idle.local',
        'username' => 'perawat.idle',
        'pin_hash' => Hash::make('849201'),
        'totp_secret_encrypted' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
        'totp_confirmed_at' => now(),
        'is_active' => true,
    ]));

    $expiredTimestamp = now()->subMinutes((int) config('his.auth.idle_timeout_minutes', 20) + 5)->timestamp;

    $this->actingAs($user)
        ->withSession([EnforceIdleTimeout::SESSION_LAST_ACTIVITY_KEY => $expiredTimestamp])
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertRedirect(route('auth.login'));

    $this->assertGuest();
});
