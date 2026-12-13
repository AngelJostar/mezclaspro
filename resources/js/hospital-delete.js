import '../css/hospital-delete.css';

function initializeHospitalDelete() {
    const dialog = document.querySelector('[data-hospital-delete-dialog]');
    if (!dialog || dialog.dataset.ready) return;
    dialog.dataset.ready = 'true';
    const form = dialog.querySelector('form');
    const error = dialog.querySelector('[data-hospital-delete-error]');
    const confirm = dialog.querySelector('[data-hospital-delete-confirm]');
    let opener, busy = false;
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-hospital-delete-open]');
        if (!button) return;
        opener = button;
        form.action = button.dataset.url;
        dialog.querySelector('[data-hospital-delete-name]').textContent = button.dataset.hospitalName;
        error.hidden = true;
        document.documentElement.classList.add('hospital-delete-open');
        dialog.showModal();
        dialog.querySelector('[data-hospital-delete-cancel]').focus();
    });
    dialog.querySelectorAll('[data-hospital-delete-close]').forEach(button => button.addEventListener('click', () => { if (!busy) dialog.close(); }));
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('close', () => { document.documentElement.classList.remove('hospital-delete-open'); opener?.focus(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        const body = new FormData(form);
        busy = true;
        error.hidden = true;
        dialog.querySelectorAll('button').forEach(button => { button.disabled = true; });
        confirm.textContent = 'Eliminando…';
        try {
            const response = await fetch(form.action, { method:'POST', body, headers:{ Accept:'application/json' } });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message
                || (response.status === 419 ? 'La sesión venció. Actualiza la página e inténtalo de nuevo.' : 'No se pudo eliminar el hospital. Inténtalo de nuevo.'));
            location.reload();
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
            busy = false;
            dialog.querySelectorAll('button').forEach(button => { button.disabled = false; });
            confirm.textContent = 'Confirmar eliminación';
        }
    });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeHospitalDelete);
else initializeHospitalDelete();
document.addEventListener('livewire:navigated', initializeHospitalDelete);
