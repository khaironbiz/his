<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Shared\Models\BaseTenantModel;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anonymous test model verifying BaseTenantModel + BelongsToTenant isolation.
 */
final class DummyTenantRecord extends BaseTenantModel
{
    protected $table = 'clinical.dummy_records';

    protected $fillable = ['label'];
}

beforeEach(function (): void {
    Schema::create(SchemaTable::name('clinical.dummy_records'), function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->uuid('tenant_id')->index();
        $table->string('label');
        $table->timestamps();
    });
});

afterEach(function (): void {
    TenantContext::clear();
    Schema::dropIfExists(SchemaTable::name('clinical.dummy_records'));
});

it('auto-fills tenant_id and strictly isolates records between Tenant A and Tenant B', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-A',
        'name' => 'RS Tenant A',
        'subdomain' => 'rs-a',
        'is_active' => true,
    ]);

    $tenantB = Tenant::query()->create([
        'code' => 'RS-B',
        'name' => 'RS Tenant B',
        'subdomain' => 'rs-b',
        'is_active' => true,
    ]);

    TenantContext::run($tenantA->id, function () use ($tenantA): void {
        $record = DummyTenantRecord::query()->create(['label' => 'Pasien RS A']);
        expect($record->tenant_id)->toBe($tenantA->id);
    });

    TenantContext::run($tenantB->id, function () use ($tenantB): void {
        $record = DummyTenantRecord::query()->create(['label' => 'Pasien RS B']);
        expect($record->tenant_id)->toBe($tenantB->id);
    });

    // Tenant A can only see Tenant A's record
    TenantContext::run($tenantA->id, function (): void {
        $labels = DummyTenantRecord::query()->pluck('label')->all();
        expect($labels)->toBe(['Pasien RS A']);
    });

    // Tenant B can only see Tenant B's record
    TenantContext::run($tenantB->id, function (): void {
        $labels = DummyTenantRecord::query()->pluck('label')->all();
        expect($labels)->toBe(['Pasien RS B']);
    });

    // Without tenant context, query fails closed (returns 0 records)
    expect(DummyTenantRecord::query()->count())->toBe(0);
});

it('throws exception when creating tenant-scoped model without active tenant context', function (): void {
    expect(fn () => DummyTenantRecord::query()->create(['label' => 'Orphan Record']))
        ->toThrow(RuntimeException::class);
});
