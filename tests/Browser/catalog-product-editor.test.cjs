const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { spawn } = require('node:child_process');
const { createInterface } = require('node:readline');
const { once } = require('node:events');
const path = require('node:path');
const { chromium } = require('playwright');
const { buildSync } = require('esbuild');

const root = path.resolve(__dirname, '../..');
const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json')));
const css = [manifest['resources/css/app.css'].file, ...manifest['resources/js/app.js'].css]
    .map(file => readFileSync(path.join(root, 'public/build', file), 'utf8')).join('\n');
const script = buildSync({ stdin: { contents: "import './resources/js/catalog-product-modal'; import './resources/js/barcode-scanner';", resolveDir: root },
    bundle: true, write: false, format: 'iife', loader: { '.css': 'empty' },
}).outputFiles[0].text;
const catalogUrl = category => 'http://catalog.test/mezclaspro/public/admin/catalogo-listas/' + category + '/catalogo';

function fixture() {
    const php = spawn('php', ['-d', 'display_errors=stderr', '-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', 'tests/Browser/fixtures/catalog-product-editor.php'],
        { cwd: root, stdio: ['pipe', 'pipe', 'pipe'] });
    const waiting = [];
    let stderr = '';
    php.stderr.on('data', data => { stderr += data; });
    const lines = createInterface({ input: php.stdout });
    lines.on('line', line => {
        const pending = waiting.shift();
        if (!pending) return;
        try {
            const result = JSON.parse(line);
            if (result.fixture_error) pending.reject(new Error(result.fixture_error));
            else pending.resolve(result);
        } catch (error) { pending.reject(error); }
    });
    php.on('exit', code => waiting.splice(0).forEach(pending => pending.reject(new Error(`PHP ${code}: ${stderr}`))));
    return {
        send(command) {
            return new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error(`Fixture timeout: ${stderr}`)), 15000);
                waiting.push({ resolve: value => { clearTimeout(timer); resolve(value); }, reject: error => { clearTimeout(timer); reject(error); } });
                php.stdin.write(`${JSON.stringify(command)}\n`);
            });
        },
        async close() {
            const exited = once(php, 'exit');
            php.stdin.end();
            await exited;
            lines.close();
        },
    };
}

