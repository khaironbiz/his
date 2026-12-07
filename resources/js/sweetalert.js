import Swal from 'sweetalert2';

const BUTTON_COLORS = {
    success: '#059669',
    error: '#e11d48',
    warning: '#d97706',
    info: '#0284c7',
    question: '#0284c7',
};

function isDarkMode() {
    return document.documentElement.classList.contains('dark');
}

function escapeHtml(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function buildOptions(options = {}) {
    const dark = isDarkMode();
    const icon = options.icon || 'info';
    const confirmButtonColor = options.confirmButtonColor || BUTTON_COLORS[icon] || BUTTON_COLORS.info;

    return {
        background: dark ? '#0f172a' : '#ffffff',
        color: dark ? '#f1f5f9' : '#0f172a',
        confirmButtonColor,
        cancelButtonColor: dark ? '#334155' : '#64748b',
        confirmButtonText: 'OK',
        customClass: {
            popup: 'his-swal-popup',
            title: 'his-swal-title',
            htmlContainer: 'his-swal-html',
            confirmButton: 'his-swal-confirm',
            cancelButton: 'his-swal-cancel',
            ...(options.customClass || {}),
        },
        ...options,
    };
}

export const hisAlert = {
    fire(options = {}) {
        return Swal.fire(buildOptions(options));
    },

    success(text, title = 'Berhasil', extra = {}) {
        return this.fire({
            icon: 'success',
            title,
            text,
            timer: 4000,
            timerProgressBar: true,
            ...extra,
        });
    },

    error(text, title = 'Gagal', extra = {}) {
        return this.fire({
            icon: 'error',
            title,
            text,
            ...extra,
        });
    },

    warning(text, title = 'Peringatan', extra = {}) {
        return this.fire({
            icon: 'warning',
            title,
            text,
            ...extra,
        });
    },

    info(text, title = 'Informasi', extra = {}) {
        return this.fire({
            icon: 'info',
            title,
            text,
            timer: 4000,
            timerProgressBar: true,
            ...extra,
        });
    },

    toast(icon, title, extra = {}) {
        return this.fire({
            toast: true,
            position: 'top-end',
            icon,
            title,
            showConfirmButton: false,
            timer: 3500,
            timerProgressBar: true,
            ...extra,
        });
    },

    confirm({
        title = 'Konfirmasi',
        text = 'Apakah Anda yakin ingin melanjutkan tindakan ini?',
        confirmText = 'Ya, Lanjutkan',
        cancelText = 'Batal',
        icon = 'warning',
        ...extra
    } = {}) {
        return this.fire({
            icon,
            title,
            text,
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: cancelText,
            reverseButtons: true,
            ...extra,
        });
    },
};

async function flushFlashNotifications() {
    const payloadEl = document.getElementById('his-flash-notifications');
    if (!payloadEl) {
        return;
    }

    let notifications = [];
    try {
        const parsed = JSON.parse(payloadEl.textContent || '[]');
        if (Array.isArray(parsed)) {
            notifications = parsed;
        }
    } catch {
        return;
    }

    for (const item of notifications) {
        if (!item || !item.icon) {
            continue;
        }

        const options = {
            icon: item.icon,
            title: item.title || (item.icon === 'success' ? 'Berhasil' : item.icon === 'error' ? 'Gagal' : 'Informasi'),
        };

        if (Array.isArray(item.items) && item.items.length > 1) {
            const listHtml = item.items
                .map((msg) => `<li class="his-swal-error-item">${escapeHtml(msg)}</li>`)
                .join('');
            options.html = `<ul class="his-swal-error-list">${listHtml}</ul>`;
        } else {
            options.text = item.text || (Array.isArray(item.items) ? item.items[0] : '') || '';
        }

        if (item.icon === 'success' || item.icon === 'info') {
            options.timer = 4000;
            options.timerProgressBar = true;
        }

        await hisAlert.fire(options);
    }
}

window.Swal = Swal;
window.hisAlert = hisAlert;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', flushFlashNotifications, { once: true });
} else {
    flushFlashNotifications();
}
