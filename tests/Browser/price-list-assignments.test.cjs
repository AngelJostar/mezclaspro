const { test, before, after } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync, mkdirSync } = require('node:fs');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
const { buildSync } = require('esbuild');
const root = path.resolve(__dirname, '../..');
const bundle = buildSync({ entryPoints: [path.join(root, 'resources/js/price-list-assignments.js')], bundle: true, write: false, outdir: 'out' });
const script = bundle.outputFiles.find(f => f.path.endsWith('.js')).text;
let browser, fixture, styles;
before(async () => {
    fixture = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['tests/Browser/fixtures/price-list-assignments.php'], { cwd: root, encoding: 'utf8' }));
    const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json')));
    styles = [manifest['resources/css/app.css'].file, ...(manifest['resources/js/app.js'].css || [])].map(f => readFileSync(path.join(root, 'public/build', f), 'utf8')).join('\n');
    browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
});
after(async () => { await browser?.close(); });
async function setup(width = 1366) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    const state = { data: structuredClone(fixture.data), requests: [], fail: false, errors: [] };
    page.on('pageerror', error => state.errors.push(error.message));
    await page.route('**/*', async route => {
        if (new URL(route.request().url()).pathname.endsWith('/asignaciones')) {
            if (route.request().method() === 'PATCH') {
                const body = route.request().postDataJSON(); state.requests.push(body);
                if (state.fail) return route.fulfill({ status: 409, json: { message: 'La asignación cambió. Vuelve a cargar.' } });
                for (const change of body.changes) {
                    const hospital = state.data.hospitals.find(h => h.id === change.hospital_id);
                    hospital.current_list_id = change.assigned ? 1 : null;
                    hospital.current_list_name = change.assigned ? state.data.list.name : null;
                }
                return route.fulfill({ json: { message: 'Asignaciones guardadas.' } });
            }
            return route.fulfill({ json: state.data });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${styles}</style></head><body>${fixture.html}<script>${script}</script></body></html>` });
    });
    await page.goto('http://price-lists.test/');
    const open = page.locator('[data-price-assignment-open][data-url$="/oncologicos/listas/1/asignaciones"]');
    await open.click();
    const dialog = page.locator('[data-price-assignment-dialog]');
    await dialog.getByRole('button', { name: 'Institución Norte', exact: true }).waitFor();
    return { page, state, open, dialog };
}
test('blue assignment buttons open expandable institutions, existing lists and unassigned hospitals on desktop/mobile', async () => {
    for (const width of [1366, 390]) {
        const { page, state, open, dialog } = await setup(width);
        try {
            assert.equal(await open.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(48, 60, 122)');
            await dialog.getByRole('button', { name: 'Institución Norte', exact: true }).click();
            await dialog.getByRole('button', { name: 'Institución Sur', exact: true }).click();
            assert.equal(await dialog.getByText('Oncológicos 2', { exact: true }).isVisible(), true);
            assert.ok((await dialog.getByText('Sin lista de precios asignada', { exact: true }).count()) >= 2);
            await dialog.locator('[data-pa-hospital="3"]').first().check();
            assert.equal(await dialog.locator('[data-pa-hospital="3"]').last().isChecked(), true);
            assert.equal(await dialog.locator('[data-pa-group="1"]').evaluate(el => el.indeterminate), true);
            const box = await dialog.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width && box.y >= 0 && box.y + box.height <= 901);
            assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth), true);
            assert.equal(await dialog.locator('[data-pa-all]').evaluate(el => el.getBoundingClientRect().height), 17);
            mkdirSync(path.join(root, 'tmp/price-list-assignments'), { recursive: true });
            await page.screenshot({ path: path.join(root, `tmp/price-list-assignments/dialog-${width}.png`) });
            await dialog.getByRole('button', { name: 'Cancelar', exact: true }).click();
            assert.equal(state.requests.length, 0);
            assert.equal(await open.evaluate(el => document.activeElement === el), true);
            assert.deepEqual(state.errors, []);
        } finally { await page.close(); }
    }
});
test('search preserves selection, group/all selection includes already assigned hospitals and saves only changes', async () => {
    const { page, state, dialog } = await setup();
    try {
        const search = dialog.locator('[data-pa-search]');
        await search.fill('norte');
        await dialog.locator('[data-pa-all]').check();
        await search.fill('independiente');
        assert.match(await dialog.locator('[data-pa-count]').innerText(), /3 de 4/);
        await search.fill('');
        assert.equal(await dialog.locator('[data-pa-all]').evaluate(el => el.indeterminate), true);
        await dialog.locator('[data-pa-all]').check();
        assert.match(await dialog.locator('[data-pa-summary]').innerText(), /3 cambios pendientes · 1 reemplazo de lista/);
        await Promise.all([page.waitForEvent('load'), dialog.getByRole('button', { name: 'Guardar cambios' }).click()]);
        assert.equal(state.requests.length, 1);
        assert.deepEqual(state.requests[0].changes.map(c => c.hospital_id).sort(), [2, 3, 4]);
        assert.equal(state.requests[0].changes.find(c => c.hospital_id === 2).expected_list_id, 2);
        assert.equal(state.requests[0].changes.find(c => c.hospital_id === 3).expected_list_id, null);
        await page.locator('[data-price-assignment-open][data-url$="/oncologicos/listas/1/asignaciones"]').click();
        await page.getByText('4 de 4 hospitales seleccionados').waitFor();
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
test('failed save keeps the popup and draft; cancelling and reopening restores persisted assignments', async () => {
    const { page, state, open, dialog } = await setup();
    try {
        await dialog.getByRole('button', { name: 'Institución Norte', exact: true }).click();
        await dialog.locator('[data-pa-hospital="1"]').uncheck();
        state.fail = true;
        await dialog.getByRole('button', { name: 'Guardar cambios' }).click();
        await dialog.getByText('La asignación cambió. Vuelve a cargar.').waitFor();
        assert.equal(await dialog.locator('[data-pa-hospital="1"]').isChecked(), false);
        assert.equal(await dialog.getByRole('button', { name: 'Volver a cargar' }).isVisible(), true);
        assert.deepEqual(state.requests[0].changes, [{ hospital_id: 1, expected_list_id: 1, assigned: false }]);
        await page.keyboard.press('Escape'); await open.click();
        await dialog.getByRole('button', { name: 'Institución Norte', exact: true }).click();
        assert.equal(await dialog.locator('[data-pa-hospital="1"]').isChecked(), true);
        assert.equal(await dialog.getByRole('button', { name: 'Guardar cambios' }).isDisabled(), true);
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
