import '../css/catalog-product-modal.css';
import '../css/catalog-barcode-editor.css';

function initBarcodeEditor() {
    const modal = document.querySelector('[data-catalog-barcode-modal]');
    if (!modal || modal.dataset.initialized) return;
    modal.dataset.initialized = 'true';
    const form = modal.querySelector('form');
    const input = form.querySelector('[data-barcode-input]');
    const error = form.querySelector('[data-barcode-error]');
    const save = form.querySelector('[data-save-barcode]');
    const closeButtons = modal.querySelectorAll('[data-close-barcode]');
    let trigger;
    let saving = false;

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-edit-barcode]');
        if (!button || button.disabled || modal.open) return;
        trigger = button;
        form.action = button.dataset.url;
        input.value = button.dataset.barcode || '';
        input.removeAttribute('aria-invalid');
        error.hidden = true;
        error.textContent = '';
        form.querySelector('[data-barcode-status]').textContent = '';
        modal.querySelector('#catalog-barcode-title').textContent = input.value ? 'Editar código de barras' : 'Agregar código de barras';
        modal.querySelector('[data-barcode-product]').textContent = button.dataset.product;
        modal.showModal();
        document.documentElement.classList.add('catalog-barcode-modal-open');
        input.focus();
        input.select();
    });

    closeButtons.forEach(button => button.addEventListener('click', () => { if (!saving) modal.close(); }));
    modal.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    modal.addEventListener('close', () => {
        document.documentElement.classList.remove('catalog-barcode-modal-open');
        trigger?.focus();
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        const body = new FormData(form);
        saving = true;
        form.querySelector('fieldset').disabled = true;
        save.disabled = true;
        save.textContent = 'Guardando...';
        closeButtons.forEach(button => { button.disabled = true; });
        error.hidden = true;
        input.removeAttribute('aria-invalid');
        try {
            const response = await fetch(form.action, { method: 'POST', body,
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !(typeof data.barcode === 'string' || data.barcode === null)) {
                const message = response.status === 419 ? 'La sesión venció. Recarga la página e intenta nuevamente.'
                    : response.status === 403 ? 'No tienes permiso para editar códigos de barras.'
                    : Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo guardar el código. Intenta nuevamente.';
                throw new Error(message);
            }
            document.querySelectorAll('[data-edit-barcode]').forEach(button => {
                if (button.dataset.url !== trigger.dataset.url) return;
                button.dataset.barcode = data.barcode || '';
                const row = button.closest('.catalog-row');
                row.querySelector('[data-catalog-barcode-value]').textContent = data.barcode || 'Sin registrar';
                row.dataset.search = `${row.dataset.searchBase} ${data.barcode || ''}`;
            });
            document.dispatchEvent(new Event('catalog-status-updated'));
            const message = document.getElementById('catalogStatusMessage');
            if (message) {
                message.textContent = data.message;
                message.dataset.error = 'false';
                message.hidden = false;
            }
            modal.close();
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
            input.setAttribute('aria-invalid', 'true');
        } finally {
            saving = false;
            form.querySelector('fieldset').disabled = false;
            save.disabled = false;
            save.textContent = 'Guardar cambios';
            closeButtons.forEach(button => { button.disabled = false; });
            if (modal.open) input.focus();
        }
    });
}

document.addEventListener('DOMContentLoaded', initBarcodeEditor);
document.addEventListener('livewire:navigated', initBarcodeEditor);
