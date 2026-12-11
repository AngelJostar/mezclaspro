import '../css/hospital-general-editor.css';

function initializeHospitalGeneralEditor() {
    const dialog = document.querySelector('[data-hospital-general-dialog]');
    if (dialog && !dialog.dataset.ready) {
        dialog.dataset.ready = 'true';
        const frame = dialog.querySelector('[data-hospital-general-frame]');
        const loading = dialog.querySelector('[data-hospital-general-loading]');
        const error = dialog.querySelector('[data-hospital-general-load-error]');
        const close = dialog.querySelector('[data-hospital-general-close]');
        let opener, url, busy = false;
        const load = () => {
            loading.hidden = false;
            error.hidden = true;
            frame.src = url;
        };
        document.querySelectorAll('[data-hospital-general-open]').forEach(link => link.addEventListener('click', event => {
            if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            const target = new URL(link.href, location.href);
            target.searchParams.set('hospital_popup', '1');
            url = target.href;
            dialog.querySelector('h2').textContent = link.dataset.title;
            frame.title = link.dataset.title;
            busy = close.disabled = false;
            document.documentElement.classList.add('hospital-general-open');
            dialog.showModal();
            load();
        }));
        frame.addEventListener('load', () => {
            if (!dialog.open || frame.src === 'about:blank') return;
            loading.hidden = true;
            try { error.hidden = !!frame.contentDocument?.querySelector('[data-hospital-general-form]'); }
            catch { error.hidden = false; }
        });
        close.addEventListener('click', () => { if (!busy) dialog.close(); });
        dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
        dialog.addEventListener('close', () => {
            frame.src = 'about:blank';
            document.documentElement.classList.remove('hospital-general-open');
            opener?.focus();
        });
        dialog.querySelector('[data-hospital-general-retry]').addEventListener('click', load);
        window.addEventListener('message', event => {
            if (!dialog.open || event.origin !== location.origin || event.source !== frame.contentWindow) return;
            const data = event.data;
            if (data?.type === 'hospital-form:busy') busy = close.disabled = data.busy === true;
            if (data?.type === 'hospital-form:close' && !busy) dialog.close();
            if (data?.type === 'hospital-form:saved') {
                const scroll = document.querySelector('[data-hospital-field-table-scroll]');
                try { sessionStorage.setItem(`hospital-field-scroll:${location.pathname}${location.search}`, String(scroll?.scrollLeft || 0)); } catch { /* Optional scroll restoration. */ }
                location.reload();
            }
        });
    }

    const form = document.querySelector('[data-hospital-general-form]');
    if (!form || form.dataset.ready) return;
    form.dataset.ready = 'true';
    const embedded = window.parent !== window && new URLSearchParams(location.search).get('hospital_popup') === '1';
    const notify = (type, data = {}) => { if (embedded) window.parent.postMessage({ type: `hospital-form:${type}`, ...data }, location.origin); };
    const save = form.querySelector('[data-hospital-general-save]');
    const error = form.querySelector('[data-hospital-general-errors]');
    let saving = false;
    document.querySelectorAll('[data-hospital-form-close]').forEach(link => link.addEventListener('click', event => {
        if (embedded || saving) event.preventDefault();
        if (!saving) notify('close');
    }));
    document.addEventListener('keydown', event => {
        if (embedded && event.key === 'Escape' && !document.querySelector('dialog[open]')) {
            event.preventDefault();
            if (!saving) notify('close');
        }
    });
    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return; // The address dialog validates the required address first.
        event.preventDefault();
        if (saving) return;
        const body = new FormData(form);
        const controls = [...form.querySelectorAll('input, select, textarea, button')].map(control => [control, control.disabled]);
        const label = save.textContent;
        saving = true;
        error.hidden = true;
        controls.forEach(([control]) => { control.disabled = true; });
        save.textContent = 'Guardando…';
        notify('busy', { busy: true });
        try {
            const response = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.redirect) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message
                || (response.status === 419 ? 'La sesión venció. Actualiza la página e inténtalo de nuevo.' : 'No se pudo guardar el hospital. Inténtalo de nuevo.'));
            if (embedded) notify('saved');
            else {
                const destination = new URL(data.redirect, location.origin);
                if (destination.origin !== location.origin) throw new Error('La dirección de regreso no es válida.');
                location.assign(destination.href);
            }
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
            error.scrollIntoView({ block: 'start', behavior: 'smooth' });
            saving = false;
            controls.forEach(([control, disabled]) => { control.disabled = disabled; });
            save.textContent = label;
            notify('busy', { busy: false });
        }
    });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeHospitalGeneralEditor);
else initializeHospitalGeneralEditor();
document.addEventListener('livewire:navigated', initializeHospitalGeneralEditor);
