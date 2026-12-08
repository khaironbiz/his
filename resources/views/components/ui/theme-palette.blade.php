@props(['tenant' => null])
@php
    $themePaletteCss = $tenant ? $tenant->uiColorThemeCss() : '';
    $themeConfig = $tenant ? $tenant->uiColorConfig() : [
        'preset' => \App\Modules\Master\Support\UiColorPalette::DEFAULT_PRESET,
        'light_bg_preset' => \App\Modules\Master\Support\UiColorPalette::DEFAULT_LIGHT_BG_PRESET,
        'sidebar_bg_preset' => \App\Modules\Master\Support\UiColorPalette::DEFAULT_SIDEBAR_BG_PRESET,
        'card_bg_preset' => \App\Modules\Master\Support\UiColorPalette::DEFAULT_CARD_BG_PRESET,
    ];
@endphp
<style
    id="his-theme-palette"
    data-theme-preset="{{ $themeConfig['preset'] }}"
    data-light-bg-preset="{{ $themeConfig['light_bg_preset'] }}"
    data-sidebar-bg-preset="{{ $themeConfig['sidebar_bg_preset'] }}"
    data-card-bg-preset="{{ $themeConfig['card_bg_preset'] }}"
>{!! $themePaletteCss !!}</style>
