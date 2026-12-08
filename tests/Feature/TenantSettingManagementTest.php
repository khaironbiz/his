<?php

declare(strict_types=1);

use App\Modules\IAM\Models\Role;
use App\Modules\IAM\Models\User;
use App\Modules\IAM\Services\PinPolicyService;
use App\Modules\Master\Contracts\TenantSettingsInterface;
use App\Modules\Master\Domain\DTOs\UpdateTenantSettingGroupDto;
use App\Modules\Master\Domain\Enums\TenantSettingGroup;
use App\Modules\Master\Domain\Events\TenantSettingsUpdated;
use App\Modules\Master\Models\Tenant;
use App\Modules\Master\Models\TenantSetting;
use App\Modules\Master\Services\TenantSettingService;
use App\Shared\Services\LicenseService;
use App\Shared\Support\RoleNavigationBuilder;
use App\Shared\Support\SchemaTable;
use App\Shared\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function createSettingTestUser(Tenant $tenant, string $roleCode, string $username): User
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

it('allows admin to view, update, and reset tenant settings with audit trail and provenance', function (): void {
    Event::fake([TenantSettingsUpdated::class]);

    $tenant = Tenant::query()->create([
        'code' => 'RS-SET-01',
        'name' => 'RS Pengaturan Demo',
        'subdomain' => 'set01',
        'is_active' => true,
    ]);
    $admin = createSettingTestUser($tenant, 'admin', 'admin.set01');

    // 1. Index renders hospital group by default
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.settings.index'))
        ->assertOk()
        ->assertSee('Pengaturan Operasional & Integrasi RS')
        ->assertSee('hospital.display_name');

    // 2. Update security group (requires provenance)
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'security']), [
            'values' => [
                'security_idle_timeout_minutes' => 10,
                'security_max_failed_attempts' => 3,
                'security_lockout_minutes' => 30,
                'security_pin_min_length' => 8,
            ],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'security']));

    Event::assertDispatched(TenantSettingsUpdated::class, function (TenantSettingsUpdated $event) use ($tenant): bool {
        return $event->tenantId === $tenant->id
            && $event->group === 'security'
            && in_array('security.idle_timeout_minutes', $event->changedKeys, true);
    });

    // Verify typed reads via Cross-Module Contract
    $settings = app(TenantSettingsInterface::class);
    TenantContext::run($tenant->id, function () use ($settings): void {
        expect($settings->getInt('security.idle_timeout_minutes'))->toBe(10)
            ->and($settings->getInt('security.max_failed_attempts'))->toBe(3)
            ->and($settings->getInt('security.lockout_minutes'))->toBe(30)
            ->and($settings->getInt('security.pin_min_length'))->toBe(8);

        // PinPolicyService now respects per-tenant pin_min_length = 8
        $pinPolicy = app(PinPolicyService::class);
        expect($pinPolicy->isStrong('246813'))->toBeFalse()
            ->and($pinPolicy->isStrong('24681357'))->toBeTrue();
    });

    // Verify audit event & provenance recorded
    $auditCount = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->where('event_type', 'master.tenant_settings.updated')
        ->count();
    expect($auditCount)->toBeGreaterThanOrEqual(1);

    $provenanceCount = DB::table(SchemaTable::name('audit.provenances'))
        ->where('tenant_id', $tenant->id)
        ->where('activity_code', 'UPDATE')
        ->count();
    expect($provenanceCount)->toBeGreaterThanOrEqual(1);

    // 3. Reset group back to defaults
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.settings.reset-group', ['group' => 'security']))
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'security']));

    TenantContext::run($tenant->id, function () use ($settings): void {
        expect($settings->getInt('security.idle_timeout_minutes'))->toBe(20)
            ->and($settings->getInt('security.pin_min_length'))->toBe(6);
    });
});

