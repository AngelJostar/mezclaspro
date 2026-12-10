function initializeHospitalAddress() {
    const dialog = document.querySelector('[data-hospital-address-dialog]');
    if (!dialog || dialog.dataset.initialized) return;
    dialog.dataset.initialized = 'true';
    const inputs = [...dialog.querySelectorAll('[data-address-field]')];
    const save = dialog.querySelector('[data-address-save]');
    const error = dialog.querySelector('[data-address-error]');
    const previous = dialog.querySelector('[data-address-previous]');
    const retry = dialog.querySelector('[data-address-retry]');
    let owner, opener, url, version, busy = false, saving = false, requestId = 0;
    const values = () => Object.fromEntries(inputs.map(input => [input.dataset.addressField, input.value.trim()]));
    const showError = message => { error.textContent = message; error.hidden = !message; };
    const format = v => [
        [v.street, v.exterior_number, v.interior_number ? `Int. ${v.interior_number}` : ''].filter(Boolean).join(' '),
        v.neighborhood, v.municipality, v.state, v.postal_code ? `C.P. ${v.postal_code}` : '', v.country,
    ].filter(Boolean).join(', ');
    const readOwner = element => Object.fromEntries([...element.querySelectorAll('[data-address-value]')].map(input => [input.dataset.addressValue, input.value]));
    function populate(data = {}) {
        inputs.forEach(input => { input.value = data[input.dataset.addressField] || (input.dataset.addressField === 'country' ? 'México' : ''); });
    }
    function lock(locked) {
        busy = locked;
        save.disabled = locked;
        inputs.forEach(input => { input.disabled = locked; });
    }
    async function responseData(response) {
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo completar la operación. Intenta nuevamente.');
        return data;
    }
    async function load() {
        const id = ++requestId;
        lock(true); showError(''); retry.hidden = true;
        try {
            const data = await responseData(await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' }));
            if (id !== requestId || !dialog.open) return;
            populate(data.address); version = data.version;
            dialog.querySelector('[data-address-hospital]').textContent = data.hospital;
            previous.textContent = data.previous_address ? `Dirección registrada: ${data.previous_address}` : '';
            previous.hidden = !data.previous_address || !!data.address.street;
            lock(false); inputs[0].focus();
        } catch (e) {
            if (id !== requestId || !dialog.open) return;
            busy = false; showError(e.message); retry.hidden = false;
        }
    }
    function open(button, element = null) {
        owner = element; opener = button; url = element ? null : button.dataset.url; version = null;
        showError(''); retry.hidden = true; previous.hidden = true;
        populate(element ? readOwner(element) : {});
        dialog.querySelector('[data-address-hospital]').textContent = '';
        dialog.querySelector('[data-address-note]').textContent = element
            ? 'La dirección se guardará al guardar el hospital. El número interior es opcional.'
            : 'Los campos con * son obligatorios. El número interior es opcional.';
        save.textContent = element ? 'Usar dirección' : 'Guardar dirección';
        lock(false); dialog.showModal();
        if (url) load(); else {
            const old = element.querySelector('[data-address-preview]').textContent;
            if (!readOwner(element).street && !old.includes('Registra la dirección')) {
                previous.textContent = `Dirección registrada: ${old}`; previous.hidden = false;
            }
            inputs[0].focus();
        }
    }
    document.querySelectorAll('[data-hospital-address-input]').forEach(element => {
        const button = element.querySelector('[data-address-open]');
        button.addEventListener('click', () => open(button, element));
        const data = readOwner(element);
        if (data.street) element.querySelector('[data-address-preview]').textContent = format(data);
        element.closest('form')?.addEventListener('submit', event => {
            const current = readOwner(element);
            if (element.dataset.required === 'true' && ['street', 'exterior_number', 'municipality', 'state', 'postal_code'].some(field => !current[field]?.trim())) {
                event.preventDefault(); open(button, element); showError('Completa la dirección antes de guardar el hospital.');
            }
        });
        if (element.dataset.autoOpen === 'true') open(button, element);
    });
    document.querySelectorAll('[data-hospital-address-edit]').forEach(button => button.addEventListener('click', () => open(button)));
    dialog.querySelectorAll('[data-address-close]').forEach(button => button.addEventListener('click', () => { if (!saving) dialog.close(); }));
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => { requestId++; opener?.focus(); });
    retry.addEventListener('click', load);
    dialog.addEventListener('keydown', event => { if (event.key === 'Enter' && event.target.matches('input')) { event.preventDefault(); save.click(); } });
    save.addEventListener('click', async () => {
        if (busy) return;
        inputs.forEach(input => { input.value = input.value.trim(); });
        if (!inputs.every(input => input.reportValidity())) return;
        const data = values(); showError('');
        if (owner) {
            owner.querySelectorAll('[data-address-value]').forEach(input => { input.value = data[input.dataset.addressValue]; });
            owner.querySelector('[data-address-changed]').value = '1';
            owner.querySelector('[data-address-preview]').textContent = format(data);
            dialog.close(); return;
        }
        saving = true; lock(true);
        try {
            await responseData(await fetch(url, {
                method: 'PATCH', headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || document.querySelector('input[name="_token"]')?.value || '' },
                body: JSON.stringify({ ...data, version }),
            }));
            window.location.reload();
        } catch (e) { saving = false; lock(false); showError(e.message); }
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeHospitalAddress);
else initializeHospitalAddress();
document.addEventListener('livewire:navigated', initializeHospitalAddress);
