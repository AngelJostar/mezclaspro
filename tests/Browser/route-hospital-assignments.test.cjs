const { test, before, after } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync, mkdirSync } = require('node:fs');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
const { buildSync } = require('esbuild');
const root = path.resolve(__dirname, '../..');
const script = buildSync({ entryPoints: [path.join(root, 'resources/js/price-list-assignments.js')], bundle: true, write: false, outdir: 'out' }).outputFiles.find(f => f.path.endsWith('.js')).text;
let browser, fixture, styles;
before(async () => {
    fixture = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['tests/Browser/fixtures/route-hospital-assignments.php'], { cwd: root, encoding: 'utf8' }));
    const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json')));
    styles = [manifest['resources/css/app.css'].file, ...(manifest['resources/js/app.js'].css || [])].map(f => readFileSync(path.join(root, 'public/build', f), 'utf8')).join('\n');
    browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
});
after(async () => { await browser?.close(); });
async function setup(width = 1440) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    const state = { requests: [], fail: false, errors: [] };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/*', async route => {
        if (new URL(route.request().url()).pathname.endsWith('/hospitales')) {
            if (route.request().method() === 'PATCH') {
                state.requests.push(route.request().postDataJSON());
                return route.fulfill(state.fail ? { status: 409, json: { message: 'La ruta cambió. Vuelve a cargar.' } } : { json: { message: 'Guardado' } });
            }
            return route.fulfill({ json: fixture.data });
        }
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${styles}</style></head><body>${fixture.html}<script>${script}</script></body></html>` });
    });
    await page.goto('http://route-hospitals.test/');
    const button = page.getByRole('button', { name: 'Editar hospitales en ruta Ruta actual', exact: true });
    await button.click();
    const dialog = page.locator('[data-route-hospital-assignment-dialog]');
    await dialog.getByRole('button', { name: 'Institución de prueba', exact: true }).waitFor();
    return { page, state, button, dialog };
}
test('route hospital button follows hospitals column and opens all institutions/hospitals on desktop and mobile', async () => {
    for (const width of [1440, 390]) {
        const { page, state, button, dialog } = await setup(width);
        try {
            assert.match((await page.locator('table thead th').allTextContents())[5], /Editar hospitales en ruta/);
            await dialog.getByRole('button', { name: 'Institución de prueba', exact: true }).click();
            await dialog.getByRole('button', { name: 'Institución adicional', exact: true }).click();
            assert.equal(await dialog.locator('[data-pa-hospital="1"]').isChecked(), true);
            assert.equal(await dialog.locator('[data-pa-hospital="2"]').isDisabled(), true);
            assert.equal(await dialog.locator('.pa-current').filter({ hasText: 'Ruta nueva · R-002' }).isVisible(), true);
            assert.equal(await dialog.getByText('Hospital inactivo sin ruta', { exact: true }).isVisible(), true);
            await dialog.locator('[data-pa-hospital="3"]').first().check();
            assert.equal(await dialog.locator('[data-pa-hospital="3"]').last().isChecked(), true);
            assert.equal(await dialog.locator('[data-pa-all]').evaluate(el => el.indeterminate), true);
            const box = await dialog.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width && box.y >= 0 && box.y + box.height <= 901);
            assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth), true);
            mkdirSync(path.join(root, 'tmp/route-hospital-assignments'), { recursive: true });
            await page.screenshot({ path: path.join(root, `tmp/route-hospital-assignments/dialog-${width}.png`) });
            await dialog.getByRole('button', { name: 'Cerrar hospitales en ruta' }).click();
            assert.equal(state.requests.length, 0);
            assert.equal(await button.evaluate(el => el === document.activeElement), true);
            assert.deepEqual(state.errors, []);
        } finally { await page.close(); }
    }
});
test('select-all skips unavailable hospitals and search retains selections before save', async () => {
    const { page, state, dialog } = await setup();
    try {
        await dialog.locator('[data-pa-search]').fill('de prueba');
        await dialog.locator('[data-pa-all]').check();
        assert.equal(await dialog.locator('[data-pa-hospital="2"]').isChecked(), false);
        await dialog.locator('[data-pa-search]').fill('sin institución');
        assert.match(await dialog.locator('[data-pa-count]').innerText(), /3 de 5/);
        await dialog.locator('[data-pa-all]').check();
        await dialog.locator('[data-pa-search]').fill('');
        assert.match(await dialog.locator('[data-pa-count]').innerText(), /4 de 5/);
        await Promise.all([page.waitForEvent('load'), dialog.getByRole('button', { name: 'Guardar cambios' }).click()]);
        assert.deepEqual(state.requests[0].hospital_ids.sort(), [1, 3, 4, 5]);
        assert.equal(state.requests[0].version, fixture.data.version);
        assert.equal('name' in state.requests[0], false);
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
test('empty routes cannot be saved; stale saves preserve draft and Escape cancels it', async () => {
    const { page, state, button, dialog } = await setup();
    try {
        await dialog.getByRole('button', { name: 'Institución de prueba', exact: true }).click();
        await dialog.locator('[data-pa-hospital="1"]').uncheck();
        assert.equal(await dialog.getByRole('button', { name: 'Guardar cambios' }).isDisabled(), true);
        await dialog.locator('[data-pa-hospital="3"]:visible').check();
        state.fail = true;
        await dialog.getByRole('button', { name: 'Guardar cambios' }).click();
        await dialog.getByText('La ruta cambió. Vuelve a cargar.').waitFor();
        assert.equal(await dialog.locator('[data-pa-hospital="3"]').first().isChecked(), true);
        assert.equal(await dialog.locator('[data-pa-hospital="2"]').isDisabled(), true);
        assert.equal(await dialog.getByRole('button', { name: 'Volver a cargar' }).isVisible(), true);
        await page.keyboard.press('Escape'); await button.click();
        await dialog.getByRole('button', { name: 'Institución de prueba', exact: true }).click();
        assert.equal(await dialog.locator('[data-pa-hospital="1"]').isChecked(), true);
        assert.equal(await dialog.locator('[data-pa-hospital="3"]').first().isChecked(), false);
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
