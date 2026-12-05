(function () {
    'use strict';

    var loadingBar = document.getElementById('bcmLoadingBar');

    function setLoading(active) {
        if (!loadingBar) return;
        loadingBar.classList.toggle('is-active', Boolean(active));
    }

    // 1. Toast Notification Helper
    window.bcmShowToast = function (message, variant) {
        var container = document.getElementById('bcmToastContainer');
        if (!container || typeof bootstrap === 'undefined' || !bootstrap.Toast) return;

        var badgeClass = variant === 'danger'
            ? 'bcm-badge-failed'
            : (variant === 'warning' ? 'bcm-badge-pending' : 'bcm-badge-success');
        var titleText = variant === 'danger'
            ? 'Terjadi Kesalahan'
            : (variant === 'warning' ? 'Perhatian' : 'Berhasil');

        var toastEl = document.createElement('div');
        toastEl.className = 'toast';
        toastEl.setAttribute('role', 'status');
        toastEl.setAttribute('aria-live', 'polite');
        toastEl.setAttribute('aria-atomic', 'true');
        toastEl.innerHTML =
            '<div class="toast-header">' +
                '<span class="badge ' + badgeClass + ' me-2">&bull;</span>' +
                '<strong class="me-auto small">' + titleText + '</strong>' +
                '<button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Tutup"></button>' +
            '</div>' +
            '<div class="toast-body small"></div>';
        toastEl.querySelector('.toast-body').textContent = message;

        container.appendChild(toastEl);
        var toast = new bootstrap.Toast(toastEl, { delay: 3200 });
        toastEl.addEventListener('hidden.bs.toast', function () {
            toastEl.remove();
        });
        toast.show();
    };

    // 2. Auto-show server flash toasts
    document.querySelectorAll('.bcm-auto-toast').forEach(function (el) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
            new bootstrap.Toast(el, { delay: 4500 }).show();
        }
    });

    // 3. Sidebar Collapse Toggle (Desktop)
    var sidebarToggle = document.getElementById('sidebarToggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function () {
            var collapsed = document.documentElement.classList.toggle('bcm-sidebar-collapsed');
            sidebarToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            try {
                localStorage.setItem('bcm_sidebar_collapsed', collapsed ? '1' : '0');
            } catch (e) {}
        });
    }

    // 4. Theme Toggle
    var toggleBtn = document.getElementById('themeToggle');
    var iconEl = document.getElementById('themeToggleIcon');
    var labelEl = document.getElementById('themeToggleLabel');

    var sunSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16"><path d="M8 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8M8 0a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 0m0 13a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-1 0v-2A.5.5 0 0 1 8 13m8-5a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2a.5.5 0 0 1 .5.5M3 8a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1 0-1h2A.5.5 0 0 1 3 8m10.657-5.657a.5.5 0 0 1 0 .707l-1.414 1.415a.5.5 0 1 1-.707-.708l1.414-1.414a.5.5 0 0 1 .707 0m-9.193 9.193a.5.5 0 0 1 0 .707L3.05 13.657a.5.5 0 0 1-.707-.707l1.414-1.414a.5.5 0 0 1 .707 0m9.193 2.121a.5.5 0 0 1-.707 0l-1.414-1.414a.5.5 0 0 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .707M4.464 4.465a.5.5 0 0 1-.707 0L2.343 3.05a.5.5 0 1 1 .707-.707l1.414 1.414a.5.5 0 0 1 0 .708"/></svg>';
    var moonSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path d="M6 .278a.77.77 0 0 1 .08.858 7.2 7.2 0 0 0-.878 3.46c0 4.021 3.278 7.277 7.318 7.277q.792-.001 1.533-.16a.79.79 0 0 1 .81.316.73.73 0 0 1-.031.893A8.35 8.35 0 0 1 8.344 16C3.734 16 0 12.286 0 7.71 0 4.266 2.114 1.312 5.124.06A.75.75 0 0 1 6 .278"/></svg>';

    function syncThemeUI(theme) {
        if (!toggleBtn || !iconEl || !labelEl) return;
        var isDark = theme === 'dark';
        iconEl.innerHTML = isDark ? sunSvg : moonSvg;
        labelEl.textContent = isDark ? 'Light' : 'Dark';
        toggleBtn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        toggleBtn.setAttribute('title', isDark ? 'Beralih ke Light Theme' : 'Beralih ke Dark Theme');
    }

    if (toggleBtn) {
        syncThemeUI(document.documentElement.getAttribute('data-bs-theme') || 'dark');
        toggleBtn.addEventListener('click', function () {
            var now = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
            var next = now === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            try {
                localStorage.setItem('bcm_theme', next);
            } catch (e) {}
            syncThemeUI(next);
        });
    }

    // 5. Copy to Clipboard
    var copyIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M4 1.5H3a2 2 0 0 0-2 2V14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V3.5a2 2 0 0 0-2-2h-1v1h1a1 1 0 0 1 1 1V14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3.5a1 1 0 0 1 1-1h1z"/><path d="M9.5 1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1-.5-.5v-1a.5.5 0 0 1 .5-.5zm-3-1A1.5 1.5 0 0 0 5 1.5v1A1.5 1.5 0 0 0 6.5 4h3A1.5 1.5 0 0 0 11 2.5v-1A1.5 1.5 0 0 0 9.5 0z"/></svg>';
    var checkIcon = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M13.854 3.646a.5.5 0 0 1 0 .708l-7 7a.5.5 0 0 1-.708 0l-3.5-3.5a.5.5 0 1 1 .708-.708L6.5 10.293l6.646-6.647a.5.5 0 0 1 .708 0"/></svg>';

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.bcm-copy-btn');
        if (!btn) return;

        var value = btn.getAttribute('data-copy');
        if (!value) return;

        function markCopied() {
            btn.classList.add('is-copied');
            btn.innerHTML = checkIcon + '<span>Tersalin</span>';
            window.bcmShowToast('Disalin ke clipboard.', 'success');
            setTimeout(function () {
                btn.classList.remove('is-copied');
                btn.innerHTML = copyIcon;
            }, 1800);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(markCopied).catch(function () {});
        } else {
            var ta = document.createElement('textarea');
            ta.value = value;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
                markCopied();
            } catch (err) {}
            document.body.removeChild(ta);
        }
    });

    // 6. Initialize Bootstrap Tooltips
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
            new bootstrap.Tooltip(el);
        });
    }

    // 7. Loading feedback on forms, filters, and pagination
    document.querySelectorAll('form[data-loading-form]').forEach(function (form) {
        form.addEventListener('submit', function () {
            setLoading(true);
            var btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                var text = btn.getAttribute('data-loading-text') || 'Memuat...';
                btn.disabled = true;
                btn.innerHTML =
                    '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' +
                    text;
            }
        });
    });

    document.querySelectorAll('select[data-auto-submit]').forEach(function (select) {
        select.addEventListener('change', function () {
            setLoading(true);
            var targetId = select.getAttribute('data-loading-target');
            if (targetId) {
                var target = document.getElementById(targetId);
                if (target) {
                    target.classList.add('bcm-table-loading');
                    target.setAttribute('aria-busy', 'true');
                }
            }
            if (select.form) {
                select.form.submit();
            }
        });
    });

    document.querySelectorAll('.pagination a.page-link').forEach(function (link) {
        link.addEventListener('click', function () {
            setLoading(true);
        });
    });
})();
