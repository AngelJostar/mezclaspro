(() => {
    const panel = document.querySelector('[data-live-klini-quotes]');
    if (!panel) return;

    const count = panel.querySelector('[data-live-klini-count]');
    const items = panel.querySelector('[data-live-klini-items]');
    let busy = false, stopped = false, previous;

    async function refresh() {
        if (busy || stopped || document.hidden) return;
        busy = true;
        try {
            const response = await fetch(panel.dataset.liveKliniQuotes, {
                headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(8000),
            });
            if ([401, 403, 419].includes(response.status)) {
                stopped = true;
                clearInterval(timer);
                panel.hidden = true;
                items.replaceChildren();
                return;
            }
            if (!response.ok || document.hidden) return;
            const data = await response.json();
            if (!Array.isArray(data.items) || !Number.isInteger(data.total)) return;
            const current = JSON.stringify(data);
            if (current === previous || items.contains(document.activeElement)) return;
            const rows = data.items.map(item => {
                const row = document.createElement('li');
                const link = document.createElement('a');
                const url = new URL(item.url, window.location.href);
                link.href = url.origin === window.location.origin ? url.href : '#';
                link.className = 'font-semibold text-emerald-700 hover:underline';
                link.textContent = `${item.folio} · ${item.hospital ?? 'Hospital'} · ${item.klini_folio}`;
                row.append(link);
                return row;
            });
            items.replaceChildren(...rows);
            count.textContent = data.total === 1 ? '1 solicitud pendiente de importe' : `${data.total} solicitudes pendientes de importe`;
            panel.hidden = data.total === 0;
            previous = current;
        } catch {
            // Keep the last confirmed list during temporary failures.
        } finally {
            busy = false;
        }
    }

    const timer = setInterval(refresh, 4000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    refresh();
})();
