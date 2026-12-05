/**
 * FitZone – Shared UI Component JavaScript
 * Requires: api-client.js loaded first
 *
 * Exports (globals):
 *   FitzoneToast   – toast notification manager
 *   FitzoneModal   – confirm/alert modal manager
 *   FitzoneTable   – table sort + pagination helper
 */

/* =========================================================
   TOAST
   ========================================================= */
const FitzoneToast = (() => {
    let container = null;

    function getContainer() {
        if (!container) {
            container = document.getElementById('fz-toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'fz-toast-container';
                document.body.appendChild(container);
            }
        }
        return container;
    }

    const ICONS = {
        success: '✅',
        error:   '❌',
        warning: '⚠️',
        info:    'ℹ️',
    };

    function show(message, type = 'info', duration = type === 'success' || type === 'info' ? 1600 : 4000) {
        const c = getContainer();
        const toast = document.createElement('div');
        toast.className = `fz-toast fz-toast--${type}`;
        if (type === 'success' || type === 'info') toast.classList.add('fz-toast--compact');
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
        toast.innerHTML = `
            <span class="fz-toast__icon" aria-hidden="true">${ICONS[type] ?? 'ℹ️'}</span>
            <span class="fz-toast__body">${FitzoneUI.escape(message)}</span>
            <button type="button" class="fz-toast__close" aria-label="Đóng">×</button>
        `;
        toast.querySelector('.fz-toast__close').addEventListener('click', () => dismiss(toast));
        c.appendChild(toast);

        if (duration > 0) {
            setTimeout(() => dismiss(toast), duration);
        }
        return toast;
    }

    function dismiss(toast) {
        if (!toast || !toast.parentNode || toast.classList.contains('hiding')) return;
        toast.classList.add('hiding');
        toast.addEventListener('animationend', () => toast.remove(), { once: true });
        setTimeout(() => toast.remove(), 250);
    }

    return { show };
})();

/* =========================================================
   MODAL
   ========================================================= */
const FitzoneModal = (() => {
    let overlay = null;

    function ensureDOM() {
        if (overlay) return;
        overlay = document.createElement('div');
        overlay.className = 'fz-modal-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.innerHTML = `
            <div class="fz-modal-box">
                <div class="fz-modal-header">
                    <h2 class="fz-modal-title" id="fzModalTitle">Xác nhận</h2>
                    <button class="fz-modal-close" aria-label="Đóng">×</button>
                </div>
                <div class="fz-modal-body" id="fzModalBody"></div>
                <div class="fz-modal-footer" id="fzModalFooter"></div>
            </div>
        `;
        overlay.querySelector('.fz-modal-close').addEventListener('click', hide);
        overlay.addEventListener('click', e => { if (e.target === overlay) hide(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') hide(); });
        document.body.appendChild(overlay);
    }

    /**
     * Show a confirm modal.
     * @param {string} title
     * @param {string} body   - HTML allowed
     * @param {function} onConfirm
     * @param {object} opts   - { confirmLabel, confirmClass, cancelLabel }
     */
    function confirm(title, body, onConfirm, opts = {}) {
        ensureDOM();
        const {
            confirmLabel = 'Xác nhận',
            confirmClass = 'fz-btn fz-btn--primary',
            cancelLabel  = 'Huỷ',
        } = opts;

        overlay.querySelector('#fzModalTitle').textContent = title;
        overlay.querySelector('#fzModalBody').innerHTML    = body;
        overlay.setAttribute('aria-labelledby', 'fzModalTitle');

        const footer = overlay.querySelector('#fzModalFooter');
        footer.innerHTML = '';

        const cancelBtn = document.createElement('button');
        cancelBtn.className = 'fz-btn fz-btn--secondary';
        cancelBtn.textContent = cancelLabel;
        cancelBtn.addEventListener('click', hide);

        const confirmBtn = document.createElement('button');
        confirmBtn.className = confirmClass;
        confirmBtn.textContent = confirmLabel;
        confirmBtn.addEventListener('click', async () => {
            confirmBtn.disabled = true;
            confirmBtn.textContent = '…';
            try { await onConfirm(); } finally { hide(); }
        });

        footer.appendChild(cancelBtn);
        footer.appendChild(confirmBtn);
        open();
    }

    /** Show a simple alert modal (no cancel button). */
    function alert(title, body) {
        return new Promise(resolve => {
            confirm(title, body, resolve, {
                confirmLabel: 'Đóng',
                confirmClass: 'fz-btn fz-btn--secondary',
                cancelLabel: null,
            });
            // remove cancel btn
            const footer = overlay.querySelector('#fzModalFooter');
            const btns = footer.querySelectorAll('button');
            if (btns.length > 1) btns[0].remove();
        });
    }

    function open() {
        overlay.classList.add('is-open');
        document.body.style.overflow = 'hidden';
        overlay.querySelector('.fz-modal-box').focus?.();
    }

    function hide() {
        if (!overlay) return;
        overlay.classList.remove('is-open');
        document.body.style.overflow = '';
    }

    /**
     * Show an async confirm modal returning a Promise<boolean>.
     */
    function confirmAsync(title, body, opts = {}) {
        return new Promise(resolve => {
            confirm(
                title,
                body,
                () => resolve(true),
                {
                    ...opts,
                    onCancel: () => resolve(false)
                }
            );
        });
    }

    /**
     * Show a prompt modal returning a Promise<string|null>.
     */
    function prompt(title, message, defaultValue = '', placeholder = 'Nhập thông tin...') {
        return new Promise(resolve => {
            ensureDOM();
            const inputId = 'fzPromptInput_' + Date.now();
            const html = `
                <p style="margin-bottom:0.75rem;">${FitzoneUI.escape(message)}</p>
                <div class="fz-form-group" style="margin-bottom:0;">
                    <textarea id="${inputId}" class="fz-form-control" rows="3" placeholder="${FitzoneUI.escape(placeholder)}">${FitzoneUI.escape(defaultValue)}</textarea>
                </div>
            `;

            overlay.querySelector('#fzModalTitle').textContent = title;
            overlay.querySelector('#fzModalBody').innerHTML    = html;
            overlay.setAttribute('aria-labelledby', 'fzModalTitle');

            const footer = overlay.querySelector('#fzModalFooter');
            footer.innerHTML = '';

            const cancelBtn = document.createElement('button');
            cancelBtn.className = 'fz-btn fz-btn--secondary';
            cancelBtn.textContent = 'Huỷ';
            cancelBtn.addEventListener('click', () => {
                hide();
                resolve(null);
            });

            const confirmBtn = document.createElement('button');
            confirmBtn.className = 'fz-btn fz-btn--primary';
            confirmBtn.textContent = 'Xác nhận';
            confirmBtn.addEventListener('click', () => {
                const val = overlay.querySelector(`#${inputId}`)?.value?.trim() ?? '';
                hide();
                resolve(val);
            });

            footer.appendChild(cancelBtn);
            footer.appendChild(confirmBtn);
            open();
            setTimeout(() => {
                const input = overlay.querySelector(`#${inputId}`);
                input?.focus();
                input?.select();
            }, 50);
        });
    }

    return { confirm, confirmAsync, alert, prompt, hide };
})();

