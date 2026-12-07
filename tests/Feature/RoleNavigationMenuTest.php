<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;

it('shows only admission menus to admission role and hides admin, pharmacy, and billing menus', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-NAV-1', 'name' => 'RS Nav 1', 'subdomain' => 'nav1', 'is_active' => true]);
    $admission = setupClinicalActor($tenant, 'admission', 'adm.nav');

    $this->actingAs($admission)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertOk()
        ->assertSee('Pendaftaran Pasien')
        ->assertDontSee('Staf &amp; Akun IAM', false)
        ->assertDontSee('Organisasi HL7 FHIR')
        ->assertDontSee('Antrean Resep &amp; Dispense', false)
        ->assertDontSee('Faktur &amp; Pembayaran', false);
});

it('shows only IAM and FHIR organization menus to admin role and hides admission patient registration menu', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-NAV-2', 'name' => 'RS Nav 2', 'subdomain' => 'nav2', 'is_active' => true]);
    $admin = setupClinicalActor($tenant, 'admin', 'admin.nav');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertOk()
        ->assertSee('Staf &amp; Akun IAM', false)
        ->assertSee('Role &amp; Hak Akses', false)
        ->assertSee('Master Profesi (PPA)')
        ->assertSee('Organisasi HL7 FHIR')
        ->assertDontSee('Pendaftaran Pasien')
        ->assertDontSee('Antrean Resep &amp; Dispense', false);
});

it('shows only billing menu to cashier role', function (): void {
    $tenant = Tenant::query()->create(['code' => 'RS-NAV-3', 'name' => 'RS Nav 3', 'subdomain' => 'nav3', 'is_active' => true]);
    $cashier = setupClinicalActor($tenant, 'kasir', 'kasir.nav');

    $this->actingAs($cashier)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get('/')
        ->assertOk()
        ->assertSee('Faktur &amp; Pembayaran', false)
        ->assertDontSee('Pendaftaran Pasien')
        ->assertDontSee('Organisasi HL7 FHIR')
        ->assertDontSee('Neraca &amp; Laba-Rugi', false);
});
