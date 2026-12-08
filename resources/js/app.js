import './bootstrap';
import './sweetalert';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('hisShell', ({
    defaultTheme = 'light',
    allowToggle = true,
    commandData = { menus: [], roles: [], tenants: [] },
    switchRoleUrl = '',
    switchTenantUrl = '',
} = {}) => ({
    sidebarCollapsed: localStorage.getItem('his_sidebar_collapsed') === 'true',
    mobileMenuOpen: false,
    roleMenuOpen: false,
    tenantMenuOpen: false,
    commandOpen: false,
    commandQuery: '',
    commandIndex: 0,
    commandData,
    switchRoleUrl,
    switchTenantUrl,
    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
    allowToggle,
    defaultTheme,

    init() {
        this.$watch('commandQuery', () => {
            this.commandIndex = 0;
        });

        window.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                this.openCommandPalette();
            }
            if (e.key === 'Escape') {
                this.commandOpen = false;
                this.mobileMenuOpen = false;
                this.roleMenuOpen = false;
                this.tenantMenuOpen = false;
            }
        });
    },

    openCommandPalette() {
        this.commandOpen = !this.commandOpen;
        if (this.commandOpen) {
            this.commandQuery = '';
            this.commandIndex = 0;
            this.$nextTick(() => this.$refs.commandInput?.focus());
        }
    },

    get filteredMenus() {
        const q = this.commandQuery.trim().toLowerCase();
        const menus = this.commandData?.menus ?? [];
        if (!q) {
            return menus;
        }
        return menus.filter((item) => {
            const haystack = `${item.label} ${item.group} ${item.badge ?? ''}`.toLowerCase();
            return haystack.includes(q);
        });
    },

    get filteredRoles() {
        const q = this.commandQuery.trim().toLowerCase();
        const roles = (this.commandData?.roles ?? []).filter((r) => !r.active);
        if (!q) {
            return roles;
        }
        return roles.filter((role) => {
            const haystack = `${role.name} ${role.code} peran role switch`.toLowerCase();
            return haystack.includes(q);
        });
    },

    get filteredTenants() {
        const q = this.commandQuery.trim().toLowerCase();
        const tenants = (this.commandData?.tenants ?? []).filter((t) => !t.current);
        if (!q) {
            return tenants;
        }
        return tenants.filter((tenant) => {
            const haystack = `${tenant.name} ${tenant.code} rs rumah sakit faskes tenant`.toLowerCase();
            return haystack.includes(q);
        });
    },

    get flatCommandItems() {
        return [
            ...this.filteredMenus.map((item) => ({ type: 'menu', ...item })),
            ...this.filteredRoles.map((role) => ({ type: 'role', ...role })),
            ...this.filteredTenants.map((tenant) => ({ type: 'tenant', ...tenant })),
        ];
    },

    moveCommandSelection(delta) {
        const total = this.flatCommandItems.length;
        if (total === 0) {
            this.commandIndex = 0;
            return;
        }
        this.commandIndex = (this.commandIndex + delta + total) % total;
    },

    executeCommandSelection() {
        const item = this.flatCommandItems[this.commandIndex];
        if (!item) {
            return;
        }
        if (item.type === 'menu' && item.url) {
            window.location.href = item.url;
            return;
        }
        if (item.type === 'role' && item.code) {
            this.submitRoleSwitch(item.code);
            return;
        }
        if (item.type === 'tenant' && item.id) {
            this.submitTenantSwitch(item.id);
        }
    },

    submitRoleSwitch(roleCode) {
        if (!this.switchRoleUrl || !roleCode) {
            return;
        }
        const form = this.$refs.roleSwitchForm;
        const input = this.$refs.roleSwitchInput;
        if (form && input) {
            input.value = roleCode;
            form.submit();
        }
    },

    submitTenantSwitch(tenantId) {
        if (!this.switchTenantUrl || !tenantId) {
            return;
        }
        const form = this.$refs.tenantSwitchForm;
        const input = this.$refs.tenantSwitchInput;
        if (form && input) {
            input.value = tenantId;
            form.submit();
        }
    },

    toggleSidebar() {
        this.sidebarCollapsed = !this.sidebarCollapsed;
        localStorage.setItem('his_sidebar_collapsed', String(this.sidebarCollapsed));
    },

    toggleTheme() {
        if (!this.allowToggle) {
            return;
        }
        this.theme = this.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.classList.toggle('dark', this.theme === 'dark');
        localStorage.setItem('his_theme', this.theme);
    },
}));

