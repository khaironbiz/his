<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Shared\Middleware\SetTenantContext;
use App\Shared\Support\TenantContext;
use Illuminate\Http\Request;

it('sets tenant context during request and always clears it after completion', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-ALPHA',
        'name' => 'RS Alpha',
        'subdomain' => 'alpha',
        'is_active' => true,
    ]);

    $request = Request::create('/test-endpoint', 'GET', [], [], [], [
        'HTTP_X_TENANT_CODE' => 'RS-ALPHA',
    ]);

    $observedTenantId = null;

    $middleware = new SetTenantContext;
    $response = $middleware->handle($request, function () use (&$observedTenantId) {
        $observedTenantId = TenantContext::id();

        return response('ok', 200);
    });

    expect($response->getStatusCode())->toBe(200)
        ->and($observedTenantId)->toBe($tenant->id)
        ->and(TenantContext::id())->toBeNull()
        ->and(TenantContext::tenant())->toBeNull();
});

it('clears tenant context in finally block even when an exception is thrown', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-BETA',
        'name' => 'RS Beta',
        'subdomain' => 'beta',
        'is_active' => true,
    ]);

    $request = Request::create('/explode', 'GET', [], [], [], [
        'HTTP_X_TENANT_CODE' => 'RS-BETA',
    ]);

    $middleware = new SetTenantContext;

    expect(function () use ($middleware, $request, $tenant): void {
        $middleware->handle($request, function () use ($tenant): never {
            expect(TenantContext::id())->toBe($tenant->id);

            throw new RuntimeException('Simulated controller failure');
        });
    })->toThrow(RuntimeException::class, 'Simulated controller failure');

    expect(TenantContext::id())->toBeNull()
        ->and(TenantContext::tenant())->toBeNull();
});

it('returns 404 when tenant is inactive or missing', function (): void {
    Tenant::query()->create([
        'code' => 'RS-OFF',
        'name' => 'RS Inactive',
        'subdomain' => 'inactive',
        'is_active' => false,
    ]);

    $this->withHeader('X-Tenant-Code', 'RS-OFF')
        ->get('/')
        ->assertNotFound();
});
