<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\PayerType;
use App\Modules\Master\Models\Payer;
use App\Modules\Master\Models\PayerPlan;
use App\Modules\Master\Models\Tenant;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Str;

function createPayerTestUser(Tenant $tenant, string $roleCode, string $username): User
{
    return TenantContext::run($tenant->id, function () use ($tenant, $roleCode, $username): User {
        $role = Role::query()->firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);
        $user = User::query()->create([
            'username' => $username,
            'name' => ucfirst($username),
            'email' => $username.'@example.test',
            'pin_hash' => bcrypt('123456'),
            'is_active' => true,
        ]);

        $user->roles()->attach($role->id, [
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
        ]);

        return $user->load('roles');
    });
}

it('allows admin to manage payers and payer plans with coverage rules and duplicate guards', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PAY-01',
        'name' => 'RS Payplan Demo',
        'subdomain' => 'pay01',
        'is_active' => true,
    ]);
    $admin = createPayerTestUser($tenant, 'admin', 'admin.pay01');

    // 1. Tambah Penjamin BPJS
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.payers.store'), [
            'code' => 'bpjs',
            'name' => 'BPJS Kesehatan',
            'type' => PayerType::BPJS->value,
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.payers.index'));

    $payer = TenantContext::run($tenant->id, fn () => Payer::query()->where('code', 'BPJS')->firstOrFail());
    expect($payer->name)->toBe('BPJS Kesehatan')
        ->and($payer->type)->toBe(PayerType::BPJS)
        ->and($payer->is_active)->toBeTrue();

    // 2. Kode penjamin duplikat dalam tenant yang sama ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.payers.store'), [
            'code' => 'BPJS',
            'name' => 'BPJS Duplikat',
            'type' => PayerType::BPJS->value,
        ])
        ->assertSessionHasErrors('code');

    // 3. Edit Penjamin
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.payers.update', $payer), [
            'code' => 'BPJS-KES',
            'name' => 'BPJS Kesehatan Nasional',
            'type' => PayerType::BPJS->value,
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.payers.index'));

    $payer = TenantContext::run($tenant->id, fn () => Payer::query()->findOrFail($payer->id));
    expect($payer->code)->toBe('BPJS-KES')
        ->and($payer->name)->toBe('BPJS Kesehatan Nasional');

    // 4. Tambah Payplan dengan coverage_rules JSONB
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.payers.plans.store', $payer), [
            'class_name' => 'Kelas 1',
            'coverage_percent' => '100',
            'copay_amount' => '0',
            'plafon_amount' => '15000000',
            'requires_sep' => '1',
            'requires_referral' => '1',
            'notes' => 'Sesuai tarif INA-CBG',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.payers.index'));

    $plan = TenantContext::run($tenant->id, fn () => PayerPlan::query()->where('payer_id', $payer->id)->firstOrFail());
    expect($plan->class_name)->toBe('Kelas 1')
        ->and($plan->coverage_rules)->toMatchArray([
            'coverage_percent' => 100.0,
            'copay_amount' => 0.0,
            'plafon_amount' => 15000000.0,
            'requires_sep' => true,
            'requires_referral' => true,
            'notes' => 'Sesuai tarif INA-CBG',
        ])
        ->and($plan->is_active)->toBeTrue();

    // 5. Nama kelas payplan duplikat pada penjamin yang sama ditolak
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.payers.plans.store', $payer), [
            'class_name' => 'Kelas 1',
            'coverage_percent' => '80',
        ])
        ->assertSessionHasErrors('class_name');

    // 6. Update & Toggle Payplan
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.payer_plans.update', $plan), [
            'class_name' => 'Kelas 1 VIP',
            'coverage_percent' => '90',
            'copay_amount' => '250000',
            'requires_sep' => '1',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.master.payers.index'));

    $plan = TenantContext::run($tenant->id, fn () => PayerPlan::query()->findOrFail($plan->id));
    expect($plan->class_name)->toBe('Kelas 1 VIP')
        ->and($plan->coverage_rules['coverage_percent'])->toBe(90)
        ->and($plan->coverage_rules['copay_amount'])->toBe(250000);

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.payer_plans.toggle', $plan))
        ->assertRedirect(route('admin.master.payers.index'));

    $plan = TenantContext::run($tenant->id, fn () => PayerPlan::query()->findOrFail($plan->id));
    expect($plan->is_active)->toBeFalse();

    // 7. Toggle Payer & cek tampilan index + filter
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->patch(route('admin.master.payers.toggle', $payer))
        ->assertRedirect(route('admin.master.payers.index'));

    $payer = TenantContext::run($tenant->id, fn () => Payer::query()->findOrFail($payer->id));
    expect($payer->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.payers.index', ['type' => 'bpjs', 'q' => 'Kelas 1']))
        ->assertOk()
        ->assertSee('BPJS-KES')
        ->assertSee('Kelas 1 VIP');
});

it('forbids non-admin roles from accessing payer and payplan management', function (string $roleCode): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-PAY-RBAC-'.strtoupper($roleCode),
        'name' => 'RS RBAC '.$roleCode,
        'subdomain' => 'payrbac'.$roleCode,
        'is_active' => true,
    ]);
    $user = createPayerTestUser($tenant, $roleCode, 'user.'.$roleCode);

    $this->actingAs($user)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.payers.index'))
        ->assertForbidden();
})->with(['dokter', 'perawat', 'admission', 'apoteker', 'kasir']);

it('enforces multi-tenant isolation for payers and payer plans', function (): void {
    $tenantA = Tenant::query()->create(['code' => 'RS-PAY-A', 'name' => 'RS Pay A', 'subdomain' => 'paya', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-PAY-B', 'name' => 'RS Pay B', 'subdomain' => 'payb', 'is_active' => true]);

    $adminA = createPayerTestUser($tenantA, 'admin', 'admin.paya');
    $adminB = createPayerTestUser($tenantB, 'admin', 'admin.payb');

    // Admin A buat payer + plan di Tenant A
    $payerA = TenantContext::run($tenantA->id, fn () => Payer::query()->create([
        'code' => 'PRU-01',
        'name' => 'Prudential Tenant A',
        'type' => PayerType::INSURANCE,
        'is_active' => true,
    ]));

    $planA = TenantContext::run($tenantA->id, fn () => PayerPlan::query()->create([
        'payer_id' => $payerA->id,
        'class_name' => 'Gold Plan A',
        'coverage_rules' => ['coverage_percent' => 80],
        'is_active' => true,
    ]));

    // Tenant B boleh membuat payer dengan kode sama ('PRU-01') tanpa bentrok
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->post(route('admin.master.payers.store'), [
            'code' => 'PRU-01',
            'name' => 'Prudential Tenant B',
            'type' => PayerType::INSURANCE->value,
        ])
        ->assertRedirect(route('admin.master.payers.index'));

    // Tenant B tidak melihat data Tenant A di index
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.payers.index'))
        ->assertOk()
        ->assertSee('Prudential Tenant B')
        ->assertDontSee('Prudential Tenant A')
        ->assertDontSee('Gold Plan A');

    // Tenant B tidak bisa mengubah atau toggle Payer / PayerPlan milik Tenant A (404)
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->put(route('admin.master.payers.update', $payerA), [
            'code' => 'HACKED',
            'name' => 'Hacked',
            'type' => PayerType::INSURANCE->value,
        ])
        ->assertNotFound();

    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->patch(route('admin.master.payer_plans.toggle', $planA))
        ->assertNotFound();
});
