<?php

declare(strict_types=1);

use App\Modules\Master\Models\Tenant;

it('renders workspace layout with tenant info, anti-FOUC theme script, and theme toggle', function (): void {
    Tenant::query()->create([
        'code' => 'RS-DEMO',
        'name' => 'RS Umum Nusantara (Demo)',
        'subdomain' => 'demo',
        'settings' => [
            'ui' => [
                'default_theme' => 'light',
                'allow_user_theme_toggle' => true,
            ],
        ],
        'is_active' => true,
    ]);

    $this->withHeader('X-Tenant-Code', 'RS-DEMO')
        ->get('/')
        ->assertOk()
        ->assertSee('RS Umum Nusantara (Demo)')
        ->assertSee('data-testid="theme-toggle"', false)
        ->assertSee('localStorage.getItem(\'his_theme\')', false)
        ->assertSee('Ctrl K');
});

it('hides theme toggle when tenant config locks the theme', function (): void {
    Tenant::query()->create([
        'code' => 'RS-LOCKED',
        'name' => 'RS Tema Terkunci',
        'subdomain' => 'locked',
        'settings' => [
            'ui' => [
                'default_theme' => 'dark',
                'allow_user_theme_toggle' => false,
            ],
        ],
        'is_active' => true,
    ]);

    $this->withHeader('X-Tenant-Code', 'RS-LOCKED')
        ->get('/')
        ->assertOk()
        ->assertSee('RS Tema Terkunci')
        ->assertDontSee('data-testid="theme-toggle"', false);
});
