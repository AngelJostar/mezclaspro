// Ejecutar como fragmento de DevTools en Recursos Humanos de SAS.
// Lee el navegador y descarga un JSON local.
(async function exportarRecursosHumanos() {
    const frame = document.querySelector('iframe[data-human-resources-frame]');
    const page = frame?.contentWindow ?? window;
    const address = new URL(page.location.href);
    const appScript = [...page.document.scripts].find((script) => {
        if (!script.src) return false;
        const url = new URL(script.src);
        return url.origin === address.origin && url.pathname.endsWith('/hr-suite/assets/js/app.js');
    });
    if (!appScript || page.HR_SUITE_CONFIG?.embedded !== true || page.HR_SUITE_CONFIG?.stateUrl) {
        throw new Error('Abre Recursos Humanos → Empleados en SAS y espera a que aparezca el listado.');
    }

    const keys = ['hr-suite-mexico-state-v1', 'hr-suite-mexico-training-v1'];
    const read = (key) => {
        const value = page.localStorage.getItem(key);
        if (value === null) return null;
        const parsed = JSON.parse(value);
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
            throw new Error('La copia del navegador no tiene un formato válido. Conserva este perfil para revisarla.');
        }
        return parsed;
    };

    const saved = read(keys[0]);
    const training = read(keys[1]);
    const data = saved?.data;
    if (data && (typeof data !== 'object' || Array.isArray(data))) {
        throw new Error('Los registros guardados de RH no tienen un formato válido.');
    }

    function download(records, filename, source) {
        const blocked = new Set([
            'password', 'plainpassword', 'passwordconfirmation', 'remembertoken', 'accesstoken',
            'sessiontoken', 'secret', 'privatekey', 'biometricmedia', 'fingerprinttemplate',
            'constructor', 'prototype', 'proto',
        ]);
        const body = JSON.stringify({
            origen: source,
            sitio: address.origin,
            exportado_en: new Date().toISOString(),
            data: records,
        }, (key, value) => blocked.has(key.replace(/[^a-z0-9]/gi, '').toLowerCase()) ? undefined : value, 2);
        const url = URL.createObjectURL(new Blob([body], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1500);
    }

    function counts(records) {
        return Object.fromEntries(Object.entries(records)
            .filter(([, rows]) => Array.isArray(rows))
            .map(([collection, rows]) => [collection, rows.length]));
    }

    if (data) {
        download(data, 'sas-rh-guardado-en-navegador.json', 'localStorage de SAS');
        console.table(counts(data));
        console.info('Se descargó el contenido guardado. Revisa si incluye datos de ejemplo antes de importarlo.');
    } else {
        const url = new URL('./data.js', appScript.src);
        const { createInitialData } = await import(url.href);
        const initial = createInitialData();
        console.table(counts(initial));
        console.info('No hay una copia de RH guardada. Estos conteos corresponden al catálogo precargado del código de SAS.');
        if (window.confirm('El navegador no tiene cambios guardados. ¿Descargar un inventario del catálogo precargado solo para que lo revises?')) {
            download(initial, 'sas-rh-precargado-REVISAR.json', 'catálogo precargado del código de SAS; revisar antes de importar');
        }
    }

    if (Array.isArray(training?.programs) || Array.isArray(training?.assignments)) {
        const trainingData = { programs: training.programs ?? [], assignments: training.assignments ?? [] };
        if (trainingData.programs.length || trainingData.assignments.length) {
            download(trainingData, 'sas-rh-capacitacion-guardada.json', 'capacitación guardada en localStorage de SAS');
            console.info('También hay datos de capacitación guardados.');
        }
    }
})().catch((error) => console.error(error.message));