it('encrypts secret settings at rest, redacts them from HTML and audit logs, and preserves them when submitted blank', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SET-SEC',
        'name' => 'RS Secret Demo',
        'subdomain' => 'setsec',
        'is_active' => true,
    ]);
    $admin = createSettingTestUser($tenant, 'admin', 'admin.setsec');

    $rawSecret = 'SATUSEHAT-SUPER-SECRET-99887766';

    // 1. Save integration settings including secret
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'integration']), [
            'values' => [
                'integration_satusehat_enabled' => '1',
                'integration_satusehat_env' => 'production',
                'integration_satusehat_org_id' => '10000099',
                'integration_satusehat_client_id' => 'client-abc-123',
                'integration_satusehat_client_secret' => $rawSecret,
                'integration_bpjs_enabled' => '0',
                'integration_bpjs_env' => 'dev',
                'integration_bpjs_ppk_code' => '',
                'integration_bpjs_cons_id' => '',
                'integration_bpjs_secret_key' => '',
                'integration_bpjs_user_key_vclaim' => '',
                'integration_bpjs_user_key_antrol' => '',
            ],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'integration']));

    // 2. DB row must store ciphertext (NOT plaintext)
    $row = TenantContext::run($tenant->id, fn () => TenantSetting::query()
        ->where('key', 'integration.satusehat.client_secret')
        ->firstOrFail());

    expect($row->is_encrypted)->toBeTrue()
        ->and(json_encode($row->value))->not->toContain($rawSecret);

    // 3. Contract decrypts on demand
    $decrypted = TenantContext::run($tenant->id, fn () => app(TenantSettingsInterface::class)
        ->getString('integration.satusehat.client_secret'));
    expect($decrypted)->toBe($rawSecret);

    // 4. HTML response MUST NEVER leak plaintext secret
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->get(route('admin.master.settings.index', ['group' => 'integration']))
        ->assertOk()
        ->assertSee('Secret tersimpan terenkripsi')
        ->assertDontSee($rawSecret);

    // 5. Audit metadata MUST NEVER leak plaintext secret
    $auditMeta = DB::table(SchemaTable::name('audit.audit_events'))
        ->where('tenant_id', $tenant->id)
        ->where('event_type', 'master.tenant_settings.updated')
        ->orderByDesc('occurred_at')
        ->value('metadata');

    expect((string) $auditMeta)->not->toContain($rawSecret)
        ->and((string) $auditMeta)->toContain(TenantSettingService::REDACTED_PLACEHOLDER);

    // 6. Submitting blank secret preserves existing encrypted secret
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'integration']), [
            'values' => [
                'integration_satusehat_enabled' => '1',
                'integration_satusehat_env' => 'sandbox',
                'integration_satusehat_org_id' => '10000099',
                'integration_satusehat_client_id' => 'client-abc-123',
                'integration_satusehat_client_secret' => '',
                'integration_bpjs_enabled' => '0',
                'integration_bpjs_env' => 'dev',
                'integration_bpjs_ppk_code' => '',
                'integration_bpjs_cons_id' => '',
                'integration_bpjs_secret_key' => '',
                'integration_bpjs_user_key_vclaim' => '',
                'integration_bpjs_user_key_antrol' => '',
            ],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'integration']));

    $stillDecrypted = TenantContext::run($tenant->id, fn () => app(TenantSettingsInterface::class)
        ->getString('integration.satusehat.client_secret'));
    expect($stillDecrypted)->toBe($rawSecret);

    // 7. Explicit clear_secrets removes the secret
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'integration']), [
            'values' => [
                'integration_satusehat_enabled' => '0',
                'integration_satusehat_env' => 'sandbox',
                'integration_satusehat_org_id' => '10000099',
                'integration_satusehat_client_id' => 'client-abc-123',
                'integration_satusehat_client_secret' => '',
                'integration_bpjs_enabled' => '0',
                'integration_bpjs_env' => 'dev',
                'integration_bpjs_ppk_code' => '',
                'integration_bpjs_cons_id' => '',
                'integration_bpjs_secret_key' => '',
                'integration_bpjs_user_key_vclaim' => '',
                'integration_bpjs_user_key_antrol' => '',
            ],
            'clear_secrets' => ['integration.satusehat.client_secret'],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'integration']));

    $cleared = TenantContext::run($tenant->id, fn () => app(TenantSettingsInterface::class)
        ->getString('integration.satusehat.client_secret'));
    expect($cleared)->toBe('');
});

