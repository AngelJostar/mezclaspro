const { test, before, after } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync, mkdirSync } = require('node:fs');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { buildSync } = require('esbuild');
const { chromium } = require('playwright');
const root = path.resolve(__dirname, '../..');
const source = buildSync({ stdin: { contents: "import './resources/js/hospital-address.js'; import './resources/js/hospital-general-editor.js';", resolveDir: root },
    bundle: true, write: false, format: 'iife', loader: { '.css': 'empty' } }).outputFiles[0].text;
const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json')));
const css = [manifest['resources/css/app.css'].file, ...manifest['resources/js/app.js'].css]
    .map(file => readFileSync(path.join(root, 'public/build', file), 'utf8')).join('\n');
let browser, fixture;
before(async () => {
    fixture = JSON.parse(execFileSync('php', ['tests/Browser/fixtures/hospital-general-form.php'], { cwd: root, encoding: 'utf8' }));
    browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
});
after(async () => { await browser?.close(); });
function html(content) {
    content = content.replace(/<script\b[^>]*type="module"[^>]*>[\s\S]*?<\/script>/g, '').replace(/<link\b[^>]*>/g, '');
    if (!content.includes('<html')) content = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body>${content}</body></html>`;
    return content.replace('</head>', `<style>${css}</style></head>`).replace('</body>', `<script>${source}</script></body>`);
}
async function setup(width) {
    const page = await browser.newPage({ viewport: { width, height: 850 } });
    page.setDefaultTimeout(10000);
    const state = { posts: [], failure: false, loadFailure: false, errors: [] };
    page.on('pageerror', e => state.errors.push(e.message));
    await page.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (request.method() === 'POST') {
            const data = await new Response(request.postDataBuffer(), { headers: request.headers() }).formData();
            state.posts.push(Object.fromEntries(data.entries()));
            return route.fulfill(state.failure ? { status: 422, json: { errors: { internal_key: ['La clave interna ya existe.'] } } }
                : { json: { message: 'Guardado', redirect: fixture.url } });
        }
        const popup = url.searchParams.has('hospital_popup');
        if (popup && state.loadFailure) return route.fulfill({ status: 500, body: 'Error al cargar' });
        return route.fulfill({ contentType: 'text/html', body: html(popup ? (url.pathname.endsWith('/informacion-general') ? fixture.edit : fixture.create) : fixture.list) });
    });
    await page.goto(fixture.url+'?q=Hospital');
    return { page, state };
}
async function open(page, editing = false) {
    await page.locator(`[data-hospital-general-open]${editing ? '[href$="informacion-general"]' : ''}`).first().click();
    const frame = page.frameLocator('[data-hospital-general-frame]');
    await frame.locator('[data-hospital-general-form][data-ready="true"]').waitFor();
    return frame;
}
test('create and populated edit use a responsive popup; X, cancel and nested address preserve the list', async () => {
    for (const width of [1366, 390]) {
        const { page, state } = await setup(width);
        try {
            const url = page.url();
            const dialog = page.locator('[data-hospital-general-dialog]');
            let frame = await open(page);
            assert.equal(await frame.locator('[name="name_hp"]').inputValue(), '');
            assert.equal(await frame.locator('[data-hospital-address-dialog]').isVisible(), false);
            assert.equal(await dialog.locator('h2').textContent(), 'Alta de nuevo hospital');
            const box = await dialog.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width && box.y >= 0 && box.y + box.height <= 851);
            const cross = await dialog.locator('[data-hospital-general-close]').boundingBox();
            assert.ok(cross.x > box.x + box.width / 2 && cross.y < box.y + 50);
            await frame.locator('[name="name_hp"]').fill('Hospital sin guardar');
            await dialog.locator('[data-hospital-general-close]').click();
            assert.equal(page.url(), url);
            frame = await open(page, true);
            assert.equal(await frame.locator('[name="name_hp"]').inputValue(), 'Hospital de prueba');
            assert.equal(await frame.locator('[name="access_username"]').inputValue(), 'hospital.actual');
            assert.equal(await frame.locator('[name="access_password"]').inputValue(), '');
            assert.equal(await frame.locator('[name="billing_email"]').inputValue(), 'facturas@example.test');
            await frame.locator('[name="name_hp"]').fill('Cambio temporal');
            await frame.locator('[data-address-open]').click();
            const address = frame.locator('[data-hospital-address-dialog]');
            await address.locator('[data-address-field="street"]').fill('Calle temporal');
            await address.getByRole('button', { name: 'Cancelar', exact: true }).click();
            assert.equal(await dialog.isVisible(), true);
            assert.equal(await frame.locator('[name="street"]').inputValue(), 'Avenida Salud');
            await frame.locator('[data-hospital-form-close]').filter({ hasText: 'Cancelar' }).click();
            await dialog.waitFor({ state: 'hidden' });
            frame = await open(page, true);
            assert.equal(await frame.locator('[name="name_hp"]').inputValue(), 'Hospital de prueba');
            if (process.env.HOSPITAL_GENERAL_SCREENSHOTS) {
                mkdirSync(process.env.HOSPITAL_GENERAL_SCREENSHOTS, { recursive: true });
                await page.screenshot({ path: path.join(process.env.HOSPITAL_GENERAL_SCREENSHOTS, `hospital-general-${width}.png`) });
            }
            assert.equal(state.posts.length, 0);
            assert.deepEqual(state.errors, []);
        } finally { await page.close(); }
    }
});
test('edit validation keeps entered data and save reloads the original filtered list', async () => {
    const { page, state } = await setup(1366);
    try {
        const url = page.url();
        const frame = await open(page, true);
        await frame.locator('[name="name_hp"]').fill('Hospital editado');
        state.failure = true;
        await frame.locator('[data-hospital-general-save]').click();
        await frame.getByText('La clave interna ya existe.', { exact: true }).waitFor();
        assert.equal(await frame.locator('[name="name_hp"]').inputValue(), 'Hospital editado');
        assert.equal(await page.locator('[data-hospital-general-close]').isEnabled(), true);
        state.failure = false;
        await Promise.all([page.waitForEvent('load'), frame.locator('[data-hospital-general-save]').click()]);
        assert.equal(page.url(), url);
        assert.equal(state.posts.length, 2);
        assert.equal(state.posts[1]._method, 'PUT');
        assert.equal(state.posts[1].name_hp, 'Hospital editado');
        assert.equal(state.posts[1].access_password, '');
        assert.equal(state.posts[1].street, 'Avenida Salud');
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
test('creation validates address in its popup before posting the complete registration', async () => {
    const { page, state } = await setup(1366);
    try {
        const frame = await open(page);
        await frame.locator('[name="name_hp"]').fill('Hospital creado');
        await frame.locator('[name="unit_type"]').selectOption({ label: 'Hospital general' });
        await frame.locator('[data-hospital-general-save]').click();
        const address = frame.locator('[data-hospital-address-dialog]');
        await address.waitFor({ state: 'visible' });
        assert.equal(state.posts.length, 0);
        for (const [key, value] of Object.entries({ street: 'Calle Nueva', exterior_number: '100', municipality: 'Metepec', state: 'México', postal_code: '01234' })) {
            await address.locator(`[data-address-field="${key}"]`).fill(value);
        }
        await address.getByRole('button', { name: 'Usar dirección' }).click();
        await Promise.all([page.waitForEvent('load'), frame.locator('[data-hospital-general-save]').click()]);
        assert.equal(state.posts.length, 1);
        assert.equal(state.posts[0].name_hp, 'Hospital creado');
        assert.equal(state.posts[0].street, 'Calle Nueva');
        assert.equal(state.posts[0].postal_code, '01234');
        assert.equal(state.posts[0]._method, undefined);
        assert.deepEqual(state.errors, []);
    } finally { await page.close(); }
});
test('failed form load offers retry and the close control stays available', async () => {
    const { page, state } = await setup(1366);
    try {
        state.loadFailure = true;
        await page.locator('[data-hospital-general-open]').first().click();
        await page.getByText('No se pudo cargar el formato.', { exact: true }).waitFor();
        state.loadFailure = false;
        await page.getByRole('button', { name: 'Reintentar', exact: true }).click();
        await page.frameLocator('[data-hospital-general-frame]').locator('[data-hospital-general-form][data-ready="true"]').waitFor();
        await page.getByRole('button', { name: 'Cerrar formato del hospital' }).click();
        assert.equal(state.posts.length, 0);
    } finally { await page.close(); }
});
