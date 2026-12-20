function updateRows(body, html) {
    const incoming = document.createElement('tbody');
    incoming.innerHTML = html;
    const rows = Array.from(incoming.rows);
    if (!rows.length || rows.some(row => !row.dataset.preparationKey)) return false;

    const current = new Map(Array.from(body.rows, row => [row.dataset.preparationKey, row]));
    const nextKeys = new Set(rows.map(row => row.dataset.preparationKey));
    for (const [key, row] of current) {
        if (!nextKeys.has(key)) row.remove();
    }

    let position = body.firstElementChild;
    for (const next of rows) {
        const row = current.get(next.dataset.preparationKey) || next;
        if (row !== next) {
            if (next.dataset.mixtureContext !== undefined) {
                row.dataset.mixtureContext = next.dataset.mixtureContext;
            }

            if (row.cells.length !== next.cells.length) row.replaceChildren(...next.cells);
            Array.from(next.cells).forEach((cell, index) => {
                const previous = row.cells[index];
                // The messaging poll owns this cell's unread count and buttons.
                if (previous.querySelector('[data-mixture-message-key]')) return;

                const details = cell.querySelector('details');
                if (details) details.open = Boolean(previous.querySelector('details[open]'));
                if (!previous.isEqualNode(cell)) previous.replaceWith(cell);
            });
        }

        if (row !== position) body.insertBefore(row, position);
        position = row.nextElementSibling;
    }

    document.dispatchEvent(new Event('preparation:rows-updated'));
    document.dispatchEvent(new Event('mixture-messages:refresh'));
    return true;
}

let stopRefresh;

function initializePreparationRefresh() {
    stopRefresh?.();
    const body = document.querySelector('[data-preparation-rows]');
    if (!body) return;

    const controller = new AbortController();
    const { signal } = controller;
    let busy = false;
    let etag;
    const interactionInProgress = () => document.querySelector('dialog[open]')
        || window.Swal?.isVisible()
        || Array.from(document.querySelectorAll('[role="dialog"][aria-modal="true"]'))
            .some(dialog => dialog.getClientRects().length);

    async function refresh() {
        if (signal.aborted || busy || document.hidden || interactionInProgress()) return;

        busy = true;
        try {
            const response = await fetch(window.location.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                signal,
                headers: { 'X-Preparation-Refresh': '1', ...(etag ? { 'If-None-Match': etag } : {}) },
            });
            if (!response.ok || response.headers.get('X-Preparation-Snapshot') !== '1') return;

            const html = await response.text();
            if (signal.aborted || !body.isConnected || document.hidden || interactionInProgress()) return;
            if (updateRows(body, html)) etag = response.headers.get('ETag');
        } catch {
            // Keep the current table during a network interruption and retry at the next interval.
        } finally {
            busy = false;
        }
    }

    const timer = window.setInterval(refresh, 20000);
    stopRefresh = () => {
        window.clearInterval(timer);
        controller.abort();
        stopRefresh = null;
    };
    document.addEventListener('visibilitychange', refresh, { signal });
    document.addEventListener('preparation:refresh', refresh, { signal });
    document.addEventListener('livewire:navigating', stopRefresh, { once: true, signal });
    window.addEventListener('nutricional-inspeccionada', refresh, { signal });
    window.addEventListener('mezcla-inspeccionada', refresh, { signal });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializePreparationRefresh);
else initializePreparationRefresh();
document.addEventListener('livewire:navigated', initializePreparationRefresh);
