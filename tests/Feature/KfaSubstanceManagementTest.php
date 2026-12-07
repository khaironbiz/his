<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TerminologyConcept;
use App\Modules\Master\Services\KfaSubstanceService;
use Database\Seeders\CodeSystemSeeder;

it('manages global KFA BZA active substances in master.terminology_concepts with CRUD, search, duplicate guard, and role enforcement', function (): void {
    (new CodeSystemSeeder)->run();

    $tenantA = Tenant::query()->create(['code' => 'RS-BZA-A', 'name' => 'RS BZA A', 'subdomain' => 'bzaa', 'is_active' => true]);
    $tenantB = Tenant::query()->create(['code' => 'RS-BZA-B', 'name' => 'RS BZA B', 'subdomain' => 'bzab', 'is_active' => true]);

    $gfUserA = setupClinicalActor($tenantA, 'gudang_farmasi', 'gf.bza.a');
    $apotekerB = setupClinicalActor($tenantB, 'apoteker', 'apt.bza.b');
    $kasirA = setupClinicalActor($tenantA, 'kasir', 'kasir.bza.a');

    // Unauthorized role gets 403
    $this->actingAs($kasirA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('master.kfa_substances.index'))
        ->assertForbidden();

    // Gudang Farmasi sees seeded BZA substances
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('master.kfa_substances.index'))
        ->assertOk()
        ->assertSee('91000049')
        ->assertSee('Paracetamol');

    // Create new global KFA BZA substance
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('master.kfa_substances.store'), [
            'code' => '91009991',
            'display' => 'Azithromycin Dihydrate',
            'substance_code' => 'MACROLIDE',
            'atc_code' => 'J01FA10',
            'default_uom' => 'mg',
            'definition' => 'Antibiotik makrolida',
        ])
        ->assertRedirect(route('master.kfa_substances.index'));

    // Duplicate KFA code rejected
    $this->actingAs($gfUserA)->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('master.kfa_substances.store'), [
            'code' => '91009991',
            'display' => 'Duplicate Entry',
        ])
        ->assertSessionHasErrors('code');

    $concept = TerminologyConcept::query()
        ->where('code', '91009991')
        ->where('parent_code', KfaSubstanceService::PARENT_CODE_BZA)
        ->firstOrFail();

    // Search API requires minimum 3 characters
    $this->actingAs($apotekerB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->getJson(route('master.kfa_substances.search', ['q' => 'Az']))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.min_length', 3);

    // Global master: visible to Apoteker on Tenant B as well when >= 3 chars
    $this->actingAs($apotekerB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->getJson(route('master.kfa_substances.search', ['q' => 'Azi']))
        ->assertOk()
        ->assertJsonPath('data.0.code', '91009991')
        ->assertJsonPath('data.0.substance_code', 'MACROLIDE');

    // Update & toggle status
    $this->actingAs($apotekerB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->put(route('master.kfa_substances.update', $concept), [
            'code' => '91009991',
            'display' => 'Azithromycin Monohydrate',
            'substance_code' => 'MACROLIDE',
            'atc_code' => 'J01FA10',
            'default_uom' => 'mg',
        ])
        ->assertRedirect(route('master.kfa_substances.index'));

    expect($concept->fresh()->display)->toBe('Azithromycin Monohydrate');

    $this->actingAs($apotekerB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->patch(route('master.kfa_substances.toggle', $concept))
        ->assertRedirect(route('master.kfa_substances.index'));

    expect($concept->fresh()->is_active)->toBeFalse();

    // Inactive substance is excluded from active search endpoint
    $this->actingAs($apotekerB)->withHeader('X-Tenant-Code', $tenantB->code)
        ->getJson(route('master.kfa_substances.search', ['q' => 'Azithromycin']))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
