// Genera un script local para recuperar los datos iniciales de Plazas.
const fs = require('node:fs');
const vm = require('node:vm');

const [sasFile, output] = process.argv.slice(2);
if (!sasFile || !output) {
    console.error('Uso: node preparar-plazas-sas.cjs RUTA_APP_JS_SAS RUTA_JS_DE_RECUPERACION');
    process.exit(1);
}

const source = fs.readFileSync(sasFile, 'utf8');
const end = source.search(/^const state = loadState\(\);/m);
if (end < 0) throw new Error('No se encontró el catálogo inicial de Plazas en el archivo de SAS.');
const seed = vm.runInNewContext(source.slice(0, end) + '\nseedState', { window: {}, structuredClone }, { timeout: 1500 });
const fields = {
    properties: ['managerUserId', 'localAccountingUserId'],
    organizations: ['adminUserId'],
    platformModules: [],
    tenantProfiles: ['userId'],
    units: ['tenantUserId'],
    localMarketingScreens: [],
    localMarketingPlaylists: [],
    localMarketingMaintenanceTickets: [],
};
const data = {};
for (const [name, excluded] of Object.entries(fields)) {
    if (!Array.isArray(seed[name])) throw new Error(`Falta la colección ${name}.`);
    data[name] = seed[name].map((item) => Object.fromEntries(
        Object.entries(item).filter(([field]) => !excluded.includes(field)),
    ));
    const ids = data[name].map((item) => item.id);
    if (ids.some((id) => typeof id !== 'string' || !id) || new Set(ids).size !== ids.length) {
        throw new Error(`Hay IDs ausentes o repetidos en ${name}.`);
    }
}
const properties = new Set(data.properties.map((item) => item.id));
for (const name of ['units', 'localMarketingScreens', 'localMarketingPlaylists', 'localMarketingMaintenanceTickets']) {
    if (data[name].some((record) => !properties.has(record.propertyId))) {
        throw new Error(`Existe un registro sin plaza de origen en ${name}.`);
    }
}

function restorePlazas(data) {
    const allowedHosts = ['localhost', '127.0.0.1', 'farmasoma_laravel.test'];
    if (!allowedHosts.includes(window.location.hostname)) {
        throw new Error('Abre Farmasoma local antes de ejecutar la recuperación.');
    }
    const frame = document.querySelector('iframe.plazas-module-frame');
    const panel = window.RENTAS360_PANEL ? window : frame?.contentWindow;
    const config = panel?.RENTAS360_PANEL;
    if (config?.slug !== 'plazas-superadmin' || config.authenticated !== true
        || config.roleId !== 'superadmin' || !config.canManageValidation || !/^\d+$/.test(String(config.userId))
        || !panel.location.pathname.endsWith('/administracion-plazas/panel')
        || panel.location.origin !== window.location.origin) {
        throw new Error('Abre Administración de Plazas con tu cuenta de superadministración y espera a que cargue el panel.');
    }

    const key = `farmasoma-plazas-${config.slug}-user-${config.userId}-state-v1`;
    const prior = window.localStorage.getItem(key);
    const current = prior === null ? {} : JSON.parse(prior);
    if (!current || typeof current !== 'object' || Array.isArray(current)) {
        throw new Error('El almacenamiento local de Plazas no tiene el formato esperado.');
    }
    const deleted = new Set(current.deletedPropertyIds ?? []);
    if (data.properties.some((record) => deleted.has(record.id))) {
        throw new Error('Ya hay plazas de SAS marcadas como eliminadas en Farmasoma. Revisa el estado local antes de continuar.');
    }
    const summary = {};
    for (const [name, records] of Object.entries(data)) {
        const existing = current[name] ?? [];
        if (!Array.isArray(existing)) throw new Error(`La colección local ${name} no es válida.`);
        const existingIds = new Set(existing.map((item) => item.id));
        const additions = records.filter((item) => !existingIds.has(item.id));
        current[name] = existing.concat(additions);
        summary[name] = { agregados: additions.length, presentes: records.length - additions.length };
    }
    const additions = Object.values(summary).reduce((n, section) => n + section.agregados, 0);
    if (additions > 0) {
        const backupKey = `${key}-antes-de-recuperar-sas`;
        if (prior !== null && window.localStorage.getItem(backupKey) === null) {
            window.localStorage.setItem(backupKey, prior);
        }
        window.localStorage.setItem(key, JSON.stringify(current));
    }
    console.table(summary);
    console.info(additions ? 'Datos recuperados. Recarga Administración de Plazas.' : 'Los IDs de SAS ya están en el catálogo local.');
}

fs.writeFileSync(output, `(${restorePlazas.toString()})(${JSON.stringify(data, null, 2)});\n`, { flag: 'wx' });
console.log('Colecciones preparadas:', Object.fromEntries(Object.entries(data).map(([name, rows]) => [name, rows.length])));