test('catalog Edit opens the existing medication form, scans the selected presentation and persists without losing other fields', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    try {
        for (const category of ['oncologicos', 'antibioticos', 'nutricionales', 'todos']) {
            for (const width of [1440, 390]) {
                const server = fixture();
                const page = await browser.newPage({ viewport: { width, height: 950 } });
                page.setDefaultTimeout(10000);
                let posts = 0;
                let savedFields;
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                const actualCategory = category === 'todos' ? 'oncologicos' : category;
                const id = actualCategory === 'antibioticos' ? 2 : 1;
                try {
                    await page.route('**/*', async route => {
                        const url = new URL(route.request().url());
                        if (url.origin !== 'http://catalog.test') return route.abort();
                        if (route.request().method() === 'POST') {
                            posts++;
                            const body = new Response(route.request().postDataBuffer(), { headers: { 'content-type': route.request().headers()['content-type'] } });
                            const fields = {};
                            for (const [name, value] of await body.formData()) {
                                const keys = name.match(/[^\[\]]+/g);
                                if (name.endsWith('[]')) { (fields[keys[0]] ??= []).push(value); continue; }
                                let cursor = fields;
                                keys.slice(0, -1).forEach(key => { cursor = cursor[key] ??= {}; });
                                cursor[keys.at(-1)] = value;
                            }
                            assert.equal(fields._method, 'PUT');
                            savedFields = fields;
                            const result = await server.send({ type: 'update', category: actualCategory, id, fields });
                            return route.fulfill({ status: result.status, contentType: 'application/json', body: JSON.stringify(result.json) });
                        }
                        if (url.pathname.endsWith('/edit')) {
                            assert.equal(url.searchParams.get('modal'), '1');
                            const result = await server.send({ type: 'edit', category: actualCategory, id,
                                presentation_id: url.searchParams.get('presentation_id'), return_category: url.searchParams.get('return_category') });
                            return route.fulfill({ contentType: 'text/html', body: result.html });
                        }
                        if (url.pathname.endsWith('/productos/nuevo')) {
                            const result = await server.send({ type: 'create', category });
                            return route.fulfill({ contentType: 'text/html', body: result.html });
                        }
                        const result = await server.send({ type: 'catalog', category });
                        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}body{font-family:Arial;padding:16px}</style></head><body>${result.html}<script>${script}</script></body></html>` });
                    });
                    await page.goto(catalogUrl(category));
                    const original = await server.send({ type: 'snapshot', category: actualCategory });
                    const open = page.locator('a[data-edit-product="true"]').first();
                    const modal = page.locator('[data-product-modal]');
                    const form = modal.locator('[data-product-editor-form]');
                    await open.click();
                    await form.waitFor();
                    assert.equal(page.url(), catalogUrl(category));
                    const first = form.locator('.presentation-row').first();
                    const barcode = first.locator('[data-barcode-input]');
                    assert.equal(await barcode.evaluate(el => el === document.activeElement), true);
                    const count = await form.locator('.presentation-row').count();
                    assert.equal(count, actualCategory === 'oncologicos' ? 2 : 1);
                    await barcode.fill('DO-NOT-SAVE');
                    await modal.getByRole('button', { name: 'Cancelar', exact: true }).click();
                    assert.equal(posts, 0);
                    assert.deepEqual(await server.send({ type: 'snapshot', category: actualCategory }), original);
                    await open.click();
                    await form.waitFor();
                    assert.equal(await barcode.inputValue(), '');
                    await form.locator('[data-editor-add-presentation]').click();
                    const added = form.locator('.presentation-row').last();
                    assert.equal(await added.locator('[data-field="is_available"]').last().evaluate(el => el.type === 'checkbox' ? el.checked : el.value === '1'), true);
                    await added.locator('[data-field="barcode"]').fill('NEW-UNSAVED');
                    await added.getByRole('button', { name: 'Eliminar', exact: true }).click();
                    assert.equal(await form.locator('.presentation-row').count(), count);
                    if (actualCategory === 'oncologicos') {
                        assert.equal(await form.locator('.presentation-row').nth(1).locator('[data-field="barcode"]').inputValue(), 'EXISTING-0003');
                        assert.equal(await form.locator('[name="diluents[]"][value="1"]').isChecked(), true);
                        assert.equal(await form.locator('[name="routes[]"][value="1"]').isChecked(), true);
                    }
                    // Nested scanner must fill only the barcode for the targeted presentation.
                    await first.getByRole('button', { name: 'Escanear', exact: true }).click();
                    const scanner = page.getByRole('dialog', { name: 'Escanear código de barras', exact: true });
                    await scanner.getByRole('textbox', { name: 'Código recibido del lector' }).fill('0001234567890');
                    await page.keyboard.press('Enter');
                    assert.equal(await scanner.count(), 0);
                    assert.equal(await barcode.inputValue(), '0001234567890');
                    assert.equal(posts, 0);
                    await barcode.evaluate(el => el.removeAttribute('maxlength'));
                    await barcode.fill('1'.repeat(101));
                    await modal.getByRole('button', { name: 'Guardar cambios', exact: true }).click();
                    await form.locator('[data-product-errors]:visible').waitFor();
                    assert.equal(await barcode.inputValue(), '1'.repeat(101));
                    assert.deepEqual(await server.send({ type: 'snapshot', category: actualCategory }), original);
                    await barcode.fill('0001234567890');
                    assert.equal(await modal.evaluate(el => el.scrollWidth > el.clientWidth), false);
                    if (process.env.PRODUCT_EDITOR_SCREENSHOTS && category !== 'todos') {
                        await page.screenshot({ path: path.join(process.env.PRODUCT_EDITOR_SCREENSHOTS, `editor-${category}-${width}.png`) });
                    }
                    await modal.getByRole('button', { name: 'Guardar cambios', exact: true }).click();
                    await page.waitForFunction(() => !document.querySelector('[data-product-modal]')?.open);
                    assert.equal(new URL(page.url()).pathname, new URL(catalogUrl(category)).pathname);
                    const result = await server.send({ type: 'snapshot', category: actualCategory });
                    assert.equal(result.presentations.find(row => Number(row.id) === id).barcode, '0001234567890');
                    assert.equal(result.presentations.length, original.presentations.length);
                    for (const row of result.presentations) {
                        const previous = original.presentations.find(item => Number(item.id) === Number(row.id));
                        for (const key of ['presentacion', 'marca', 'fabricante', 'contenido_unidad', 'denominacion_comercial']) assert.equal(row[key], previous[key]);
                        for (const key of ['contenido_valor', 'volumen_diluyente', 'precio_frasco', 'presentacion_ml', 'is_available']) assert.equal(Number(row[key] ?? 0), Number(previous[key] ?? 0));
                        if (Number(row.id) !== id) assert.equal(row.barcode, previous.barcode);
                    }
                    assert.deepEqual(result.diluents.map(row => [row.medicine_catalog_id, row.diluent_id]), original.diluents.map(row => [row.medicine_catalog_id, row.diluent_id]));
                    assert.equal(posts, 2);
                    assert.equal((await server.send({ type: 'catalog', category })).rows.some(row => row.barcode === '0001234567890'), true);
                    // Existing privileges still apply to the popup and updates.
                    assert.equal((await server.send({ type: 'edit', category: actualCategory, role: 'Administrador', id })).status, 403);
                    assert.equal((await server.send({ type: 'update', category: actualCategory, role: 'Administrador', id, fields: savedFields })).status, 403);
                    if (category !== 'todos') {
                        await page.getByRole('link', { name: 'Nuevo producto', exact: true }).click();
                        await modal.locator('[data-new-product-form]').waitFor();
                        assert.match(await modal.locator('h2').innerText(), /Nuevo producto/);
                        await modal.getByRole('button', { name: 'Cerrar nuevo producto' }).click();
                    }
                    assert.deepEqual(errors, []);
                } catch (error) {
                    throw new Error(`${category}/${width}: ${error.message}\n${(await page.locator('body').innerText()).slice(0, 1800)}`, { cause: error });
                } finally { await page.close(); await server.close(); }
            }
        }
    } finally { await browser.close(); }
});

