<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\Master\Contracts\TenantSettingsInterface;
use App\Modules\Master\Support\UiColorPalette;
use App\Shared\Models\BaseGlobalModel;
use App\Shared\Support\TenantContext;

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
     * Retrieve UI default theme for this tenant, preferring `master.tenant_settings`
     * with fallback to legacy `master.tenants.settings` and global config.
     */
    public function defaultTheme(): string
    {
        $fallback = (string) data_get($this->settings, 'ui.default_theme', config('his.ui.default_theme', 'light'));

        if ($this->exists && $this->id !== null && TenantContext::id() === $this->id && app()->bound(TenantSettingsInterface::class)) {
            return app(TenantSettingsInterface::class)->getString('ui.default_theme', $fallback, $this->id);
        }

        return $fallback;
    }

    /**
     * Determine whether users in this tenant may toggle Light/Dark mode in the topbar.
     */
    public function allowsUserThemeToggle(): bool
    {
        $fallback = (bool) data_get(
            $this->settings,
            'ui.allow_user_theme_toggle',
            config('his.ui.allow_user_theme_toggle', true),
        );

        if ($this->exists && $this->id !== null && TenantContext::id() === $this->id && app()->bound(TenantSettingsInterface::class)) {
            return app(TenantSettingsInterface::class)->getBool('ui.allow_user_theme_toggle', $fallback, $this->id);
        }

        return $fallback;
    }

    /**
     * Resolve active UI color palette configuration for this tenant.
     *
     * @return array{
     *     preset: string,
     *     custom_primary: string,
     *     custom_accent: string,
     *     light_bg_preset: string,
     *     custom_light_bg: string,
     *     sidebar_bg_preset: string,
     *     custom_sidebar_bg: string,
     *     sidebar_tone: string,
     *     card_bg_preset: string,
     *     custom_card_bg: string,
     * }
     */
    public function uiColorConfig(): array
    {
        $preset = UiColorPalette::DEFAULT_PRESET;
        $customPrimary = UiColorPalette::DEFAULT_PRIMARY_HEX;
        $customAccent = UiColorPalette::DEFAULT_ACCENT_HEX;
        $lightBgPreset = UiColorPalette::DEFAULT_LIGHT_BG_PRESET;
        $customLightBg = UiColorPalette::DEFAULT_LIGHT_BG_HEX;
        $sidebarBgPreset = UiColorPalette::DEFAULT_SIDEBAR_BG_PRESET;
        $customSidebarBg = UiColorPalette::DEFAULT_SIDEBAR_BG_HEX;
        $cardBgPreset = UiColorPalette::DEFAULT_CARD_BG_PRESET;
        $customCardBg = UiColorPalette::DEFAULT_CARD_BG_HEX;

        if ($this->exists && $this->id !== null && TenantContext::id() === $this->id && app()->bound(TenantSettingsInterface::class)) {
            $settings = app(TenantSettingsInterface::class);
            $preset = $settings->getString('ui.color_preset', UiColorPalette::DEFAULT_PRESET, $this->id);
            $customPrimary = UiColorPalette::normalizeHex(
                $settings->getString('ui.custom_primary_color', UiColorPalette::DEFAULT_PRIMARY_HEX, $this->id),
                UiColorPalette::DEFAULT_PRIMARY_HEX,
            );
            $customAccent = UiColorPalette::normalizeHex(
                $settings->getString('ui.custom_accent_color', UiColorPalette::DEFAULT_ACCENT_HEX, $this->id),
                UiColorPalette::DEFAULT_ACCENT_HEX,
            );
            $lightBgPreset = $settings->getString('ui.light_bg_preset', UiColorPalette::DEFAULT_LIGHT_BG_PRESET, $this->id);
            $customLightBg = UiColorPalette::normalizeHex(
                $settings->getString('ui.custom_light_bg_color', UiColorPalette::DEFAULT_LIGHT_BG_HEX, $this->id),
                UiColorPalette::DEFAULT_LIGHT_BG_HEX,
            );
            $sidebarBgPreset = $settings->getString('ui.sidebar_bg_preset', UiColorPalette::DEFAULT_SIDEBAR_BG_PRESET, $this->id);
            $customSidebarBg = UiColorPalette::normalizeHex(
                $settings->getString('ui.custom_sidebar_bg_color', UiColorPalette::DEFAULT_SIDEBAR_BG_HEX, $this->id),
                UiColorPalette::DEFAULT_SIDEBAR_BG_HEX,
            );
            $cardBgPreset = $settings->getString('ui.card_bg_preset', UiColorPalette::DEFAULT_CARD_BG_PRESET, $this->id);
            $customCardBg = UiColorPalette::normalizeHex(
                $settings->getString('ui.custom_card_bg_color', UiColorPalette::DEFAULT_CARD_BG_HEX, $this->id),
                UiColorPalette::DEFAULT_CARD_BG_HEX,
            );
        }

        $effectiveSidebarHex = UiColorPalette::resolveSidebarBgHex($sidebarBgPreset, $customSidebarBg) ?? UiColorPalette::DEFAULT_SIDEBAR_BG_HEX;

        return [
            'preset' => $preset,
            'custom_primary' => $customPrimary,
            'custom_accent' => $customAccent,
            'light_bg_preset' => $lightBgPreset,
            'custom_light_bg' => $customLightBg,
            'sidebar_bg_preset' => $sidebarBgPreset,
            'custom_sidebar_bg' => $customSidebarBg,
            'sidebar_tone' => UiColorPalette::isDarkHex($effectiveSidebarHex) ? 'dark' : 'light',
            'card_bg_preset' => $cardBgPreset,
            'custom_card_bg' => $customCardBg,
        ];
    }

    /**
     * Build inline CSS variable overrides for the tenant's active UI color palette.
     */
    public function uiColorThemeCss(): string
    {
        $config = $this->uiColorConfig();

        return UiColorPalette::buildStyleCss(
            $config['preset'],
            $config['custom_primary'],
            $config['custom_accent'],
            $config['light_bg_preset'],
            $config['custom_light_bg'],
            $config['sidebar_bg_preset'],
            $config['custom_sidebar_bg'],
            $config['card_bg_preset'],
            $config['custom_card_bg'],
        );
    }
}