Alpine.data('uiColorStudio', ({
    initialPreset = 'neo_medical',
    initialPrimary = '#0284C7',
    initialAccent = '#06B6D4',
    initialLightBgPreset = 'clinical_slate',
    initialLightBgHex = '#F8FAFC',
    initialSidebarBgPreset = 'pure_white',
    initialSidebarBgHex = '#FFFFFF',
    initialCardBgPreset = 'pure_white',
    initialCardBgHex = '#FFFFFF',
    presets = {},
    lightBgPresets = {},
    sidebarBgPresets = {},
    cardBgPresets = {},
} = {}) => ({
    preset: initialPreset,
    primaryHex: initialPrimary.toUpperCase(),
    accentHex: initialAccent.toUpperCase(),
    lightBgPreset: initialLightBgPreset,
    lightBgHex: initialLightBgHex.toUpperCase(),
    sidebarBgPreset: initialSidebarBgPreset,
    sidebarBgHex: initialSidebarBgHex.toUpperCase(),
    cardBgPreset: initialCardBgPreset,
    cardBgHex: initialCardBgHex.toUpperCase(),
    savedPreset: initialPreset,
    savedPrimary: initialPrimary.toUpperCase(),
    savedAccent: initialAccent.toUpperCase(),
    savedLightBgPreset: initialLightBgPreset,
    savedLightBgHex: initialLightBgHex.toUpperCase(),
    savedSidebarBgPreset: initialSidebarBgPreset,
    savedSidebarBgHex: initialSidebarBgHex.toUpperCase(),
    savedCardBgPreset: initialCardBgPreset,
    savedCardBgHex: initialCardBgHex.toUpperCase(),
    presets,
    lightBgPresets,
    sidebarBgPresets,
    cardBgPresets,
    isPreviewing: false,

    init() {
        this.$watch('preset', () => this.applyLivePreview());
        this.$watch('primaryHex', () => {
            if (this.preset === 'custom') {
                this.applyLivePreview();
            }
        });
        this.$watch('accentHex', () => {
            if (this.preset === 'custom') {
                this.applyLivePreview();
            }
        });
        this.$watch('lightBgPreset', () => this.applyLivePreview());
        this.$watch('lightBgHex', () => {
            if (this.lightBgPreset === 'custom') {
                this.applyLivePreview();
            }
        });
        this.$watch('sidebarBgPreset', () => this.applyLivePreview());
        this.$watch('sidebarBgHex', () => {
            if (this.sidebarBgPreset === 'custom') {
                this.applyLivePreview();
            }
        });
        this.$watch('cardBgPreset', () => this.applyLivePreview());
        this.$watch('cardBgHex', () => {
            if (this.cardBgPreset === 'custom') {
                this.applyLivePreview();
            }
        });
    },

    selectPreset(key) {
        this.preset = key;
        if (key !== 'custom' && this.presets[key]) {
            this.primaryHex = this.presets[key].primary_hex;
            this.accentHex = this.presets[key].accent_hex;
        }
    },

    selectLightBgPreset(key) {
        this.lightBgPreset = key;
        if (key !== 'custom' && this.lightBgPresets[key]) {
            this.lightBgHex = this.lightBgPresets[key].hex;
        }
    },

    selectSidebarBgPreset(key) {
        this.sidebarBgPreset = key;
        if (key !== 'custom' && this.sidebarBgPresets[key]) {
            this.sidebarBgHex = this.sidebarBgPresets[key].hex;
        }
    },

    selectCardBgPreset(key) {
        this.cardBgPreset = key;
        if (key !== 'custom' && this.cardBgPresets[key]) {
            this.cardBgHex = this.cardBgPresets[key].hex;
        }
    },

    isValidHex(hex) {
        return /^#[0-9A-Fa-f]{6}$/.test(String(hex || '').trim());
    },

    normalizeHex(hex, fallback) {
        const cleaned = String(hex || '').trim().toUpperCase();
        return this.isValidHex(cleaned) ? cleaned : fallback;
    },

    syncPrimaryText(val) {
        const cleaned = String(val || '').trim().toUpperCase();
        this.primaryHex = cleaned.startsWith('#') ? cleaned : `#${cleaned}`;
    },

    syncAccentText(val) {
        const cleaned = String(val || '').trim().toUpperCase();
        this.accentHex = cleaned.startsWith('#') ? cleaned : `#${cleaned}`;
    },

    syncLightBgText(val) {
        const cleaned = String(val || '').trim().toUpperCase();
        this.lightBgHex = cleaned.startsWith('#') ? cleaned : `#${cleaned}`;
    },

    syncSidebarBgText(val) {
        const cleaned = String(val || '').trim().toUpperCase();
        this.sidebarBgHex = cleaned.startsWith('#') ? cleaned : `#${cleaned}`;
    },

    syncCardBgText(val) {
        const cleaned = String(val || '').trim().toUpperCase();
        this.cardBgHex = cleaned.startsWith('#') ? cleaned : `#${cleaned}`;
    },

    isDarkHex(hex) {
        const [r, g, b] = this.hexToRgb(this.normalizeHex(hex, '#FFFFFF'));
        const luminance = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        return luminance < 0.45;
    },

    matchAccentToPrimary() {
        if (this.isValidHex(this.primaryHex)) {
            this.accentHex = this.primaryHex.toUpperCase();
        }
    },

    revertPreview() {
        this.preset = this.savedPreset;
        this.primaryHex = this.savedPrimary;
        this.accentHex = this.savedAccent;
        this.lightBgPreset = this.savedLightBgPreset;
        this.lightBgHex = this.savedLightBgHex;
        this.sidebarBgPreset = this.savedSidebarBgPreset;
        this.sidebarBgHex = this.savedSidebarBgHex;
        this.cardBgPreset = this.savedCardBgPreset;
        this.cardBgHex = this.savedCardBgHex;
        this.applyLivePreview();
        this.isPreviewing = false;
    },

    hexToRgb(hex) {
        const clean = hex.replace('#', '');
        return [
            parseInt(clean.slice(0, 2), 16),
            parseInt(clean.slice(2, 4), 16),
            parseInt(clean.slice(4, 6), 16),
        ];
    },

    mixRgb(from, to, weight) {
        const w = Math.max(0, Math.min(1, weight));
        return [
            Math.round(from[0] + (to[0] - from[0]) * w),
            Math.round(from[1] + (to[1] - from[1]) * w),
            Math.round(from[2] + (to[2] - from[2]) * w),
        ];
    },

    rgbToHex([r, g, b]) {
        const clamp = (v) => Math.max(0, Math.min(255, v)).toString(16).padStart(2, '0').toUpperCase();
        return `#${clamp(r)}${clamp(g)}${clamp(b)}`;
    },

    generateScale(hex, darkAccentBoost = false) {
        let base = this.hexToRgb(hex);
        if (darkAccentBoost) {
            const luminance = (0.2126 * base[0] + 0.7152 * base[1] + 0.0722 * base[2]) / 255;
            if (luminance < 0.35) {
                base = this.mixRgb(base, [255, 255, 255], 0.25);
            }
        }
        const white = [255, 255, 255];
        const deep = [11, 17, 32];
        return {
            50: this.rgbToHex(this.mixRgb(base, white, 0.93)),
            100: this.rgbToHex(this.mixRgb(base, white, 0.85)),
            200: this.rgbToHex(this.mixRgb(base, white, 0.70)),
            300: this.rgbToHex(this.mixRgb(base, white, 0.48)),
            400: this.rgbToHex(this.mixRgb(base, white, 0.24)),
            500: this.rgbToHex(this.mixRgb(base, white, 0.10)),
            600: this.rgbToHex(base),
            700: this.rgbToHex(this.mixRgb(base, deep, 0.18)),
            800: this.rgbToHex(this.mixRgb(base, deep, 0.35)),
            900: this.rgbToHex(this.mixRgb(base, deep, 0.52)),
            950: this.rgbToHex(this.mixRgb(base, deep, 0.70)),
        };
    },

    applyLivePreview() {
        const styleEl = document.getElementById('his-theme-palette');
        if (!styleEl) {
            return;
        }

        this.isPreviewing = (
            this.preset !== this.savedPreset
            || (this.preset === 'custom' && (this.primaryHex !== this.savedPrimary || this.accentHex !== this.savedAccent))
            || this.lightBgPreset !== this.savedLightBgPreset
            || (this.lightBgPreset === 'custom' && this.lightBgHex !== this.savedLightBgHex)
            || this.sidebarBgPreset !== this.savedSidebarBgPreset
            || (this.sidebarBgPreset === 'custom' && this.sidebarBgHex !== this.savedSidebarBgHex)
            || this.cardBgPreset !== this.savedCardBgPreset
            || (this.cardBgPreset === 'custom' && this.cardBgHex !== this.savedCardBgHex)
        );

        const decls = [];

        if (this.preset !== 'neo_medical') {
            let skyScale = null;
            let cyanScale = null;

            if (this.preset === 'custom') {
                const pHex = this.normalizeHex(this.primaryHex, '#0284C7');
                const aHex = this.normalizeHex(this.accentHex, pHex);
                skyScale = this.generateScale(pHex, false);
                cyanScale = this.generateScale(aHex, true);
            } else if (this.presets[this.preset]) {
                skyScale = this.presets[this.preset].sky;
                cyanScale = this.presets[this.preset].cyan;
            }

            if (skyScale && cyanScale) {
                for (const [step, color] of Object.entries(skyScale)) {
                    decls.push(`--color-sky-${step}: ${color};`);
                }
                for (const [step, color] of Object.entries(cyanScale)) {
                    decls.push(`--color-cyan-${step}: ${color};`);
                }
            }
        }

        if (this.lightBgPreset !== 'clinical_slate') {
            let resolvedBg = null;
            if (this.lightBgPreset === 'custom') {
                resolvedBg = this.normalizeHex(this.lightBgHex, '#F8FAFC');
            } else if (this.lightBgPresets[this.lightBgPreset]) {
                resolvedBg = this.lightBgPresets[this.lightBgPreset].hex;
            }

            if (resolvedBg) {
                decls.push(`--his-light-bg: ${resolvedBg};`);
            }
        }

        let effectiveSidebarHex = '#FFFFFF';
        if (this.sidebarBgPreset !== 'pure_white') {
            let resolvedSidebar = null;
            if (this.sidebarBgPreset === 'custom') {
                resolvedSidebar = this.normalizeHex(this.sidebarBgHex, '#FFFFFF');
            } else if (this.sidebarBgPresets[this.sidebarBgPreset]) {
                resolvedSidebar = this.sidebarBgPresets[this.sidebarBgPreset].hex;
            }

            if (resolvedSidebar) {
                effectiveSidebarHex = resolvedSidebar;
                decls.push(`--his-sidebar-bg: ${resolvedSidebar};`);
            }
        }

        const sidebarEl = document.querySelector('aside[data-his-sidebar]');
        if (sidebarEl) {
            sidebarEl.dataset.sidebarTone = this.isDarkHex(effectiveSidebarHex) ? 'dark' : 'light';
        }

        if (this.cardBgPreset !== 'pure_white') {
            let resolvedCard = null;
            if (this.cardBgPreset === 'custom') {
                resolvedCard = this.normalizeHex(this.cardBgHex, '#FFFFFF');
            } else if (this.cardBgPresets[this.cardBgPreset]) {
                resolvedCard = this.cardBgPresets[this.cardBgPreset].hex;
            }

            if (resolvedCard) {
                decls.push(`--his-card-bg: ${resolvedCard};`);
            }
        }

        styleEl.textContent = decls.length > 0 ? `:root { ${decls.join(' ')} }` : '';
        styleEl.dataset.themePreset = this.preset;
        styleEl.dataset.lightBgPreset = this.lightBgPreset;
        styleEl.dataset.sidebarBgPreset = this.sidebarBgPreset;
        styleEl.dataset.cardBgPreset = this.cardBgPreset;
    },
}));

Alpine.start();