it('blocks modification or reset of system-locked keys including license.active', function (): void {
    $tenant = Tenant::query()->create([
        'code' => 'RS-SET-LOCK',
        'name' => 'RS Lock Demo',
        'subdomain' => 'setlock',
        'is_active' => true,
    ]);
    $admin = createSettingTestUser($tenant, 'admin', 'admin.setlock');

    // Seed an existing license.active row
    TenantContext::run($tenant->id, function (): void {
        TenantSetting::query()->create([
            'key' => LicenseService::SETTING_KEY,
            'group' => 'system',
            'value' => ['license_key' => 'YNKP-PROTECTED-TEST'],
            'is_encrypted' => false,
        ]);
    });

    // 1. Attempting to PUT or reset the `system` group is rejected
    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'system']), [
            'values' => ['license.active' => ['license_key' => 'TAMPERED']],
        ])
        ->assertSessionHasErrors('group');

    $this->actingAs($admin)
        ->withHeader('X-Tenant-Code', $tenant->code)
        ->post(route('admin.master.settings.reset-group', ['group' => 'system']))
        ->assertSessionHasErrors('group');

    // 2. Direct service call with injected `license.active` key throws ValidationException
    TenantContext::run($tenant->id, function () use ($admin): void {
        expect(fn () => app(TenantSettingService::class)->updateGroup(
            new UpdateTenantSettingGroupDto(
                group: TenantSettingGroup::HOSPITAL,
                values: ['license.active' => 'HACKED'],
            ),
            $admin->id,
        ))->toThrow(ValidationException::class);

        // Verify license.active remains untouched
        $licenseRow = TenantSetting::query()->where('key', LicenseService::SETTING_KEY)->firstOrFail();
        expect($licenseRow->value['license_key'])->toBe('YNKP-PROTECTED-TEST');
    });
});

it('enforces multi-tenant RLS isolation, cache isolation, RBAC, and validation guardrails', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-SET-A',
        'name' => 'RS Tenant A',
        'subdomain' => 'seta',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-SET-B',
        'name' => 'RS Tenant B',
        'subdomain' => 'setb',
        'is_active' => true,
    ]);

    $adminA = createSettingTestUser($tenantA, 'admin', 'admin.seta');
    $dokterA = createSettingTestUser($tenantA, 'dokter', 'dokter.seta');
    $adminB = createSettingTestUser($tenantB, 'admin', 'admin.setb');

    // 1. Non-admin receives 403
    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.settings.index'))
        ->assertForbidden();

    // 2. Validation guardrail rejects unsafe idle timeout (< 5 min)
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'security']), [
            'values' => [
                'security_idle_timeout_minutes' => 1,
                'security_max_failed_attempts' => 5,
                'security_lockout_minutes' => 15,
                'security_pin_min_length' => 6,
            ],
        ])
        ->assertSessionHasErrors('values.security_idle_timeout_minutes');

    // 3. Tenant A updates UI theme to dark; Tenant B must remain light (both DB & cache isolated)
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'ui']), [
            'values' => [
                'ui_default_theme' => 'dark',
                'ui_allow_user_theme_toggle' => '0',
                'ui_compact_table_density' => '1',
                'ui_date_format' => 'Y-m-d',
            ],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'ui']));

    $settings = app(TenantSettingsInterface::class);

    TenantContext::run($tenantA->id, function () use ($settings, $tenantA): void {
        expect($settings->getString('ui.default_theme'))->toBe('dark')
            ->and($tenantA->defaultTheme())->toBe('dark')
            ->and($tenantA->allowsUserThemeToggle())->toBeFalse();
    });

    TenantContext::run($tenantB->id, function () use ($settings, $tenantB): void {
        expect($settings->getString('ui.default_theme'))->toBe('light')
            ->and($tenantB->defaultTheme())->toBe('light')
            ->and($tenantB->allowsUserThemeToggle())->toBeTrue();
    });

    // Tenant B admin page does not show Tenant A overrides
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.settings.index', ['group' => 'ui']))
        ->assertOk()
        ->assertSee('Belum ada kustomisasi');
});

