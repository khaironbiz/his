<?php

declare(strict_types=1);

use App\Modules\IAM\Models\User;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

function createSweetAlertTestTenant(string $code = 'RS-SWAL'): Tenant
{
    return Tenant::query()->create([
        'code' => $code,
        'name' => 'RS '.$code,
        'subdomain' => strtolower($code),
        'is_active' => true,
    ]);
}

it('does not render sweetalert payload when no flash messages or errors exist', function (): void {
    $tenant = createSweetAlertTestTenant('RS-SWAL-EMPTY');

    $this->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/login')
        ->assertOk()
        ->assertDontSee('id="his-flash-notifications"', false);
});

it('renders success sweetalert payload on login page when status flash is present', function (): void {
    $tenant = createSweetAlertTestTenant('RS-SWAL-OK');

    $response = $this->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession(['status' => 'Data pasien berhasil disimpan.'])
        ->get('/login')
        ->assertOk()
        ->assertSee('id="his-flash-notifications"', false);

    preg_match('/<script type="application\/json" id="his-flash-notifications">(.*?)<\/script>/s', $response->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    $payload = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    expect($payload)->toHaveCount(1)
        ->and($payload[0]['icon'])->toBe('success')
        ->and($payload[0]['title'])->toBe('Berhasil')
        ->and($payload[0]['text'])->toBe('Data pasien berhasil disimpan.');
});

it('renders error sweetalert payload when flash error and validation errors exist', function (): void {
    $tenant = createSweetAlertTestTenant('RS-SWAL-ERR');

    $errors = new ViewErrorBag;
    $errors->put('default', new MessageBag([
        'username' => ['Username wajib diisi.'],
        'pin' => ['PIN minimal 6 digit.'],
    ]));

    $response = $this->withHeader('X-Tenant-Code', $tenant->code)
        ->withSession([
            'error' => 'Gagal memproses autentikasi.',
            'errors' => $errors,
        ])
        ->get('/login')
        ->assertOk()
        ->assertSee('id="his-flash-notifications"', false);

    preg_match('/<script type="application\/json" id="his-flash-notifications">(.*?)<\/script>/s', $response->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    $payload = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    expect($payload)->toHaveCount(2)
        ->and($payload[0]['icon'])->toBe('error')
        ->and($payload[0]['text'])->toBe('Gagal memproses autentikasi.')
        ->and($payload[1]['icon'])->toBe('error')
        ->and($payload[1]['items'])->toBe(['Username wajib diisi.', 'PIN minimal 6 digit.']);
});

it('renders sweetalert payload on main app layout for authenticated workspace users', function (): void {
    $tenant = createSweetAlertTestTenant('RS-SWAL-APP');

    $user = TenantContext::run($tenant->id, function (): User {
        return User::query()->create([
            'name' => 'Admin RS',
            'email' => 'admin.swal@hospital.local',
            'username' => 'admin.swal',
            'pin_hash' => Hash::make('739152'),
            'totp_confirmed_at' => now(),
            'is_active' => true,
        ]);
    });

    $response = $this->withHeader('X-Tenant-Code', $tenant->code)
        ->actingAs($user)
        ->withSession([
            'status' => 'Perubahan berhasil disimpan.',
            'warning' => 'Stok mendekati batas minimum.',
        ])
        ->get(route('workspace.home'))
        ->assertOk()
        ->assertSee('id="his-flash-notifications"', false);

    preg_match('/<script type="application\/json" id="his-flash-notifications">(.*?)<\/script>/s', $response->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    $payload = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    expect($payload)->toHaveCount(2)
        ->and($payload[0]['icon'])->toBe('success')
        ->and($payload[0]['text'])->toBe('Perubahan berhasil disimpan.')
        ->and($payload[1]['icon'])->toBe('warning')
        ->and($payload[1]['text'])->toBe('Stok mendekati batas minimum.');
});
