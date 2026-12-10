import '../css/price-list-assignments.css';

function initializeHospitalAssignments(dialogSelector, openerSelector, isRoute = false) {
    const dialog = document.querySelector(dialogSelector);
    if (!dialog || dialog.dataset.initialized) return;
    dialog.dataset.initialized = 'true';
    const find = selector => dialog.querySelector(selector);
    const tree = find('[data-pa-tree]'), search = find('[data-pa-search]'), all = find('[data-pa-all]');
    const save = find('[data-pa-save]'), error = find('[data-pa-error]'), empty = find('[data-pa-empty]');
    const retry = find('[data-pa-retry]');
    let hospitals = new Map(), groups = [], selected = new Set(), expanded = new Set(), visible = [];
    let list, url, opener, version, busy = false, saving = false, sequence = 0;
    const unassignedLabel = isRoute ? 'Sin ruta asignada' : 'Sin lista de precios asignada';
    const selectableIds = ids => ids.filter(id => hospitals.get(id).selectable !== false);
    const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const node = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    };
    const checkbox = (label, attribute, id) => {
        const input = node('input'); input.type = 'checkbox'; input.setAttribute('aria-label', label);
        input.setAttribute(attribute, id); return input;
    };
    const changes = () => [...hospitals.values()].filter(h => selected.has(h.id) !== (h.current_list_id === list.id))
        .map(h => ({ hospital_id: h.id, expected_list_id: h.current_list_id, assigned: selected.has(h.id) }));
    function showError(message = '') { error.textContent = message; error.hidden = !message; }
    function updateSelection() {
        for (const input of tree.querySelectorAll('[data-pa-hospital]')) {
            const id = Number(input.dataset.paHospital);
            input.checked = selected.has(id);
            input.disabled = busy || hospitals.get(id).selectable === false;
        }
        for (const group of visible) {
            const input = tree.querySelector(`[data-pa-group="${group.id}"]`);
            const ids = selectableIds(group.ids);
            const count = ids.filter(id => selected.has(id)).length;
            input.checked = ids.length > 0 && count === ids.length;
            input.indeterminate = count > 0 && count < ids.length;
            input.disabled = busy || ids.length === 0;
        }
        const ids = selectableIds([...new Set(visible.flatMap(group => group.ids))]);
        const count = ids.filter(id => selected.has(id)).length;
        all.checked = ids.length > 0 && count === ids.length;
        all.indeterminate = count > 0 && count < ids.length;
        all.disabled = busy || ids.length === 0;
        find('[data-pa-count]').textContent = `${selected.size} de ${hospitals.size} hospitales seleccionados`;
        const edits = list ? changes() : [];
        const replacements = isRoute ? 0 : edits.filter(c => c.assigned && c.expected_list_id !== null).length;
        find('[data-pa-summary]').textContent = edits.length ? `${edits.length} ${edits.length === 1 ? 'cambio pendiente' : 'cambios pendientes'}${replacements ? ` · ${replacements} ${replacements === 1 ? 'reemplazo' : 'reemplazos'} de lista` : ''}.` : 'Sin cambios pendientes.';
        save.disabled = busy || edits.length === 0 || (isRoute && selected.size === 0);
        if (isRoute && selected.size === 0) find('[data-pa-summary]').textContent = 'Selecciona al menos un hospital para la ruta.';
        for (const pending of tree.querySelectorAll('[data-pa-pending]')) {
            const hospital = hospitals.get(Number(pending.dataset.paPending));
            const edited = selected.has(hospital.id) !== (hospital.current_list_id === list.id);
            pending.hidden = !edited;
            pending.textContent = edited ? (selected.has(hospital.id) ? `→ ${list.name}` : (isRoute ? '→ Retirar de esta ruta' : `→ ${unassignedLabel}`)) : '';
        }
    }
    function render() {
        const term = normalize(search.value);
        visible = groups.map(group => ({ ...group, ids: group.hospital_ids.filter(id => normalize(group.name).includes(term) || normalize(hospitals.get(id).name).includes(term)) }))
            .filter(group => !term || group.ids.length || normalize(group.name).includes(term));
        tree.replaceChildren();
        for (const group of visible) {
            const section = node('section');
            const row = node('div', 'pa-group-row'), main = node('div', 'pa-group-main');
            const check = checkbox(`Seleccionar hospitales de ${group.name}`, 'data-pa-group', group.id);
            const button = node('button', 'pa-expand'); button.type = 'button';
            const open = expanded.has(group.id) || !!term;
            button.setAttribute('aria-expanded', String(open));
            button.setAttribute('aria-controls', `pa-group-${group.id}`);
            const chevron = node('span', 'pa-chevron', open ? '−' : '+'); chevron.setAttribute('aria-hidden', 'true');
            button.append(chevron, node('span', 'pa-group-name', group.name));
            main.append(check, button); row.append(main, node('span', 'pa-group-info', `${group.hospital_ids.length} ${group.hospital_ids.length === 1 ? 'hospital' : 'hospitales'}`)); section.append(row);
            const children = node('div'); children.id = `pa-group-${group.id}`; children.hidden = !open;
            button.addEventListener('click', () => {
                children.hidden = !children.hidden; button.setAttribute('aria-expanded', String(!children.hidden));
                chevron.textContent = children.hidden ? '+' : '−';
                if (children.hidden) expanded.delete(group.id); else expanded.add(group.id);
            });
            check.addEventListener('change', () => { selectableIds(group.ids).forEach(id => check.checked ? selected.add(id) : selected.delete(id)); updateSelection(); });
            for (const id of group.ids) {
                const hospital = hospitals.get(id), hospitalRow = node('div', 'pa-hospital');
                const label = node('label'), input = checkbox(`Asignar ${hospital.name}`, 'data-pa-hospital', id);
                input.addEventListener('change', () => { input.checked ? selected.add(id) : selected.delete(id); updateSelection(); });
                label.append(input, node('span', '', hospital.name));
                const current = node('div', `pa-current${hospital.current_list_id === null ? ' is-empty' : ''}`, hospital.current_list_name || unassignedLabel);
                if (hospital.disabled_reason) current.append(node('span', 'pa-unavailable', hospital.disabled_reason));
                const pending = node('span', 'pa-pending'); pending.dataset.paPending = id; current.append(pending);
                hospitalRow.append(label, current); children.append(hospitalRow);
            }
            if (!group.ids.length) children.append(node('p', 'pa-empty', 'Sin hospitales registrados.'));
            section.append(children); tree.append(section);
        }
        empty.hidden = visible.length > 0;
        empty.textContent = 'No hay instituciones u hospitales que coincidan con la búsqueda.';
        find('[data-pa-all-label]').textContent = isRoute ? (term ? 'Seleccionar resultados disponibles' : 'Seleccionar todos los disponibles') : (term ? 'Seleccionar todos los resultados' : 'Seleccionar todo');
        updateSelection();
    }
    async function responseData(response) {
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const problem = new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo completar la operación. Intenta nuevamente.');
            problem.status = response.status; throw problem;
        }
        return data;
    }
    async function load() {
        const ticket = ++sequence;
        busy = true; showError(); retry.hidden = true; tree.replaceChildren();
        empty.hidden = false; empty.textContent = 'Cargando instituciones y hospitales…'; search.disabled = true; all.disabled = true; save.disabled = true;
        try {
            const data = await responseData(await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' }));
            if (ticket !== sequence || !dialog.open) return;
            if (isRoute) {
                data.list = data.route;
                version = data.version;
                data.hospitals = data.hospitals.map(h => ({ ...h,
                    current_list_id: h.assigned ? data.route.id : null,
                    current_list_name: h.route_names,
                }));
            }
            list = data.list; groups = data.institutions; hospitals = new Map(data.hospitals.map(h => [h.id, h]));
            selected = new Set(data.hospitals.filter(h => h.current_list_id === list.id).map(h => h.id));
            find('[data-pa-list]').textContent = `${list.name} · ${list.category}`;
            busy = false; search.disabled = false; render(); search.focus();
        } catch (problem) {
            if (ticket !== sequence || !dialog.open) return;
            busy = false; empty.hidden = true; showError(problem.message); retry.hidden = false;
        }
    }
    document.querySelectorAll(openerSelector).forEach(button => button.addEventListener('click', () => {
        opener = button; url = button.dataset.url; list = null; hospitals = new Map(); groups = []; selected = new Set(); expanded = new Set();
        search.value = ''; find('[data-pa-list]').textContent = '';
        find('[data-pa-count]').textContent = ''; find('[data-pa-summary]').textContent = 'Sin cambios pendientes.';
        dialog.showModal(); load();
    }));
    dialog.querySelectorAll('[data-pa-close]').forEach(button => button.addEventListener('click', () => { if (!saving) dialog.close(); }));
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => { sequence++; opener?.focus(); });
    search.addEventListener('input', render);
    all.addEventListener('change', () => { selectableIds(visible.flatMap(group => group.ids)).forEach(id => all.checked ? selected.add(id) : selected.delete(id)); updateSelection(); });
    retry.addEventListener('click', load);
    save.addEventListener('click', async () => {
        if (busy || !list) return;
        const edits = changes(); if (!edits.length) return;
        if (isRoute && selected.size === 0) return;
        busy = true; saving = true; showError(); retry.hidden = true;
        dialog.querySelectorAll('input,button').forEach(element => { element.disabled = true; });
        try {
            await responseData(await fetch(url, { method: 'PATCH', headers: {
                Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value || '',
            }, body: JSON.stringify(isRoute ? { hospital_ids: [...selected], version } : { changes: edits }) }));
            window.location.reload();
        } catch (problem) {
            busy = false; saving = false;
            dialog.querySelectorAll('input,button').forEach(element => { element.disabled = false; });
            showError(problem.message); retry.hidden = problem.status !== 409; updateSelection();
        }
    });
}
function initializeAssignedHospitalViewer() {
    const dialog = document.querySelector('[data-price-hospitals-dialog]');
    if (!dialog || dialog.dataset.initialized) return;
    dialog.dataset.initialized = 'true';
    let opener;
    document.querySelectorAll('[data-price-hospitals-open]').forEach(button => button.addEventListener('click', () => {
        opener = button;
        const hospitals = JSON.parse(button.dataset.hospitals);
        const content = dialog.querySelector('[data-ph-hospitals]');
        content.replaceChildren(...hospitals.map(name => {
            const item = document.createElement('li');
            item.textContent = name;
            return item;
        }));
        dialog.querySelector('[data-ph-list-name]').textContent = button.dataset.listName;
        dialog.querySelector('[data-ph-count]').textContent = `${hospitals.length} ${hospitals.length === 1 ? 'hospital asignado' : 'hospitales asignados'}`;
        dialog.querySelector('[data-ph-empty]').hidden = hospitals.length > 0;
        dialog.showModal();
        dialog.querySelector('.ph-body').scrollTop = 0;
        dialog.querySelector('[data-ph-close]').focus();
    }));
    dialog.querySelector('[data-ph-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => opener?.focus());
}
function initializePriceListDialogs() {
    initializeHospitalAssignments('[data-price-assignment-dialog]', '[data-price-assignment-open]');
    initializeHospitalAssignments('[data-route-hospital-assignment-dialog]', '[data-route-hospitals-open]', true);
    initializeAssignedHospitalViewer();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializePriceListDialogs);
else initializePriceListDialogs();
document.addEventListener('livewire:navigated', initializePriceListDialogs);