it('supports curated elegant color presets and custom HEX palette with tenant isolation', function (): void {
    $tenantA = Tenant::query()->create([
        'code' => 'RS-CLR-A',
        'name' => 'RS Warna A',
        'subdomain' => 'clra',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-CLR-B',
        'name' => 'RS Warna B',
        'subdomain' => 'clrb',
        'is_active' => true,
    ]);

    $adminA = createSettingTestUser($tenantA, 'admin', 'admin.clra');
    $adminB = createSettingTestUser($tenantB, 'admin', 'admin.clrb');

    // 1. Admin A selects curated preset "teal_sanctuary" + Light Mode canvas, dark sidebar, & warm card
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'ui']), [
            'values' => [
                'ui_color_preset' => 'teal_sanctuary',
                'ui_custom_primary_color' => '#0D9488',
                'ui_custom_accent_color' => '#14B8A6',
                'ui_light_bg_preset' => 'warm_alabaster',
                'ui_custom_light_bg_color' => '#FAF8F5',
                'ui_sidebar_bg_preset' => 'deep_navy',
                'ui_custom_sidebar_bg_color' => '#0F172A',
                'ui_card_bg_preset' => 'warm_ivory',
                'ui_custom_card_bg_color' => '#FFFDF9',
                'ui_default_theme' => 'light',
                'ui_allow_user_theme_toggle' => '1',
                'ui_compact_table_density' => '0',
                'ui_date_format' => 'd/m/Y',
            ],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'ui']));

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.settings.index', ['group' => 'ui']))
        ->assertOk()
        ->assertSee('data-theme-preset="teal_sanctuary"', false)
        ->assertSee('data-light-bg-preset="warm_alabaster"', false)
        ->assertSee('data-sidebar-bg-preset="deep_navy"', false)
        ->assertSee('data-card-bg-preset="warm_ivory"', false)
        ->assertSee('data-sidebar-tone="dark"', false)
        ->assertSee('--color-sky-600: #0D9488;', false)
        ->assertSee('--his-light-bg: #FAF8F5;', false)
        ->assertSee('--his-sidebar-bg: #0F172A;', false)
        ->assertSee('--his-card-bg: #FFFDF9;', false);

    // 2. Admin A switches to custom HEX palette, custom background, custom dark sidebar, & custom card
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'ui']), [
            'values' => [
                'ui_color_preset' => 'custom',
                'ui_custom_primary_color' => '#1e40af',
                'ui_custom_accent_color' => '#38bdf8',
                'ui_light_bg_preset' => 'custom',
                'ui_custom_light_bg_color' => '#eef6ff',
                'ui_sidebar_bg_preset' => 'custom',
                'ui_custom_sidebar_bg_color' => '#1e1b4b',
                'ui_card_bg_preset' => 'custom',
                'ui_custom_card_bg_color' => '#fcfdff',
                'ui_default_theme' => 'light',
                'ui_allow_user_theme_toggle' => '1',
                'ui_compact_table_density' => '0',
                'ui_date_format' => 'd/m/Y',
            ],
        ])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'ui']));

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.settings.index', ['group' => 'ui']))
        ->assertOk()
        ->assertSee('data-theme-preset="custom"', false)
        ->assertSee('data-light-bg-preset="custom"', false)
        ->assertSee('data-sidebar-bg-preset="custom"', false)
        ->assertSee('data-card-bg-preset="custom"', false)
        ->assertSee('data-sidebar-tone="dark"', false)
        ->assertSee('--color-sky-600: #1E40AF;', false)
        ->assertSee('--color-cyan-600: #38BDF8;', false)
        ->assertSee('--his-light-bg: #EEF6FF;', false)
        ->assertSee('--his-sidebar-bg: #1E1B4B;', false)
        ->assertSee('--his-card-bg: #FCFDFF;', false);

    // 3. Invalid HEX or unknown preset is rejected by validation
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->put(route('admin.master.settings.update-group', ['group' => 'ui']), [
            'values' => [
                'ui_color_preset' => 'unknown_theme',
                'ui_custom_primary_color' => 'not-a-hex',
                'ui_custom_accent_color' => '#ZZZZZZ',
                'ui_light_bg_preset' => 'invalid_bg',
                'ui_custom_light_bg_color' => '123456',
                'ui_sidebar_bg_preset' => 'bad_sidebar',
                'ui_custom_sidebar_bg_color' => '#123',
                'ui_card_bg_preset' => 'bad_card',
                'ui_custom_card_bg_color' => 'white',
                'ui_default_theme' => 'light',
                'ui_allow_user_theme_toggle' => '1',
                'ui_compact_table_density' => '0',
                'ui_date_format' => 'd/m/Y',
            ],
        ])
        ->assertSessionHasErrors([
            'values.ui_color_preset',
            'values.ui_custom_primary_color',
            'values.ui_custom_accent_color',
            'values.ui_light_bg_preset',
            'values.ui_custom_light_bg_color',
            'values.ui_sidebar_bg_preset',
            'values.ui_custom_sidebar_bg_color',
            'values.ui_card_bg_preset',
            'values.ui_custom_card_bg_color',
        ]);

    // 4. Tenant B remains completely isolated on defaults
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.settings.index', ['group' => 'ui']))
        ->assertOk()
        ->assertSee('data-theme-preset="neo_medical"', false)
        ->assertSee('data-light-bg-preset="clinical_slate"', false)
        ->assertSee('data-sidebar-bg-preset="pure_white"', false)
        ->assertSee('data-card-bg-preset="pure_white"', false)
        ->assertSee('data-sidebar-tone="light"', false)
        ->assertDontSee('--color-sky-600: #1E40AF;', false)
        ->assertDontSee('--his-light-bg: #EEF6FF;', false)
        ->assertDontSee('--his-sidebar-bg: #1E1B4B;', false)
        ->assertDontSee('--his-card-bg: #FCFDFF;', false);

    // 5. Resetting UI group restores all defaults for Tenant A
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.settings.reset-group', ['group' => 'ui']))
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'ui']));

    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.settings.index', ['group' => 'ui']))
        ->assertOk()
        ->assertSee('data-theme-preset="neo_medical"', false)
        ->assertSee('data-light-bg-preset="clinical_slate"', false)
        ->assertSee('data-sidebar-bg-preset="pure_white"', false)
        ->assertSee('data-card-bg-preset="pure_white"', false)
        ->assertSee('data-sidebar-tone="light"', false)
        ->assertDontSee('--color-sky-600: #1E40AF;', false)
        ->assertDontSee('--his-light-bg: #EEF6FF;', false)
        ->assertDontSee('--his-sidebar-bg: #1E1B4B;', false)
        ->assertDontSee('--his-card-bg: #FCFDFF;', false);
});

