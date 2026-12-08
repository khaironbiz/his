<?php

declare(strict_types=1);

namespace App\Modules\Master\Support;

/**
 * Curated Neo-Medical color palettes and custom HEX 11-shade scale generator.
 *
 * Overrides Tailwind CSS v4 `--color-sky-*` (Light Mode primary) and `--color-cyan-*`
 * (Dark Mode primary/accent) CSS variables while strictly preserving clinical semantic
 * colors (`rose`, `amber`, `emerald`) for patient safety.
 */
final class UiColorPalette
{
    public const DEFAULT_PRESET = 'neo_medical';

    public const CUSTOM_PRESET = 'custom';

    public const DEFAULT_PRIMARY_HEX = '#0284C7';

    public const DEFAULT_ACCENT_HEX = '#06B6D4';

    public const DEFAULT_LIGHT_BG_PRESET = 'clinical_slate';

    public const DEFAULT_LIGHT_BG_HEX = '#F8FAFC';

    public const DEFAULT_SIDEBAR_BG_PRESET = 'pure_white';

    public const DEFAULT_SIDEBAR_BG_HEX = '#FFFFFF';

    public const DEFAULT_CARD_BG_PRESET = 'pure_white';

    public const DEFAULT_CARD_BG_HEX = '#FFFFFF';

