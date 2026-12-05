<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Shared\Models\BaseGlobalModel;

/**
 * Global Hospital Tenant registry (`master.tenants`).
 *
 * Excluded from PostgreSQL Row-Level Security (extends BaseGlobalModel).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $subdomain
 * @property string $db_status
 * @property string $timezone
 * @property string|null $satusehat_org_id
 * @property string|null $bpjs_ppk_code
 * @property array<string, mixed>|null $settings
 * @property bool $is_active
 */
class Tenant extends BaseGlobalModel
{
    protected $table = 'master.tenants';

    protected $fillable = [
        'code',
        'name',
        'subdomain',
        'db_status',
        'timezone',
        'satusehat_org_id',
        'bpjs_ppk_code',
        'settings',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Retrieve UI default theme for this tenant, falling back to global config.
     */
    public function defaultTheme(): string
    {
        return (string) data_get($this->settings, 'ui.default_theme', config('his.ui.default_theme', 'light'));
    }

    /**
     * Determine whether users in this tenant may toggle Light/Dark mode in the topbar.
     */
    public function allowsUserThemeToggle(): bool
    {
        return (bool) data_get(
            $this->settings,
            'ui.allow_user_theme_toggle',
            config('his.ui.allow_user_theme_toggle', true),
        );
    }
}
