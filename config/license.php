<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Official License Portal (Yankep)
    |--------------------------------------------------------------------------
    | Users must register at yankep.or.id to obtain an official signed license key.
    */
    'portal_url' => env('YANKEP_LICENSE_PORTAL_URL', 'https://yankep.or.id'),
    'verify_endpoint' => env('YANKEP_LICENSE_VERIFY_URL', 'https://yankep.or.id/api/licences'),
    'issuer' => 'https://yankep.or.id',
    'verify_mode' => env('YANKEP_LICENSE_VERIFY_MODE', 'auto'), // auto | online | offline
    'online_timeout_seconds' => (int) env('YANKEP_LICENSE_TIMEOUT', 5),
    'cache_ttl_hours' => (int) env('YANKEP_LICENSE_CACHE_HOURS', 24),
    'refresh_interval_minutes' => (int) env('YANKEP_LICENSE_REFRESH_MINUTES', 60),
    'warning_days' => (int) env('YANKEP_LICENSE_WARNING_DAYS', 14),
    'require_signed_response' => (bool) env('YANKEP_LICENSE_REQUIRE_SIGNED_RESPONSE', false),
    'signed_response_max_skew_seconds' => (int) env('YANKEP_LICENSE_SIGNATURE_MAX_SKEW', 300),
    'instance_id' => env('YANKEP_INSTANCE_ID'),

    /*
    |--------------------------------------------------------------------------
    | Ed25519 Public Key (Base64-encoded 32-byte key from yankep.or.id)
    |--------------------------------------------------------------------------
    | Only the official yankep.or.id server holds the matching Private Key.
    */
    'public_key' => env('YANKEP_LICENSE_PUBLIC_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Enforcement Mode
    |--------------------------------------------------------------------------
    | Defaults to true in production; can be toggled via HIS_LICENSE_ENFORCED.
    */
    'enforced' => (bool) env('HIS_LICENSE_ENFORCED', env('APP_ENV', 'local') === 'production'),

    /*
    |--------------------------------------------------------------------------
    | License Key & Server-to-Server API Key (.env)
    |--------------------------------------------------------------------------
    | YANKEP_LICENSE_KEY : Official license key from yankep.or.id
    | YANKEP_API_KEY     : Dedicated server-to-server API key for /api/license/current-users
    */
    'env_key' => env('YANKEP_LICENSE_KEY'),
    'api_key' => env('YANKEP_API_KEY', env('YANKEP_API_SECRET')),
];
