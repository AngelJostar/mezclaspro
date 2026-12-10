const { test, before, after } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync, mkdirSync } = require('node:fs');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { chromium } = require('playwright');
const { buildSync } = require('esbuild');
const root = path.resolve(__dirname, '../..');
const source = buildSync({ entryPoints: [path.join(root, 'resources/js/hospital-address.js')], bundle: true, write: false, format: 'iife' }).outputFiles[0].text;
let browser, fixture;
before(async () => {
    fixture = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', ['tests/Browser/fixtures/hospital-address.php'], { cwd: root, encoding: 'utf8' }));
    browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
});
after(async () => { await browser?.close(); });
async function setup(mode, width) {
    const page = await browser.newPage({ viewport: { width, height: 850 } });
    const state = { patches: [], failure: false, errors: [] };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/*', async route => {
        if (new URL(route.request().url()).pathname.endsWith('/address')) {
            if (route.request().method() === 'PATCH') {
                state.patches.push(route.request().postDataJSON());
                return route.fulfill(state.failure ? { status: 422, json: { errors: { street: ['Revisa la calle.'] } } } : { json: { message: 'Guardado' } });
            }
            return route.fulfill({ json: fixture.address });
        }
        // Render actual Blade with the compiled application stylesheet.
        const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json')));
        const css = [manifest['resources/css/app.css'].file, ...(manifest['resources/js/app.js'].css || [])].map(f => readFileSync(path.join(root, 'public/build', f), 'utf8')).join('\n');
        await route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${css}</style></head><body>${fixture[mode]}<script>${source}</script></body></html>` });
    });
    await page.goto('http://hospital-address.test/');
    return { page, state };
}
async function fill(dialog) {
    for (const [key, value] of Object.entries({ street: 'Avenida Salud', exterior_number: '120-B', interior_number: '4', municipality: 'Benito Juárez', state: 'Ciudad de México', postal_code: '01234' })) {
        await dialog.locator(`[data-address-field="${key}"]`).fill(value);
    }
}
test('creation opens address popup and commits only on apply; cancel discards changes', async () => {
    for (const width of [1366, 390]) {
        const { page, state } = await setup('create', width);
        try {
            const dialog = page.locator('[data-hospital-address-dialog]');
            await dialog.waitFor({ state: 'visible' });
            await dialog.getByRole('button', { name: 'Usar dirección' }).click();
            assert.equal(await dialog.isVisible(), true);
            await fill(dialog);
            const box = await dialog.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width && box.y >= 0 && box.y + box.height <= 851);
            mkdirSync(path.join(root, 'tmp/hospital-address'), { recursive: true });
            await page.screenshot({ path: path.join(root, `tmp/hospital-address/popup-${width}.png`) });
            await dialog.getByRole('button', { name: 'Usar dirección' }).click();
            assert.equal(await page.locator('[name="postal_code"]').inputValue(), '01234');
            assert.match(await page.locator('[data-address-preview]').textContent(), /Avenida Salud 120-B Int\. 4/);
            await page.getByRole('button', { name: 'Capturar dirección' }).click();
            await dialog.locator('[data-address-field="street"]').fill('No guardar');
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('[name="street"]').inputValue(), 'Avenida Salud');
            assert.equal(await page.locator('[data-address-open]').evaluate(el => el === document.activeElement), true);
            assert.deepEqual(state.errors, []);
        } finally { await page.close(); }
    }
});
test('table editor preserves a draft on error and saves only address fields', async () => {
    const { page, state } = await setup('list', 1366);
    try {
        await page.locator('[data-hospital-address-edit]').click();
        const dialog = page.locator('[data-hospital-address-dialog]');
        await page.waitForFunction(() => !document.querySelector('[data-address-save]').disabled);
        assert.match(await dialog.locator('[data-address-previous]').textContent(), /Direccion de prueba/);
        await fill(dialog);
        state.failure = true;
        await dialog.getByRole('button', { name: 'Guardar dirección' }).click();
        await dialog.getByText('Revisa la calle.').waitFor();
        assert.equal(await dialog.locator('[data-address-field="street"]').inputValue(), 'Avenida Salud');
        state.failure = false;
        await Promise.all([page.waitForEvent('load'), dialog.getByRole('button', { name: 'Guardar dirección' }).click()]);
        assert.equal(state.patches.length, 2);
        assert.equal(state.patches[1].version, fixture.address.version);
        assert.equal(state.patches[1].postal_code, '01234');
        assert.equal('name' in state.patches[1], false);
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
