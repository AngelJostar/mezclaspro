(() => {
    const root = document.querySelector('[data-quotation-live-refresh]');
    if (!root) return;

    const KEY = 'quotation-live-refresh-scroll';
    let signature = root.dataset.quotationLiveRefresh, busy = false, stopped = false;

    // Tras una recarga propia, vuelve al mismo punto de la tabla.
    try {
        const saved = JSON.parse(sessionStorage.getItem(KEY) || 'null');
        sessionStorage.removeItem(KEY);
        if (saved && saved.url === window.location.href) requestAnimationFrame(() => window.scrollTo(saved.x, saved.y));
    } catch {
        // Sin almacenamiento disponible: la página abre arriba.
    }

    // No interrumpe un diálogo abierto, un campo en edición ni un texto seleccionado.
    const interactionInProgress = () => document.querySelector('dialog[open]')
        || window.Swal?.isVisible?.()
        || Array.from(document.querySelectorAll('[role="dialog"][aria-modal="true"]')).some(dialog => dialog.getClientRects().length)
        || ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)
        || (window.getSelection?.().toString() ?? '') !== '';

    function stop() {
        stopped = true;
        clearInterval(timer);
    }

    async function refresh() {
        if (busy || stopped || document.hidden) return;
        if (!root.isConnected) return stop();
        busy = true;
        try {
            const response = await fetch(window.location.href, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: AbortSignal.timeout(8000),
                headers: { Accept: 'application/json', 'X-Quotation-Refresh': '1' },
            });
            if ([401, 403, 419].includes(response.status)) return stop();
            if (!response.ok) return;
            const data = await response.json();
            if (typeof data.signature !== 'string' || data.signature === signature) return;
            // Si hay algo en uso se reintenta en la siguiente consulta; la lista no se pierde.
            if (document.hidden || interactionInProgress()) return;
            signature = data.signature;
            try {
                sessionStorage.setItem(KEY, JSON.stringify({ url: window.location.href, x: window.scrollX, y: window.scrollY }));
            } catch {
                // Se recarga igual, sin conservar la posición.
            }
            window.location.reload();
        } catch {
            // Se conserva la tabla actual durante una falla temporal de red y se reintenta.
        } finally {
            busy = false;
        }
    }

    const timer = setInterval(refresh, 15000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    document.addEventListener('livewire:navigating', stop, { once: true });
})();
