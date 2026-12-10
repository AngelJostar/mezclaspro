import '../css/catalog-product-modal.css';
import { initializeInventoryEntryForm } from './inventory-entry';
import { initializeProductEditor } from './catalog-product-editor';

function initializeProductModal() {
    const modal = document.querySelector('[data-product-modal]');
    if (!modal || modal.dataset.ready) return;
    modal.dataset.ready = 'true';
    const host = modal.querySelector('[data-product-form-host]');
    const loading = modal.querySelector('[data-product-loading]');
    const loadError = modal.querySelector('[data-product-load-error]');
    const title = modal.querySelector('.product-modal-header h2');
    const description = modal.querySelector('.product-modal-header p');
    const close = modal.querySelector('.product-modal-close');
    const defaults = { title: title.textContent, description: description.textContent, close: close.getAttribute('aria-label') };
    let controller, trigger, activeUrl;
    let saving = false;

    modal.addEventListener('click', event => {
        if (event.target.closest('[data-close-product]') && !saving) modal.close();
    });
    modal.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    modal.addEventListener('close', () => {
        controller?.abort();
        host.replaceChildren();
        modal.removeAttribute('aria-busy');
        document.documentElement.classList.remove('product-modal-open');
        trigger?.focus({ preventScroll: true });
    });

    function configureForm(form) {
        const save = form.querySelector('[data-save-product]');
        const saveLabel = save.querySelector('span').textContent;
        initializeInventoryEntryForm(form);
        initializeProductEditor(form);
        const fields = form.querySelector('[data-product-fields]');
        const errors = form.querySelector('[data-product-errors]');
        const showErrors = (message, fieldErrors = {}) => {
            errors.replaceChildren();
            const heading = document.createElement('p');
            heading.textContent = message;
            errors.append(heading);
            const list = document.createElement('ul');
            for (const [name, messages] of Object.entries(fieldErrors)) {
                const fieldName = name.replace(/\.([^.]+)/g, '[$1]');
                const field = form.elements.namedItem(fieldName);
                field?.setAttribute?.('aria-invalid', 'true');
                const item = document.createElement('li');
                item.textContent = messages.join(' ');
                list.append(item);
            }
            errors.append(list);
            errors.hidden = false;
            errors.focus();
        };
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (saving || !form.reportValidity()) return;
            errors.hidden = true;
            form.querySelectorAll('[aria-invalid]').forEach(field => field.removeAttribute('aria-invalid'));
            const body = new FormData(form);
            saving = true;
            fields.disabled = true;
            save.disabled = true;
            modal.setAttribute('aria-busy', 'true');
            modal.querySelectorAll('[data-close-product]').forEach(button => { button.disabled = true; });
            save.querySelector('span').textContent = 'Guardando...';
            let saved = false;
            try {
                const response = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
                if (response.status === 422) {
                    const data = await response.json();
                    showErrors('Revisa la información capturada.', data.errors);
                    return;
                }
                if ([401, 419].includes(response.status) || response.redirected) {
                    throw new Error('Tu sesión ha caducado. Recarga la página para continuar.');
                }
                if (!response.ok) throw new Error('No se pudo confirmar el guardado. Revisa el listado antes de intentar de nuevo.');
                const data = await response.json();
                const destination = new URL(data.redirect, window.location.href);
                if (destination.origin !== window.location.origin) throw new Error('No se pudo abrir el listado.');
                saved = true;
                window.location.assign(destination.href);
            } catch (error) {
                showErrors(error.message);
            } finally {
                if (!saved) {
                    saving = false;
                    fields.disabled = false;
                    save.disabled = false;
                    modal.removeAttribute('aria-busy');
                    modal.querySelectorAll('[data-close-product]').forEach(button => { button.disabled = false; });
                    save.querySelector('span').textContent = saveLabel;
                }
            }
        });
    }

    async function loadForm() {
        controller?.abort();
        const request = new AbortController();
        controller = request;
        host.replaceChildren();
        loading.hidden = false;
        loadError.hidden = true;
        modal.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(activeUrl, { headers: { Accept: 'text/html' }, signal: request.signal });
            if (!response.ok || response.redirected) throw new Error('load');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const form = page.querySelector('[data-new-product-form], [data-product-editor-form]');
            if (!form || request.signal.aborted) throw new Error('load');
            host.replaceChildren(form);
            configureForm(form);
            if (form.dataset.modalTitle) title.textContent = form.dataset.modalTitle;
            if (form.dataset.modalDescription) description.textContent = form.dataset.modalDescription;
            form.elements.namedItem('generic_description')?.focus();
            form.querySelector('#catalog-select')?.focus();
            if (form.matches('[data-product-editor]')) {
                const row = [...form.querySelectorAll('.presentation-row')].find(item =>
                    item.querySelector('[data-field="id"]').value === form.dataset.selectedPresentation);
                (row?.querySelector('[data-barcode-input]') ?? form.querySelector('input:not([type="hidden"])'))?.focus();
            }
        } catch (error) {
            if (!request.signal.aborted) loadError.hidden = false;
        } finally {
            if (!request.signal.aborted) { loading.hidden = true; modal.removeAttribute('aria-busy'); }
        }
    }
    modal.querySelector('[data-product-retry]').addEventListener('click', loadForm);
    const onClick = event => {
        const link = event.target.closest('a[data-new-product="true"], a[data-edit-product="true"]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || modal.open) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) return;
        event.preventDefault();
        url.searchParams.set('modal', '1');
        if (link.dataset.returnCategory) url.searchParams.set('return_category', link.dataset.returnCategory);
        const editing = link.dataset.editProduct === 'true';
        title.textContent = editing ? 'Editar producto' : defaults.title;
        description.textContent = editing ? 'Actualiza los datos y las presentaciones del producto.' : defaults.description;
        close.setAttribute('aria-label', editing ? 'Cerrar edición de producto' : defaults.close);
        activeUrl = url.href;
        trigger = link;
        modal.showModal();
        document.documentElement.classList.add('product-modal-open');
        loadForm();
    };
    document.addEventListener('click', onClick);
    document.addEventListener('livewire:navigating', () => {
        controller?.abort();
        if (modal.open) modal.close();
        document.removeEventListener('click', onClick);
    }, { once: true });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeProductModal);
else initializeProductModal();
document.addEventListener('livewire:navigated', initializeProductModal);
