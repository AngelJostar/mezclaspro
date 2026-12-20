export function initializeInventoryEntryForm(form) {
    if (!form.matches('[data-inventory-entry]') || form.dataset.entryReady) return;
    form.dataset.entryReady = 'true';
    const catalogs = JSON.parse(form.querySelector('[data-inventory-catalogs]').textContent);
    // A presentation may have several lots, but a barcode identifies the presentation.
    const presentations = [...new Map(Object.values(catalogs).flat()
        .map(row => [String(row.presentation_id), row])).values()];
    const medicine = form.querySelector('#catalog-select');
    const presentation = form.querySelector('#presentation-select');
    const barcode = form.querySelector('[data-barcode-input]');
    const message = form.querySelector('[data-barcode-match]');
    const bottles = form.querySelector('#frascos-input');
    const contents = form.querySelector('#contenido-por-frasco');
    const total = form.querySelector('#contenido-total');
    let timer;
    const codeOf = row => String(row?.barcode ?? '').trim();
    const selected = () => presentations.find(row => String(row.presentation_id) === presentation.value);

    function updateAmounts() {
        const row = selected();
        const value = Number(row?.contenido_valor) || 0;
        const unit = row?.contenido_unidad ?? '';
        contents.value = value ? `${value} ${unit}` : '';
        total.value = value ? `${((Number(bottles.value) || 0) * value).toFixed(2)} ${unit}` : '';
    }
    function showMessage(text = '', error = false) {
        message.textContent = text;
        message.dataset.error = String(error);
    }
    function loadPresentations(rows, selectedId = '') {
        presentation.replaceChildren(new Option('Seleccionar...', ''));
        for (const row of rows) {
            const label = [row.denominacion, row.presentacion, row.marca, row.fabricante,
                row.contenido_valor ? `${row.contenido_valor} ${row.contenido_unidad ?? ''}` : ''].filter(Boolean).join(' · ');
            presentation.add(new Option(label, String(row.presentation_id)));
        }
        presentation.value = String(selectedId);
        updateAmounts();
    }
    function lookupBarcode() {
        clearTimeout(timer);
        const code = barcode.value.trim();
        barcode.setCustomValidity('');
        if (!code) { showMessage(); return; }
        const matches = presentations.filter(row => codeOf(row) === code);
        if (matches.length === 1) {
            const row = matches[0];
            medicine.value = String(row.catalog_id);
            loadPresentations(presentations.filter(item => item.catalog_id === row.catalog_id), row.presentation_id);
            showMessage(`Producto encontrado: ${row.denominacion} · ${row.presentacion}${row.marca ? ' · ' + row.marca : ''}.`);
        } else {
            medicine.value = '';
            loadPresentations(matches);
            const text = matches.length
                ? 'Este código corresponde a varias presentaciones. Selecciona la correcta en Presentación.'
                : 'Este código de barras no está asociado a ningún producto del catálogo de este inventario. Regístralo en el catálogo para buscarlo por código.';
            if (!matches.length) barcode.setCustomValidity(text);
            showMessage(text, !matches.length);
        }
    }
    barcode.addEventListener('input', () => {
        clearTimeout(timer);
        medicine.value = '';
        loadPresentations([]);
        showMessage();
        barcode.setCustomValidity(barcode.value.trim() ? 'Espera a que se identifique el código de barras.' : '');
        timer = setTimeout(lookupBarcode, 250);
    });
    barcode.addEventListener('change', lookupBarcode);
    barcode.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); lookupBarcode(); }
    });
    medicine.addEventListener('change', () => {
        clearTimeout(timer);
        barcode.value = '';
        barcode.setCustomValidity('');
        showMessage();
        loadPresentations(presentations.filter(row => String(row.catalog_id) === medicine.value));
    });
    presentation.addEventListener('change', () => {
        clearTimeout(timer);
        const row = selected();
        barcode.value = codeOf(row);
        barcode.setCustomValidity('');
        if (row) medicine.value = String(row.catalog_id);
        showMessage();
        updateAmounts();
    });
    bottles.addEventListener('input', updateAmounts);
    const initial = presentations.find(row => String(row.presentation_id) === form.dataset.selectedPresentation);
    if (barcode.value) {
        lookupBarcode();
        if (initial && Array.from(presentation.options).some(option => option.value === String(initial.presentation_id))
            && codeOf(initial) === barcode.value.trim()) {
            presentation.value = String(initial.presentation_id);
            medicine.value = String(initial.catalog_id);
            updateAmounts();
        }
    } else if (initial) {
        medicine.value = String(initial.catalog_id);
        loadPresentations(presentations.filter(row => row.catalog_id === initial.catalog_id), initial.presentation_id);
        barcode.value = codeOf(initial);
    }
}

function initializeEntryForms() {
    document.querySelectorAll('[data-inventory-entry]').forEach(initializeInventoryEntryForm);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeEntryForms);
else initializeEntryForms();
document.addEventListener('livewire:navigated', initializeEntryForms);
