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
    const php = spawn('php', ['-d', 'display_errors=stderr', '-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', 'tests/Browser/fixtures/catalog-product-modal.php'],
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

test('product popup preserves the existing forms, cancels safely and persists barcodes through the actual controller', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    try {
        for (const category of ['oncologicos', 'antibioticos', 'nutricionales']) {
            for (const width of [1440, 390]) {
                const server = fixture();
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                page.setDefaultTimeout(10000);
                const errors = [];
                let posts = 0;
                page.on('pageerror', error => errors.push(error.message));
                try {
                    await page.route('**/*', async route => {
                        const url = new URL(route.request().url());
                        if (url.origin !== 'http://catalog.test') return route.abort();
                        if (route.request().method() === 'POST') {
                            posts++;
                            const body = new Response(route.request().postDataBuffer(), { headers: { 'content-type': route.request().headers()['content-type'] } });
                            const fields = {};
                            for (const [key, value] of await body.formData()) {
                                const nested = key.match(/^([^[]+)\[([^\]]*)\]$/);
                                if (!nested) fields[key] = value;
                                else if (nested[2]) (fields[nested[1]] ??= {})[nested[2]] = value;
                                else (fields[nested[1]] ??= []).push(value);
                            }
                            const result = await server.send({ type: 'store', category, fields });
                            return route.fulfill({ status: result.status, contentType: 'application/json', body: JSON.stringify(result.json) });
                        }
                        if (url.pathname.endsWith('/productos/nuevo')) {
                            assert.equal(url.searchParams.get('modal'), '1');
                            const result = await server.send({ type: 'form', category });
                            return route.fulfill({ contentType: 'text/html', body: result.html });
                        }
                        const result = await server.send({ type: 'catalog', category });
                        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}body{font-family:Arial,sans-serif;padding:16px}</style></head><body>${result.html}<script>${script}</script></body></html>` });
                    });
                    await page.goto(catalogUrl(category));
                    const original = (await server.send({ type: 'catalog', category })).rows.length;
                    const open = page.getByRole('link', { name: 'Nuevo producto', exact: true });
                    const dialog = page.getByRole('dialog');
                    await page.getByRole('searchbox').fill('prueba');
                    await open.click();
                    await dialog.locator('[data-new-product-form]').waitFor();
                    assert.equal(page.url(), catalogUrl(category));
                    await dialog.locator('[name="barcode"]').fill('0001234567890');
                    await dialog.getByRole('button', { name: 'Cancelar', exact: true }).click();
                    assert.equal(await page.getByRole('searchbox').inputValue(), 'prueba');
                    assert.equal(posts, 0);
                    assert.equal(await open.evaluate(el => el === document.activeElement), true);
                    await open.click();
                    await dialog.locator('[data-new-product-form]').waitFor();
                    assert.equal(await dialog.locator('[name="barcode"]').inputValue(), '');
                    await dialog.getByRole('button', { name: 'Cerrar nuevo producto' }).click();
                    assert.equal(await dialog.count(), 0);
                    await open.click();
                    await dialog.locator('[data-new-product-form]').waitFor();
                    await page.keyboard.press('Escape');
                    assert.equal(await dialog.count(), 0);
                    await open.click();
                    await dialog.locator('[data-new-product-form]').waitFor();
                    const values = { generic_description: 'Producto nuevo de prueba', commercial_name: 'Marca prueba', concentration: '25', presentation: 'Frasco 25', stability_hours: '24', conc_min: '2', conc_max: '1', barcode: '0001234567890' };
                    for (const [name, value] of Object.entries(values)) await dialog.locator(`[name="${name}"]`).fill(value);
                    if (category !== 'nutricionales') {
                        await dialog.locator('[name="diluents[]"]').first().check();
                        await dialog.locator('[name="routes[]"]').first().check();
                    } else {
                        for (const name of ['osmolaridad', 'calorias', 'densidad', 'request_field[unidad]', 'request_field[tipo_input]', 'request_field[orden_enum]', 'request_field[is_active]', 'request_field[mult]', 'request_field[div]']) {
                            assert.equal(await dialog.locator(`[name="${name}"]`).count(), 1);
                        }
                    }
                    const box = await dialog.boundingBox();
                    assert.ok(box.x >= 0 && box.x + box.width <= width + 1 && box.y >= 0 && box.y + box.height <= 901);
                    assert.equal(await dialog.evaluate(el => el.scrollWidth > el.clientWidth), false);
                    const save = dialog.getByRole('button', { name: 'Guardar producto', exact: true });
                    const saveBox = await save.boundingBox();
                    assert.ok(saveBox.y + saveBox.height <= 900);
                    if (process.env.PRODUCT_MODAL_SCREENSHOTS) {
                        await dialog.locator('.product-modal-body').evaluate(el => { el.scrollTop = 0; });
                        await page.screenshot({ path: path.join(process.env.PRODUCT_MODAL_SCREENSHOTS, `${category}-${width}.png`) });
                    }
                    await save.click();
                    await dialog.locator('[data-product-errors]:not([hidden])').waitFor();
                    assert.equal(await dialog.locator('[name="barcode"]').inputValue(), '0001234567890');
                    assert.equal((await server.send({ type: 'catalog', category })).rows.length, original);
                    await dialog.locator('[name="conc_max"]').fill('3');
                    await dialog.locator('form').evaluate(form => { form.requestSubmit(); form.requestSubmit(); });
                    await page.locator('.catalog-row').filter({ hasText: 'Producto nuevo de prueba' }).waitFor();
                    assert.equal(posts, 2);
                    assert.equal(await dialog.count(), 0);
                    const records = (await server.send({ type: 'catalog', category })).rows;
                    assert.equal(records.length, original + 1);
                    assert.equal(records.find(row => row.product === values.generic_description).barcode, '0001234567890');
                    await page.getByRole('searchbox').fill('0001234567890');
                    assert.equal(await page.locator('.catalog-row:visible').count(), 1);
                    const headers = await page.locator('#catalogTable thead th').allTextContents();
                    assert.match(headers.at(-3), /Código de barras/);
                    assert.match(headers.at(-2), /Editar código/);
                    assert.match(headers.at(-1), /Editar/);
                    assert.deepEqual(errors, []);
                } finally {
                    await page.close();
                    await server.close();
                }
            }
        }
    } finally { await browser.close(); }
});

test('connected reader receives complete keyboard scans without opening the camera or submitting the product', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    const server = fixture();
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        page.setDefaultTimeout(10000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(() => {
            window.cameraCalls = 0;
            Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: async () => {
                window.cameraCalls++;
                throw new Error('The connected reader must not request camera access');
            } } });
        });
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== 'http://catalog.test') return route.abort();
            assert.notEqual(route.request().method(), 'POST', 'Scanner Enter must not save the product');
            const result = await server.send({ type: url.pathname.endsWith('/productos/nuevo') ? 'form' : 'catalog' });
            const body = url.pathname.endsWith('/productos/nuevo') ? result.html
                : `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}body{font-family:Arial;padding:16px}</style></head><body>${result.html}<script>${script}</script></body></html>`;
            return route.fulfill({ contentType: 'text/html', body });
        });
        await page.goto(catalogUrl('oncologicos'));
        await page.getByRole('link', { name: 'Nuevo producto', exact: true }).click();
        const form = page.locator('[data-product-modal]');
        const source = form.locator('[data-barcode-input]');
        const scan = form.getByRole('button', { name: 'Escanear', exact: true });
        const scanner = page.getByRole('dialog', { name: 'Escanear código de barras', exact: true });
        const reader = scanner.getByRole('textbox', { name: 'Código recibido del lector' });
        await source.fill('ORIGINAL');
        await form.locator('[name="generic_description"]').fill('Producto sin guardar');
        await scan.click();
        assert.equal(await reader.evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Enter');
        await scanner.getByText('Escanea el producto para recibir su código de barras.', { exact: true }).waitFor();
        assert.equal(await source.inputValue(), 'ORIGINAL');
        await page.keyboard.type('000123');
        // A pause in transmission must not accept a truncated barcode.
        await page.waitForTimeout(650);
        assert.equal(await scanner.isVisible(), true);
        assert.equal(await source.inputValue(), 'ORIGINAL');
        await page.keyboard.type('4567890');
        await page.keyboard.press('Enter');
        assert.equal(await scanner.count(), 0);
        assert.equal(await source.inputValue(), '0001234567890');
        await page.keyboard.press('Enter'); // Some readers send CR + LF.
        assert.equal(await form.isVisible(), true);
        assert.equal(await form.locator('[name="generic_description"]').inputValue(), 'Producto sin guardar');
        await scan.click();
        await page.keyboard.type('00-ABC-42');
        await page.keyboard.press('Tab');
        assert.equal(await scanner.count(), 0);
        assert.equal(await source.inputValue(), '00-ABC-42');

        await scan.click();
        await reader.fill('0'.repeat(101));
        await scanner.getByRole('button', { name: 'Usar código', exact: true }).click();
        await scanner.getByText(/El código supera los 100 caracteres/).waitFor();
        assert.equal(await reader.inputValue(), '0'.repeat(101));
        assert.equal(await source.inputValue(), '00-ABC-42');
        await reader.fill('0123456789012');
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 900 });
            const box = await scanner.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width);
            assert.equal(await scanner.evaluate(el => el.scrollWidth > el.clientWidth), false);
            if (process.env.PRODUCT_MODAL_SCREENSHOTS) await page.screenshot({ path: path.join(process.env.PRODUCT_MODAL_SCREENSHOTS, `reader-${width}.png`) });
        }
        await scanner.getByRole('button', { name: 'Usar código', exact: true }).click();
        assert.equal(await source.inputValue(), '0123456789012');
        for (const close of ['Cancelar escaneo', 'Cerrar escáner', 'Escape']) {
            await scan.click();
            assert.equal(await reader.inputValue(), '');
            await page.keyboard.type('DO-NOT-APPLY');
            if (close === 'Escape') await page.keyboard.press('Escape');
            else await scanner.getByRole('button', { name: close, exact: true }).click();
            assert.equal(await source.inputValue(), '0123456789012');
            assert.equal(await source.evaluate(el => el === document.activeElement), true);
            assert.equal(await form.isVisible(), true);
        }
        assert.equal(await page.evaluate(() => window.cameraCalls), 0);
        assert.deepEqual(errors, []);
        await page.close();
    } finally { await server.close(); await browser.close(); }
});

test('camera scans a real Code 128 image and releases streams on detection, cancel, close, and late permission', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
        args: ['--unsafely-treat-insecure-origin-as-secure=http://catalog.test'] });
    const server = fixture();
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        page.setDefaultTimeout(10000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(() => {
            window.cameraMode = 'barcode';
            window.cameraCalls = 0;
            window.testStreams = [];
            Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: async () => {
                window.cameraCalls++;
                if (window.cameraMode === 'denied') throw new DOMException('Camera denied', 'NotAllowedError');
                const canvas = document.createElement('canvas');
                canvas.width = 900; canvas.height = 360;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = 'white'; ctx.fillRect(0, 0, 900, 360);
                if (window.cameraMode === 'barcode') {
                    // Code 128 B, including checksum and stop, for 0001234567890.
                    const bits = '1101001000010011101100100111011001001110110010011100110110011100101100101110011001001110110111001001100111010011101101110111010011001110010110010011101100111011011101100011101011';
                    ctx.fillStyle = 'black';
                    [...bits].forEach((bit, index) => { if (bit === '1') ctx.fillRect(180 + index * 3, 70, 3, 220); });
                }
                const stream = canvas.captureStream(10);
                window.testStreams.push(stream);
                if (window.cameraMode === 'pending') return new Promise(resolve => { window.resolveCameraRequest = () => resolve(stream); });
                return stream;
            } } });
        });
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== 'http://catalog.test') return route.abort();
            assert.notEqual(route.request().method(), 'POST', 'Scanning or hardware Enter must never save the product');
            if (url.pathname.endsWith('/productos/nuevo')) {
                const result = await server.send({ type: 'form' });
                return route.fulfill({ contentType: 'text/html', body: result.html });
            }
            const result = await server.send({ type: 'catalog' });
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}body{font-family:Arial;padding:16px}</style></head><body>${result.html}<script>${script}</script></body></html>` });
        });
        await page.goto(catalogUrl('oncologicos'));
        assert.equal(await page.evaluate(() => window.cameraCalls), 0);
        await page.getByRole('link', { name: 'Nuevo producto', exact: true }).click();
        const dialog = page.locator('[data-product-modal]');
        const scanner = page.getByRole('dialog', { name: 'Escanear código de barras', exact: true });
        const input = dialog.locator('[data-barcode-input]');
        const scan = dialog.getByRole('button', { name: 'Escanear', exact: true });
        await input.waitFor();
        assert.equal(await page.evaluate(() => window.cameraCalls), 0);
        await scan.click();
        assert.equal(await scanner.getByRole('button', { name: 'Lector conectado', exact: true }).getAttribute('aria-pressed'), 'true');
        await scanner.getByRole('button', { name: 'Cámara', exact: true }).click();
        await page.waitForFunction(() => document.querySelector('[data-barcode-input]').value === '0001234567890');
        assert.equal(await scanner.count(), 0);
        assert.equal(await page.evaluate(() => window.testStreams.every(stream => stream.getTracks().every(track => track.readyState === 'ended'))), true);
        await input.press('Enter');
        assert.equal(await dialog.count(), 1);

        await page.evaluate(() => { window.cameraMode = 'blank'; });
        await scan.click();
        assert.equal(await scanner.getByRole('button', { name: 'Lector conectado', exact: true }).getAttribute('aria-pressed'), 'true');
        await scanner.getByRole('button', { name: 'Cámara', exact: true }).click();
        await scanner.getByText('Buscando código de barras...', { exact: true }).waitFor();
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 900 });
            const box = await scanner.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width);
            assert.equal(await scanner.evaluate(el => el.scrollWidth > el.clientWidth), false);
            if (process.env.PRODUCT_MODAL_SCREENSHOTS) await page.screenshot({ path: path.join(process.env.PRODUCT_MODAL_SCREENSHOTS, `scanner-${width}.png`) });
        }
        await scanner.getByRole('button', { name: 'Cancelar escaneo' }).click();
        assert.equal(await dialog.isVisible(), true);
        assert.equal(await input.inputValue(), '0001234567890');
        assert.equal(await page.evaluate(() => window.testStreams.at(-1).getTracks()[0].readyState), 'ended');

        await page.evaluate(() => { window.cameraMode = 'denied'; });
        await scan.click();
        assert.equal(await scanner.getByRole('button', { name: 'Lector conectado', exact: true }).getAttribute('aria-pressed'), 'true');
        await scanner.getByRole('button', { name: 'Cámara', exact: true }).click();
        await scanner.getByText(/No se autorizó el acceso a la cámara/).waitFor();
        assert.equal(await input.inputValue(), '0001234567890');
        assert.equal(await scanner.getByRole('button', { name: 'Reintentar' }).isVisible(), true);

        await page.evaluate(() => { window.cameraMode = 'blank'; });
        await scanner.getByRole('button', { name: 'Reintentar' }).click();
        await scanner.getByText('Buscando código de barras...', { exact: true }).waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await scanner.count(), 0);
        assert.equal(await dialog.isVisible(), true);
        await scan.click();
        assert.equal(await scanner.getByRole('button', { name: 'Lector conectado', exact: true }).getAttribute('aria-pressed'), 'true');
        await scanner.getByRole('button', { name: 'Cámara', exact: true }).click();
        await scanner.getByText('Buscando código de barras...', { exact: true }).waitFor();
        await scanner.getByRole('button', { name: 'Cerrar escáner' }).click();
        assert.equal(await input.inputValue(), '0001234567890');
        assert.equal(await input.evaluate(el => el === document.activeElement), true);
        await dialog.getByRole('button', { name: 'Cerrar nuevo producto' }).click();
        assert.equal(await page.evaluate(() => window.testStreams.at(-1).getTracks()[0].readyState), 'ended');

        await page.getByRole('link', { name: 'Nuevo producto', exact: true }).click();
        await input.waitFor();
        await page.evaluate(() => { window.cameraMode = 'pending'; });
        await scan.click();
        assert.equal(await scanner.getByRole('button', { name: 'Lector conectado', exact: true }).getAttribute('aria-pressed'), 'true');
        await scanner.getByRole('button', { name: 'Cámara', exact: true }).click();
        await page.waitForFunction(() => typeof window.resolveCameraRequest === 'function');
        await scanner.getByRole('button', { name: 'Cerrar escáner' }).click();
        assert.equal(await dialog.isVisible(), true);
        await dialog.getByRole('button', { name: 'Cancelar', exact: true }).click();
        await page.evaluate(() => window.resolveCameraRequest());
        await page.waitForFunction(() => window.testStreams.every(stream => stream.getTracks().every(track => track.readyState === 'ended')));
        assert.deepEqual(errors, []);
        await page.close();
    } finally { await server.close(); await browser.close(); }
});

