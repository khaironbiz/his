<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Multi-Tenant Configuration
    |--------------------------------------------------------------------------
    */
    'base_domain' => env('HIS_BASE_DOMAIN', 'localhost'),
    'default_tenant_code' => env('HIS_DEFAULT_TENANT_CODE', 'RS-DEMO'),

    /*
    |--------------------------------------------------------------------------
    | Explicit PostgreSQL Schemas (7 Business Schemas)
    |--------------------------------------------------------------------------
    | Schema `public` is reserved exclusively for Laravel system tables.
    */
    'schemas' => [
        'master',
        'clinical',
        'pharmacy',
        'billing',
        'accounting',
        'procurement',
        'audit',
    ],

    /*
    |--------------------------------------------------------------------------
    | Global UI / Theme Defaults (overridable per tenant via master.tenant_settings)
    |--------------------------------------------------------------------------
    */
    'ui' => [
        'default_theme' => env('HIS_UI_DEFAULT_THEME', 'light'), // light | dark | system
        'allow_user_theme_toggle' => (bool) env('HIS_UI_ALLOW_THEME_TOGGLE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication & Clinical Workstation Security
    |--------------------------------------------------------------------------
    */
    'auth' => [
        'pin_min_length' => 6,
        'max_failed_attempts' => 5,
        'lockout_minutes' => 15,
        'totp_window' => 1,
        'totp_replay_ttl_seconds' => 60,
        'idle_timeout_minutes' => (int) env('HIS_IDLE_TIMEOUT_MINUTES', 20),
    ],
];