it('integrates yankep.or.id license activation inside admin.master.settings with RBAC and tenant isolation', function (): void {
    $keypair = sodium_crypto_sign_keypair();
    $publicKey = sodium_crypto_sign_publickey($keypair);
    $secretKey = sodium_crypto_sign_secretkey($keypair);

    config()->set('license.public_key', base64_encode($publicKey));
    config()->set('license.verify_mode', 'offline');

    $tenantA = Tenant::query()->create([
        'code' => 'RS-LIC-SET-A',
        'name' => 'RS Lisensi Settings A',
        'subdomain' => 'licseta',
        'is_active' => true,
    ]);
    $tenantB = Tenant::query()->create([
        'code' => 'RS-LIC-SET-B',
        'name' => 'RS Lisensi Settings B',
        'subdomain' => 'licsetb',
        'is_active' => true,
    ]);

    $adminA = createSettingTestUser($tenantA, 'admin', 'admin.licseta');
    $dokterA = createSettingTestUser($tenantA, 'dokter', 'dokter.licseta');
    $adminB = createSettingTestUser($tenantB, 'admin', 'admin.licsetb');

    // 1. System tab renders integrated license activation form & portal info
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->get(route('admin.master.settings.index', ['group' => 'system']))
        ->assertOk()
        ->assertSee(route('admin.master.settings.license.activate'), false)
        ->assertSee('https://yankep.or.id');

    // 2. Admin sidebar no longer renders a separate standalone license item
    $adminMenuLabels = collect(RoleNavigationBuilder::forUser($adminA, 'admin'))
        ->flatMap(static fn (array $group): array => $group['items'])
        ->pluck('label')
        ->all();
    expect($adminMenuLabels)
        ->toContain('Pengaturan RS')
        ->not->toContain('Lisensi (yankep.or.id)');

    $validKeyA = LicenseService::signPayload([
        'license_id' => 'lic-set-a-001',
        'issuer' => 'https://yankep.or.id',
        'tenant_code' => $tenantA->code,
        'edition' => 'enterprise',
        'max_users' => 25,
        'expires_at' => now()->addYear()->toIso8601String(),
    ], $secretKey);

    // 3. Non-admin receives 403 on license activation under settings
    $this->actingAs($dokterA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.settings.license.activate'), ['license_key' => $validKeyA])
        ->assertForbidden();

    // 4. Admin A activates license directly from admin.master.settings
    $this->actingAs($adminA)
        ->withHeader('X-Tenant-Code', $tenantA->code)
        ->post(route('admin.master.settings.license.activate'), ['license_key' => $validKeyA])
        ->assertRedirect(route('admin.master.settings.index', ['group' => 'system']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $cachedA = Cache::get("his:license:state:{$tenantA->id}");
    expect($cachedA)->toBeArray()
        ->and($cachedA['valid'])->toBeTrue()
        ->and($cachedA['max_users'])->toBe(25);

    // 5. Tenant B remains isolated and unactivated
    $this->actingAs($adminB)
        ->withHeader('X-Tenant-Code', $tenantB->code)
        ->get(route('admin.master.settings.index', ['group' => 'system']))
        ->assertOk()
        ->assertSee('REQUIRED')
        ->assertDontSee('lic-set-a-001');
});
