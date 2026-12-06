(() => {
    const actionScrollKey = 'herbabloom:action-scroll';

    const canPreserveFormScroll = (form, submitter = null) => {
        const method = submitter?.getAttribute('formmethod') || form.method;
        const target = submitter?.getAttribute('formtarget') || form.target;
        if (method.toLowerCase() === 'dialog' || (target && target.toLowerCase() !== '_self')) {
            return false;
        }

        try {
            return new URL(form.action || window.location.href, window.location.href).origin
                === window.location.origin;
        } catch (error) {
            console.warn('HerbaBloom could not check the form destination for scroll preservation.', error);
            return false;
        }
    };

    const saveActionScroll = (form, submitter = null) => {
        if (!canPreserveFormScroll(form, submitter)) {
            return;
        }

        const saved = {
            path: window.location.pathname,
            x: window.scrollX,
            y: window.scrollY,
            savedAt: Date.now(),
        };
        try {
            sessionStorage.setItem(actionScrollKey, JSON.stringify(saved));
        } catch (error) {
            console.warn('HerbaBloom could not save the page position before a form action.', error);
            return;
        }

        window.setTimeout(() => {
            try {
                const pending = JSON.parse(sessionStorage.getItem(actionScrollKey) || 'null');
                if (pending?.savedAt === saved.savedAt) {
                    sessionStorage.removeItem(actionScrollKey);
                }
            } catch (error) {
                console.warn('HerbaBloom could not clear an unused saved page position.', error);
            }
        }, 120_000);
    };

    const restoreActionScroll = () => {
        let saved;
        try {
            saved = JSON.parse(sessionStorage.getItem(actionScrollKey) || 'null');
            sessionStorage.removeItem(actionScrollKey);
        } catch (error) {
            console.warn('HerbaBloom could not restore the page position after a form action.', error);
            return;
        }

        if (
            !saved
            || saved.path !== window.location.pathname
            || !Number.isFinite(Number(saved.savedAt))
            || Date.now() - Number(saved.savedAt) > 120_000
            || !Number.isFinite(Number(saved.x))
            || !Number.isFinite(Number(saved.y))
        ) {
            return;
        }

        window.scrollTo(Number(saved.x), Number(saved.y));
    };

    restoreActionScroll();

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement)) {
            return;
        }
        saveActionScroll(form, event.submitter);
    });

    document.addEventListener('change', (event) => {
        const control = event.target;
        if (
            control instanceof HTMLSelectElement
            && control.form
            && /\.form\.submit\s*\(/i.test(control.getAttribute('onchange') || '')
        ) {
            saveActionScroll(control.form);
        }
    }, true);

    const iconFor = (type) => ({
        success: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11.2a8 8 0 1 1-8-8"/><path d="m8.5 11.5 2.3 2.3 5-5.3"/></svg>',
        error: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/></svg>',
        warning: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.3 4.2 2.7 17.5A2 2 0 0 0 4.4 20h15.2a2 2 0 0 0 1.7-2.5L13.7 4.2a1.9 1.9 0 0 0-3.4 0Z"/><path d="M12 9v4M12 16h.01"/></svg>',
        info: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/></svg>',
    })[type] || '';

    function openDialog({ title, message, confirmLabel = 'Vazhdo', cancelLabel = 'Anulo', type = 'warning', danger = false } = {}) {
        return new Promise((resolve) => {
            const dialog = document.createElement('dialog');
            dialog.className = `hb-dialog hb-dialog--${type}`;
            dialog.innerHTML = `
                <div class="hb-dialog-card" role="document">
                    <button class="hb-dialog-close" type="button" aria-label="Mbyll" data-hb-close>×</button>
                    <div class="hb-dialog-icon">${iconFor(type)}</div>
                    <div class="hb-dialog-copy">
                        <h2>${title || 'Njoftim'}</h2>
                        <p>${message || ''}</p>
                    </div>
                    <div class="hb-dialog-actions">
                        <button class="hb-dialog-button hb-dialog-button--cancel" type="button" data-hb-cancel>${cancelLabel}</button>
                        <button class="hb-dialog-button hb-dialog-button--confirm${danger ? ' hb-dialog-button--danger' : ''}" type="button" data-hb-confirm>${confirmLabel}</button>
                    </div>
                </div>`;
            document.body.appendChild(dialog);

            const cleanup = (result) => {
                dialog.close();
                dialog.remove();
                resolve(result);
            };

            dialog.querySelector('[data-hb-confirm]').addEventListener('click', () => cleanup(true));
            dialog.querySelector('[data-hb-cancel]').addEventListener('click', () => cleanup(false));
            dialog.querySelector('[data-hb-close]').addEventListener('click', () => cleanup(false));
            dialog.addEventListener('cancel', (event) => {
                event.preventDefault();
                cleanup(false);
            });
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) cleanup(false);
            });

            dialog.showModal();
            dialog.querySelector('[data-hb-cancel]').focus();
        });
    }

    window.HerbaBloomDialog = { confirm: openDialog };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.dataset.hbConfirmed === 'true') return;
        const message = form.dataset.confirmMessage;
        if (!message) return;

        event.preventDefault();
        openDialog({
            title: form.dataset.confirmTitle || 'Konfirmo veprimin',
            message,
            confirmLabel: form.dataset.confirmLabel || 'Po, vazhdo',
            cancelLabel: 'Anulo',
            type: 'warning',
            danger: form.dataset.confirmDanger !== 'false',
        }).then((confirmed) => {
            if (!confirmed) return;
            form.dataset.hbConfirmed = 'true';
            form.requestSubmit();
        });
    }, true);

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.alert').forEach((alert) => {
            alert.classList.add('hb-flash');
            alert.setAttribute('role', alert.classList.contains('error') ? 'alert' : 'status');
            window.setTimeout(() => alert.classList.add('is-leaving'), 6000);
            window.setTimeout(() => alert.remove(), 6400);
        });
    });
})();
