import './bootstrap';
import './sweetalert';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.data('hisShell', ({ defaultTheme = 'light', allowToggle = true } = {}) => ({
    sidebarCollapsed: localStorage.getItem('his_sidebar_collapsed') === 'true',
    mobileMenuOpen: false,
    commandOpen: false,
    commandQuery: '',
    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
    allowToggle,
    defaultTheme,

    init() {
        window.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                this.commandOpen = !this.commandOpen;
                if (this.commandOpen) {
                    this.$nextTick(() => this.$refs.commandInput?.focus());
                }
            }
            if (e.key === 'Escape') {
                this.commandOpen = false;
                this.mobileMenuOpen = false;
            }
        });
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