    /**
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     tagline: string,
     *     primary_hex: string,
     *     accent_hex: string,
     *     swatches: array<int, string>,
     *     sky: array<int, string>,
     *     cyan: array<int, string>,
     * }>
     */
    public static function presets(): array
    {
        return [
            'neo_medical' => [
                'key' => 'neo_medical',
                'label' => 'Neo-Medical Sky',
                'tagline' => 'Klinis modern, cerah & standar rumah sakit',
                'primary_hex' => '#0284C7',
                'accent_hex' => '#06B6D4',
                'swatches' => ['#E0F2FE', '#38BDF8', '#0284C7', '#06B6D4'],
                'sky' => [
                    50 => '#F0F9FF',
                    100 => '#E0F2FE',
                    200 => '#BAE6FD',
                    300 => '#7DD3FC',
                    400 => '#38BDF8',
                    500 => '#0EA5E9',
                    600 => '#0284C7',
                    700 => '#0369A1',
                    800 => '#075985',
                    900 => '#0C4A6E',
                    950 => '#082F49',
                ],
                'cyan' => [
                    50 => '#ECFEFF',
                    100 => '#CFFAFE',
                    200 => '#A5F3FC',
                    300 => '#67E8F9',
                    400 => '#22D3EE',
                    500 => '#06B6D4',
                    600 => '#0891B2',
                    700 => '#0E7490',
                    800 => '#155E75',
                    900 => '#164E63',
                    950 => '#083344',
                ],
            ],
            'royal_sapphire' => [
                'key' => 'royal_sapphire',
                'label' => 'Royal Sapphire',
                'tagline' => 'Biru safir eksekutif, elegan & terpercaya',
                'primary_hex' => '#2563EB',
                'accent_hex' => '#3B82F6',
                'swatches' => ['#DBEAFE', '#60A5FA', '#2563EB', '#1D4ED8'],
                'sky' => [
                    50 => '#EFF6FF',
                    100 => '#DBEAFE',
                    200 => '#BFDBFE',
                    300 => '#93C5FD',
                    400 => '#60A5FA',
                    500 => '#3B82F6',
                    600 => '#2563EB',
                    700 => '#1D4ED8',
                    800 => '#1E40AF',
                    900 => '#1E3A8A',
                    950 => '#172554',
                ],
                'cyan' => [
                    50 => '#EFF6FF',
                    100 => '#DBEAFE',
                    200 => '#BFDBFE',
                    300 => '#93C5FD',
                    400 => '#60A5FA',
                    500 => '#3B82F6',
                    600 => '#2563EB',
                    700 => '#1D4ED8',
                    800 => '#1E40AF',
                    900 => '#1E3A8A',
                    950 => '#172554',
                ],
            ],
            'teal_sanctuary' => [
                'key' => 'teal_sanctuary',
                'label' => 'Teal Sanctuary',
                'tagline' => 'Toska lembut menenangkan khas layanan kesehatan premium',
                'primary_hex' => '#0D9488',
                'accent_hex' => '#14B8A6',
                'swatches' => ['#CCFBF1', '#2DD4BF', '#0D9488', '#0F766E'],
                'sky' => [
                    50 => '#F0FDFA',
                    100 => '#CCFBF1',
                    200 => '#99F6E4',
                    300 => '#5EEAD4',
                    400 => '#2DD4BF',
                    500 => '#14B8A6',
                    600 => '#0D9488',
                    700 => '#0F766E',
                    800 => '#115E59',
                    900 => '#134E4A',
                    950 => '#042F2E',
                ],
                'cyan' => [
                    50 => '#F0FDFA',
                    100 => '#CCFBF1',
                    200 => '#99F6E4',
                    300 => '#5EEAD4',
                    400 => '#2DD4BF',
                    500 => '#14B8A6',
                    600 => '#0D9488',
                    700 => '#0F766E',
                    800 => '#115E59',
                    900 => '#134E4A',
                    950 => '#042F2E',
                ],
            ],
            'velvet_indigo' => [
                'key' => 'velvet_indigo',
                'label' => 'Velvet Indigo',
                'tagline' => 'Indigo modern bernuansa mewah & kontemporer',
                'primary_hex' => '#4F46E5',
                'accent_hex' => '#6366F1',
                'swatches' => ['#E0E7FF', '#818CF8', '#4F46E5', '#3730A3'],
                'sky' => [
                    50 => '#EEF2FF',
                    100 => '#E0E7FF',
                    200 => '#C7D2FE',
                    300 => '#A5B4FC',
                    400 => '#818CF8',
                    500 => '#6366F1',
                    600 => '#4F46E5',
                    700 => '#4338CA',
                    800 => '#3730A3',
                    900 => '#312E81',
                    950 => '#1E1B4B',
                ],
                'cyan' => [
                    50 => '#EEF2FF',
                    100 => '#E0E7FF',
                    200 => '#C7D2FE',
                    300 => '#A5B4FC',
                    400 => '#818CF8',
                    500 => '#6366F1',
                    600 => '#4F46E5',
                    700 => '#4338CA',
                    800 => '#3730A3',
                    900 => '#312E81',
                    950 => '#1E1B4B',
                ],
            ],
            'royal_amethyst' => [
                'key' => 'royal_amethyst',
                'label' => 'Royal Amethyst',
                'tagline' => 'Ungu premium berkelas dengan kontras bersih',
                'primary_hex' => '#7C3AED',
                'accent_hex' => '#8B5CF6',
                'swatches' => ['#EDE9FE', '#A78BFA', '#7C3AED', '#5B21B6'],
                'sky' => [
                    50 => '#F5F3FF',
                    100 => '#EDE9FE',
                    200 => '#DDD6FE',
                    300 => '#C4B5FD',
                    400 => '#A78BFA',
                    500 => '#8B5CF6',
                    600 => '#7C3AED',
                    700 => '#6D28D9',
                    800 => '#5B21B6',
                    900 => '#4C1D95',
                    950 => '#2E1065',
                ],
                'cyan' => [
                    50 => '#F5F3FF',
                    100 => '#EDE9FE',
                    200 => '#DDD6FE',
                    300 => '#C4B5FD',
                    400 => '#A78BFA',
                    500 => '#8B5CF6',
                    600 => '#7C3AED',
                    700 => '#6D28D9',
                    800 => '#5B21B6',
                    900 => '#4C1D95',
                    950 => '#2E1065',
                ],
            ],
            'executive_slate' => [
                'key' => 'executive_slate',
                'label' => 'Executive Graphite',
                'tagline' => 'Monokrom grafit minimalis ala arsitektur modern',
                'primary_hex' => '#334155',
                'accent_hex' => '#94A3B8',
                'swatches' => ['#F1F5F9', '#94A3B8', '#475569', '#1E293B'],
                'sky' => [
                    50 => '#F8FAFC',
                    100 => '#F1F5F9',
                    200 => '#E2E8F0',
                    300 => '#CBD5E1',
                    400 => '#94A3B8',
                    500 => '#475569',
                    600 => '#334155',
                    700 => '#1E293B',
                    800 => '#0F172A',
                    900 => '#0F172A',
                    950 => '#020617',
                ],
                'cyan' => [
                    50 => '#F8FAFC',
                    100 => '#F1F5F9',
                    200 => '#E2E8F0',
                    300 => '#CBD5E1',
                    400 => '#CBD5E1',
                    500 => '#94A3B8',
                    600 => '#64748B',
                    700 => '#475569',
                    800 => '#334155',
                    900 => '#1E293B',
                    950 => '#0F172A',
                ],
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function selectOptions(): array
    {
        $options = [];
        foreach (self::presets() as $key => $preset) {
            $options[$key] = $preset['label'];
        }
        $options[self::CUSTOM_PRESET] = 'Kustom (Pilih Warna Sendiri)';

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function validPresetKeys(): array
    {
        return array_keys(self::selectOptions());
    }

    /**
     * Normalize a hex color string to uppercase `#RRGGBB`, or return fallback.
     */
    public static function normalizeHex(?string $hex, string $fallback = self::DEFAULT_PRIMARY_HEX): string
    {
        if ($hex === null) {
            return strtoupper($fallback);
        }

        $trimmed = strtoupper(trim($hex));
        if (preg_match('/^#[0-9A-F]{6}$/', $trimmed) === 1) {
            return $trimmed;
        }

        return strtoupper($fallback);
    }

    /**
     * Resolve the CSS custom property map for a given preset and optional custom colors.
     *
     * Returns an empty array when using the default `neo_medical` preset so native
     * Tailwind CSS v4 tokens remain untouched with zero extra CSS overhead.
     *
     * @return array<string, string>
     */
    public static function resolveCssVariables(
        string $preset,
        ?string $customPrimaryHex = null,
        ?string $customAccentHex = null,
    ): array {
        if ($preset === self::DEFAULT_PRESET) {
            return [];
        }

        $presets = self::presets();

        if ($preset === self::CUSTOM_PRESET) {
            $primaryHex = self::normalizeHex($customPrimaryHex, self::DEFAULT_PRIMARY_HEX);
            $accentHex = self::normalizeHex($customAccentHex, $primaryHex);
            $skyScale = self::generateScale($primaryHex);
            $cyanScale = self::generateScale($accentHex, true);
        } elseif (isset($presets[$preset])) {
            $skyScale = $presets[$preset]['sky'];
            $cyanScale = $presets[$preset]['cyan'];
        } else {
            return [];
        }

        $variables = [];
        foreach ($skyScale as $step => $color) {
            $variables["--color-sky-{$step}"] = $color;
        }
        foreach ($cyanScale as $step => $color) {
            $variables["--color-cyan-{$step}"] = $color;
        }

        return $variables;
    }

    /**
     * Curated elegant Light Mode canvas background presets.
     *
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     tagline: string,
     *     hex: string,
     *     border_hex: string,
     * }>
     */
    public static function lightBgPresets(): array
    {
        return [
            'clinical_slate' => [
                'key' => 'clinical_slate',
                'label' => 'Clinical Slate',
                'tagline' => 'Abu-abu sejuk standar klinis (default)',
                'hex' => '#F8FAFC',
                'border_hex' => '#E2E8F0',
            ],
            'pure_pearl' => [
                'key' => 'pure_pearl',
                'label' => 'Pure Pearl',
                'tagline' => 'Putih bersih minimalis & lapang',
                'hex' => '#FFFFFF',
                'border_hex' => '#E2E8F0',
            ],
            'warm_alabaster' => [
                'key' => 'warm_alabaster',
                'label' => 'Warm Alabaster',
                'tagline' => 'Krem gading hangat & nyaman di mata',
                'hex' => '#FAF8F5',
                'border_hex' => '#E7E2DA',
            ],
            'ice_mist' => [
                'key' => 'ice_mist',
                'label' => 'Ice Mist',
                'tagline' => 'Biru es lembut bernuansa medis modern',
                'hex' => '#F0F7FF',
                'border_hex' => '#DBEAFE',
            ],
            'mint_dew' => [
                'key' => 'mint_dew',
                'label' => 'Mint Dew',
                'tagline' => 'Hijau mint pastel yang menenangkan',
                'hex' => '#F0FDF9',
                'border_hex' => '#CCFBF1',
            ],
            'lavender_fog' => [
                'key' => 'lavender_fog',
                'label' => 'Lavender Fog',
                'tagline' => 'Ungu kabut lembut & kontemporer',
                'hex' => '#F5F3FF',
                'border_hex' => '#E9E5FF',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function lightBgSelectOptions(): array
    {
        $options = [];
        foreach (self::lightBgPresets() as $key => $preset) {
            $options[$key] = $preset['label'];
        }
        $options[self::CUSTOM_PRESET] = 'Kustom (Pilih Warna Sendiri)';

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function validLightBgPresetKeys(): array
    {
        return array_keys(self::lightBgSelectOptions());
    }

    /**
     * Resolve the effective Light Mode canvas background HEX, or null if using default.
     */
    public static function resolveLightBgHex(string $lightBgPreset, ?string $customLightBgHex = null): ?string
    {
        if ($lightBgPreset === self::DEFAULT_LIGHT_BG_PRESET) {
            return null;
        }

        if ($lightBgPreset === self::CUSTOM_PRESET) {
            return self::normalizeHex($customLightBgHex, self::DEFAULT_LIGHT_BG_HEX);
        }

        $presets = self::lightBgPresets();

        return $presets[$lightBgPreset]['hex'] ?? null;
    }

    /**
     * Curated elegant Sidebar background presets (Light Mode, including dark executive sidebars).
     *
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     tagline: string,
     *     hex: string,
     *     border_hex: string,
     *     is_dark: bool,
     * }>
     */
    public static function sidebarBgPresets(): array
    {
        return [
            'pure_white' => [
                'key' => 'pure_white',
                'label' => 'Pure White',
                'tagline' => 'Putih bersih standar Neo-Medical',
                'hex' => '#FFFFFF',
                'border_hex' => '#E2E8F0',
                'is_dark' => false,
            ],
            'soft_slate' => [
                'key' => 'soft_slate',
                'label' => 'Soft Slate',
                'tagline' => 'Abu-abu lembut menyatu dengan kanvas',
                'hex' => '#F8FAFC',
                'border_hex' => '#E2E8F0',
                'is_dark' => false,
            ],
            'warm_linen' => [
                'key' => 'warm_linen',
                'label' => 'Warm Linen',
                'tagline' => 'Krem linen hangat & tenang',
                'hex' => '#FAF7F2',
                'border_hex' => '#E7E2DA',
                'is_dark' => false,
            ],
            'ice_tint' => [
                'key' => 'ice_tint',
                'label' => 'Ice Tint',
                'tagline' => 'Biru es halus bernuansa medis',
                'hex' => '#F0F7FF',
                'border_hex' => '#DBEAFE',
                'is_dark' => false,
            ],
            'deep_navy' => [
                'key' => 'deep_navy',
                'label' => 'Deep Navy',
                'tagline' => 'Sidebar gelap eksekutif kontras tinggi',
                'hex' => '#0F172A',
                'border_hex' => '#1E293B',
                'is_dark' => true,
            ],
            'midnight_teal' => [
                'key' => 'midnight_teal',
                'label' => 'Midnight Teal',
                'tagline' => 'Toska gelap elegan khas rumah sakit modern',
                'hex' => '#0F2933',
                'border_hex' => '#164E63',
                'is_dark' => true,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sidebarBgSelectOptions(): array
    {
        $options = [];
        foreach (self::sidebarBgPresets() as $key => $preset) {
            $options[$key] = $preset['label'];
        }
        $options[self::CUSTOM_PRESET] = 'Kustom (Pilih Warna Sendiri)';

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function validSidebarBgPresetKeys(): array
    {
        return array_keys(self::sidebarBgSelectOptions());
    }

    /**
     * Resolve the effective Sidebar background HEX, or null if using default.
     */
    public static function resolveSidebarBgHex(string $sidebarBgPreset, ?string $customSidebarBgHex = null): ?string
    {
        if ($sidebarBgPreset === self::DEFAULT_SIDEBAR_BG_PRESET) {
            return null;
        }

        if ($sidebarBgPreset === self::CUSTOM_PRESET) {
            return self::normalizeHex($customSidebarBgHex, self::DEFAULT_SIDEBAR_BG_HEX);
        }

        $presets = self::sidebarBgPresets();

        return $presets[$sidebarBgPreset]['hex'] ?? null;
    }

    /**
     * Determine whether a HEX color is perceptually dark (used to auto-switch sidebar text contrast).
     */
    public static function isDarkHex(string $hex): bool
    {
        $normalized = self::normalizeHex($hex, '#FFFFFF');
        [$r, $g, $b] = self::hexToRgb($normalized);
        $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;

        return $luminance < 0.45;
    }

    /**
     * Curated elegant Card surface presets (Light Mode).
     *
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     tagline: string,
     *     hex: string,
     *     border_hex: string,
     * }>
     */
    public static function cardBgPresets(): array
    {
        return [
            'pure_white' => [
                'key' => 'pure_white',
                'label' => 'Pure White',
                'tagline' => 'Putih murni tajam & bersih (default)',
                'hex' => '#FFFFFF',
                'border_hex' => '#E2E8F0',
            ],
            'porcelain' => [
                'key' => 'porcelain',
                'label' => 'Porcelain',
                'tagline' => 'Putih porselen halus anti-silau',
                'hex' => '#FCFCFD',
                'border_hex' => '#E5E7EB',
            ],
            'warm_ivory' => [
                'key' => 'warm_ivory',
                'label' => 'Warm Ivory',
                'tagline' => 'Putih gading lembut & hangat',
                'hex' => '#FFFDF9',
                'border_hex' => '#ECE7DE',
            ],
            'cool_frost' => [
                'key' => 'cool_frost',
                'label' => 'Cool Frost',
                'tagline' => 'Putih sejuk bernuansa biru es tipis',
                'hex' => '#F8FBFF',
                'border_hex' => '#E0ECFA',
            ],
            'soft_mint' => [
                'key' => 'soft_mint',
                'label' => 'Soft Mint',
                'tagline' => 'Putih mint tipis yang menenangkan',
                'hex' => '#F7FEFC',
                'border_hex' => '#D8F3EC',
            ],
            'soft_pearl' => [
                'key' => 'soft_pearl',
                'label' => 'Soft Pearl',
                'tagline' => 'Abu-abu mutiara lembut & minimalis',
                'hex' => '#F8FAFC',
                'border_hex' => '#E2E8F0',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function cardBgSelectOptions(): array
    {
        $options = [];
        foreach (self::cardBgPresets() as $key => $preset) {
            $options[$key] = $preset['label'];
        }
        $options[self::CUSTOM_PRESET] = 'Kustom (Pilih Warna Sendiri)';

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function validCardBgPresetKeys(): array
    {
        return array_keys(self::cardBgSelectOptions());
    }

    /**
     * Resolve the effective Light Mode Card background HEX, or null if using default.
     */
    public static function resolveCardBgHex(string $cardBgPreset, ?string $customCardBgHex = null): ?string
    {
        if ($cardBgPreset === self::DEFAULT_CARD_BG_PRESET) {
            return null;
        }

        if ($cardBgPreset === self::CUSTOM_PRESET) {
            return self::normalizeHex($customCardBgHex, self::DEFAULT_CARD_BG_HEX);
        }

        $presets = self::cardBgPresets();

        return $presets[$cardBgPreset]['hex'] ?? null;
    }

    /**
     * Build inline CSS declaration block (`:root { ... }`) ready for `<style id="his-theme-palette">`.
     */
    public static function buildStyleCss(
        string $preset,
        ?string $customPrimaryHex = null,
        ?string $customAccentHex = null,
        string $lightBgPreset = self::DEFAULT_LIGHT_BG_PRESET,
        ?string $customLightBgHex = null,
        string $sidebarBgPreset = self::DEFAULT_SIDEBAR_BG_PRESET,
        ?string $customSidebarBgHex = null,
        string $cardBgPreset = self::DEFAULT_CARD_BG_PRESET,
        ?string $customCardBgHex = null,
    ): string {
        $variables = self::resolveCssVariables($preset, $customPrimaryHex, $customAccentHex);

        $lightBgHex = self::resolveLightBgHex($lightBgPreset, $customLightBgHex);
        if ($lightBgHex !== null) {
            $variables['--his-light-bg'] = $lightBgHex;
        }

        $sidebarBgHex = self::resolveSidebarBgHex($sidebarBgPreset, $customSidebarBgHex);
        if ($sidebarBgHex !== null) {
            $variables['--his-sidebar-bg'] = $sidebarBgHex;
        }

        $cardBgHex = self::resolveCardBgHex($cardBgPreset, $customCardBgHex);
        if ($cardBgHex !== null) {
            $variables['--his-card-bg'] = $cardBgHex;
        }

        if ($variables === []) {
            return '';
        }

        $lines = [];
        foreach ($variables as $name => $value) {
            $lines[] = "{$name}: {$value};";
        }

        return ':root { '.implode(' ', $lines).' }';
    }

    /**
     * Generate a balanced 11-shade Tailwind-compatible scale (`50`..`950`) from a base HEX color.
     *
     * @return array<int, string>
     */
    public static function generateScale(string $hex, bool $darkAccentBoost = false): array
    {
        $normalized = self::normalizeHex($hex);
        [$r, $g, $b] = self::hexToRgb($normalized);

        // For dark-mode accent (`cyan-*`), ensure step 400/500 stay luminous on dark surfaces
        $baseR = $r;
        $baseG = $g;
        $baseB = $b;

        if ($darkAccentBoost) {
            $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
            if ($luminance < 0.35) {
                [$baseR, $baseG, $baseB] = self::mixRgb([$r, $g, $b], [255, 255, 255], 0.25);
            }
        }

        $white = [255, 255, 255];
        $deep = [11, 17, 32]; // #0B1120 dark canvas anchor

        return [
            50 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $white, 0.93)),
            100 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $white, 0.85)),
            200 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $white, 0.70)),
            300 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $white, 0.48)),
            400 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $white, 0.24)),
            500 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $white, 0.10)),
            600 => self::rgbToHex($baseR, $baseG, $baseB),
            700 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $deep, 0.18)),
            800 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $deep, 0.35)),
            900 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $deep, 0.52)),
            950 => self::rgbToHex(...self::mixRgb([$baseR, $baseG, $baseB], $deep, 0.70)),
        ];
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function hexToRgb(string $hex): array
    {
        $clean = ltrim($hex, '#');

        return [
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2)),
        ];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $from
     * @param  array{0: int, 1: int, 2: int}  $to
     * @return array{0: int, 1: int, 2: int}
     */
    private static function mixRgb(array $from, array $to, float $weight): array
    {
        $w = max(0.0, min(1.0, $weight));

        return [
            (int) round($from[0] + ($to[0] - $from[0]) * $w),
            (int) round($from[1] + ($to[1] - $from[1]) * $w),
            (int) round($from[2] + ($to[2] - $from[2]) * $w),
        ];
    }

    private static function rgbToHex(int $r, int $g, int $b): string
    {
        return sprintf('#%02X%02X%02X', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }
}
