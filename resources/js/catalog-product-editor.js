export function initializeProductEditor(form) {
    if (!form.matches('[data-product-editor]') || form.dataset.editorReady) return;
    form.dataset.editorReady = 'true';
    const rows = form.querySelector('[data-editor-presentation-rows]');
    const template = form.querySelector('[data-editor-presentation-template]');
    const initial = JSON.parse(form.querySelector('[data-editor-presentations]').textContent);
    function renumber() {
        [...rows.children].forEach((row, index) => {
            row.querySelector('.title').textContent = `Presentación #${index + 1}`;
            row.querySelectorAll('[data-field]').forEach(field => {
                field.name = `presentations[${index}][${field.dataset.field}]`;
            });
            const field = row.querySelector('[data-barcode-field]');
            const input = field.querySelector('[data-barcode-input]');
            const status = field.querySelector('[data-barcode-status]');
            input.id = `edit-${form.dataset.productEditor}-barcode-${index}`;
            field.querySelector('label').htmlFor = input.id;
            status.id = `${input.id}-status`;
            input.setAttribute('aria-describedby', status.id);
            row.querySelector('.remove').disabled = rows.children.length === 1;
        });
    }
    function addPresentation(data = {}) {
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[data-field]').forEach(field => {
            const key = field.dataset.field;
            const value = data[key] ?? (key === 'is_available' ? 1 : key === 'contenido_unidad' ? 'mg' : '');
            if (field.type === 'checkbox') field.checked = Number(value) === 1;
            else if (!(field.type === 'hidden' && key === 'is_available')) field.value = value;
        });
        row.querySelector('.remove').addEventListener('click', () => {
            if (rows.children.length > 1) { row.remove(); renumber(); }
        });
        rows.append(row);
        renumber();
        return row;
    }
    (initial.length ? initial : [{}]).forEach(addPresentation);
    form.querySelector('[data-editor-add-presentation]').addEventListener('click', () => {
        const row = addPresentation();
        row.querySelector('[data-field="presentacion"], [data-field="denominacion_comercial"]')?.focus();
    });
}

function initializeEditors() {
    document.querySelectorAll('[data-product-editor]').forEach(initializeProductEditor);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeEditors);
else initializeEditors();
document.addEventListener('livewire:navigated', initializeEditors);