/* =========================================================
   TABLE SORT & PAGINATION
   ========================================================= */
const FitzoneTable = (() => {
    const pageSize = 10;
    const pagers = new WeakMap();

    /**
     * Make a <table> sortable by clicking its <th> elements.
     * @param {HTMLTableElement} table
     */
    function makeSortable(table) {
        const ths = table.querySelectorAll('thead th[data-sortable]');
        ths.forEach(th => {
            th.style.cursor = 'pointer';
            th.tabIndex = 0;
            const sort = () => {
                const asc = th.dataset.sort !== 'asc';
                ths.forEach(h => {
                    h.removeAttribute('data-sort');
                    h.removeAttribute('aria-sort');
                });
                th.setAttribute('data-sort', asc ? 'asc' : 'desc');
                th.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
                sortTableByCol(table, th.cellIndex, asc);
            };
            th.addEventListener('click', sort);
            th.addEventListener('keydown', event => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                sort();
            });
        });
    }

    function sortTableByCol(table, colIdx, asc) {
        const tbody = table.tBodies[0];
        const page = pagers.get(table);
        const rows = page?.rows ?? Array.from(tbody.rows);
        rows.sort((a, b) => {
            const aText = a.cells[colIdx]?.dataset.value ?? a.cells[colIdx]?.textContent.trim() ?? '';
            const bText = b.cells[colIdx]?.dataset.value ?? b.cells[colIdx]?.textContent.trim() ?? '';
            const number = /^-?\d+(?:\.\d+)?$/;
            const comparison = number.test(aText) && number.test(bText)
                ? Number(aText) - Number(bText)
                : aText.localeCompare(bText, 'vi', { numeric: true });
            return asc ? comparison : -comparison;
        });
        if (page) page.show(1);
        else tbody.replaceChildren(...rows);
    }

    /**
     * Render only the visible page while preserving row elements and their listeners.
     */
    function paginate(container, pager, initialIndex = 0) {
        const body = container.tBodies?.[0] ?? container;
        const rows = Array.from(body.children);
        const totalPages = Math.ceil(rows.length / pageSize);
        pager.replaceChildren();
        pagers.delete(container);
        if (totalPages <= 1) return;

        const summary = document.createElement('span');
        summary.className = 'fz-table-pager__summary';
        summary.setAttribute('aria-live', 'polite');

        const controls = document.createElement('div');
        controls.className = 'fz-table-pager__controls';
        const select = document.createElement('select');
        select.className = 'fz-form-control';
        select.setAttribute('aria-label', 'Chọn trang');
        for (let page = 1; page <= totalPages; page++) {
            select.add(new Option(`Trang ${page}/${totalPages}`, page));
        }

        let current = 1;
        const previous = document.createElement('button');
        const next = document.createElement('button');
        for (const [button, label, symbol, offset] of [[previous, 'Trang trước', '‹', -1], [next, 'Trang sau', '›', 1]]) {
            button.type = 'button';
            button.className = 'fz-btn fz-btn--secondary fz-btn--sm';
            button.setAttribute('aria-label', label);
            button.title = label;
            button.textContent = symbol;
            button.addEventListener('click', () => show(current + offset));
        }
        select.addEventListener('change', () => show(Number(select.value)));
        controls.append(previous, select, next);
        pager.append(summary, controls);

        function show(page) {
            current = Math.max(1, Math.min(totalPages, page));
            const start = (current - 1) * pageSize;
            const end = Math.min(start + pageSize, rows.length);
            body.replaceChildren(...rows.slice(start, end));
            summary.textContent = `${start + 1}–${end} / ${rows.length}`;
            select.value = current;
            previous.disabled = current === 1;
            next.disabled = current === totalPages;
        }

        pagers.set(container, { rows, show });
        show(Math.floor(initialIndex / pageSize) + 1);
    }

    return { makeSortable, paginate };
})();
