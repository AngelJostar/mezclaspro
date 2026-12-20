// Ejecutar en la pestaña de Contratos de Gobierno de SAS de producción.
(() => {
    const frames = [...document.querySelectorAll('iframe')];
    const embedded = frames.find((frame) => {
        const url = new URL(frame.src, window.location.href);
        return url.origin === window.location.origin && url.pathname.endsWith('/contratos-gobierno/panel');
    });
    const page = embedded?.contentWindow ?? window;
    const module = [...page.document.scripts].some((script) =>
        script.src && new URL(script.src, page.location.href).pathname.endsWith('/modules/contratos-gobierno/app.js'));
    if (!module || page.GOVERNMENT_CATALOG_CONFIG?.stateUrl) {
        throw new Error('Abre Contratos de Gobierno en SAS de producción y espera a que cargue.');
    }
    const raw = page.localStorage.getItem('suministro-control:supply-orders:v1');
    if (!raw) {
        console.info('Este perfil no tiene un estado guardado de Contratos de Gobierno en SAS.');
        return;
    }
    const data = JSON.parse(raw);
    if (!data || typeof data !== 'object' || Array.isArray(data)) {
        throw new Error('El estado de Contratos de Gobierno no tiene un formato válido.');
    }
    const forbidden = new Set(['password', 'plainpassword', 'confirmpassword', 'remembertoken', 'accesstoken',
        'sessiontoken', 'secret', 'privatekey', 'constructor', 'prototype', 'proto']);
    const json = JSON.stringify({
        origen: 'estado del navegador de SAS',
        sitio: page.location.origin,
        data
    }, (key, value) => forbidden.has(key.replace(/[^a-z0-9]/gi, '').toLowerCase()) ? undefined : value, 2);
    const url = URL.createObjectURL(new Blob([json], { type: 'application/json' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = 'sas-gobierno-estado-navegador.json';
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 2000);
    console.info('Se descargó una copia local del estado de Contratos de Gobierno.');
})();
