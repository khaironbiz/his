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

Alpine.start();
