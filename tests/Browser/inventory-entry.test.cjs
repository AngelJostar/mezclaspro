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
const inventoryUrl = category => 'http://inventory.test/mezclaspro/public/admin/oncologicos/inventory?laboratory_id=1&warehouse_id=1&category=' + category;

function fixture() {
    const php = spawn('php', ['-d', 'display_errors=stderr', '-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', 'tests/Browser/fixtures/inventory-entry.php'],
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

test('inventory popup resolves barcodes, handles ambiguous codes, preserves validation and stores the correct lot', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    try {
        for (const category of ['oncologicos', 'antibioticos']) {
            for (const width of [1440, 390]) {
                const server = fixture();
                const page = await browser.newPage({ viewport: { width, height: 900 } });
                page.setDefaultTimeout(10000);
                const errors = [];
                let posts = 0;
                page.on('pageerror', error => errors.push(error.message));
                const id = category === 'oncologicos' ? 10 : 20;
                const code = id === 10 ? '0001234567890' : '0009876543210';
                try {
                    await page.route('**/*', async route => {
                        const url = new URL(route.request().url());
                        if (url.origin !== 'http://inventory.test') return route.abort();
                        if (route.request().method() === 'POST') {
                            posts++;
                            const body = new Response(route.request().postDataBuffer(), { headers: { 'content-type': route.request().headers()['content-type'] } });
                            const fields = Object.fromEntries(await body.formData());
                            const result = await server.send({ type: 'store', fields });
                            return route.fulfill({ status: result.status, contentType: 'application/json', body: JSON.stringify(result.json) });
                        }
                        if (url.pathname.endsWith('/ingreso')) {
                            assert.equal(url.searchParams.get('modal'), '1');
                            const result = await server.send({ type: 'form', category, presentation_id: url.searchParams.get('presentation_id') });
                            return route.fulfill({ contentType: 'text/html', body: result.html });
                        }
                        const result = await server.send({ type: 'index', category });
                        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}body{font-family:Arial;padding:16px}</style></head><body>${result.html}<script>${script}</script></body></html>` });
                    });
                    await page.goto(inventoryUrl(category));
                    const open = page.getByRole('link', { name: 'Agregar producto', exact: true });
                    const dialog = page.locator('[data-product-modal]');
                    await open.click();
                    const input = dialog.locator('[data-barcode-input]');
                    await input.waitFor();
                    assert.equal(page.url(), inventoryUrl(category));
                    await dialog.getByRole('button', { name: 'Cerrar agregar producto' }).click();
                    assert.equal(posts, 0);
                    assert.equal(await open.evaluate(el => document.activeElement === el), true);
                    await page.getByRole('link', { name: 'Ingresar lote', exact: true }).first().click();
                    await input.waitFor();
                    assert.equal(await dialog.locator('#presentation-select').inputValue(), String(id));
                    assert.equal(await input.inputValue(), code);
                    await page.keyboard.press('Escape');
                    await open.click();
                    await dialog.getByRole('button', { name: 'Escanear', exact: true }).click();
                    const scanner = page.getByRole('dialog', { name: 'Escanear código de barras', exact: true });
                    const reader = scanner.getByRole('textbox', { name: 'Código recibido del lector' });
                    assert.equal(await reader.evaluate(el => document.activeElement === el), true);
                    await page.keyboard.type(code);
                    await page.keyboard.press('Enter');
                    assert.equal(await scanner.count(), 0);
                    assert.equal(await input.inputValue(), code);
                    assert.equal(posts, 0);
                    assert.equal(await dialog.locator('#catalog-select').inputValue(), String(id));
                    assert.equal(await dialog.locator('#presentation-select').inputValue(), String(id));
                    await dialog.locator('[name="frascos_ingresados"]').fill('3');
                    assert.equal(await dialog.locator('#contenido-total').inputValue(), id === 10 ? '750.00 mg' : '3000.00 mg');
                    await input.fill('NOT-IN-CATALOG');
                    await input.press('Enter');
                    assert.match(await dialog.locator('[data-barcode-match]').innerText(), /no está asociado.*Regístralo en el catálogo/);
                    assert.equal(await dialog.locator('#catalog-select').inputValue(), '');
                    assert.equal(await dialog.locator('#presentation-select').inputValue(), '');
                    assert.equal(await dialog.locator('#contenido-por-frasco').inputValue(), '');
                    assert.equal(await input.evaluate(el => el.checkValidity()), false);
                    await input.fill(`DUPLICATE-${id}`);
                    await input.press('Enter');
                    assert.equal(await dialog.locator('#presentation-select').inputValue(), '');
                    assert.equal(await dialog.locator('#presentation-select option').count(), 3);
                    await dialog.locator('#presentation-select').selectOption(String(id + 1));
                    assert.equal(await dialog.locator('#catalog-select').inputValue(), String(id));
                    await input.fill(code);
                    await input.press('Enter');
                    // Another presentation already owns this lot: backend must reject, keeping the form.
                    await dialog.locator('[name="lote"]').fill(`LOTE-${id * 10 + 3}`);
                    await dialog.locator('[name="caducidad"]').fill('2028-12-31');
                    await dialog.locator('[name="numero_factura"]').fill('FACTURA-PRUEBA');
                    await dialog.locator('[name="notes"]').fill('Ingreso de prueba aislado');
                    await dialog.getByRole('button', { name: 'Registrar ingreso', exact: true }).click();
                    await dialog.locator('[data-product-errors]:visible').waitFor();
                    assert.match(await dialog.locator('[data-product-errors]').innerText(), /otra presentación|otro medicamento/);
                    assert.equal(await input.inputValue(), code);
                    assert.equal((await server.send({ type: 'snapshot' })).movements.length, 0);
                    await dialog.locator('[name="lote"]').fill('LOTE-NUEVO');
                    await dialog.getByRole('button', { name: 'Registrar ingreso', exact: true }).waitFor();
                    assert.equal(await dialog.evaluate(el => el.scrollWidth > el.clientWidth), false);
                    if (process.env.INVENTORY_ENTRY_SCREENSHOTS) await page.screenshot({ path: path.join(process.env.INVENTORY_ENTRY_SCREENSHOTS, `inventory-${category}-${width}.png`) });
                    await Promise.all([
                        page.waitForURL(url => url.pathname.endsWith('/inventory') && url.searchParams.get('category') === category, { waitUntil: 'load' }),
                        dialog.getByRole('button', { name: 'Registrar ingreso', exact: true }).click(),
                    ]);
                    await page.waitForFunction(() => !document.querySelector('[data-product-modal]')?.open);
                    const snapshot = await server.send({ type: 'snapshot' });
                    const batch = snapshot.batches.find(row => row.lote === 'LOTE-NUEVO');
                    assert.ok(batch);
                    assert.equal(Number(batch.medicine_presentation_id), id);
                    assert.equal(Number(batch.stock_actual), 3);
                    assert.equal(snapshot.movements.length, 1);
                    assert.equal(posts, 2);
                    assert.deepEqual(errors, []);
                } finally { await page.close(); await server.close(); }
            }
        }
    } finally { await browser.close(); }
});

test('inventory intake rejects mismatched barcodes, categories and warehouses and sums existing lots atomically', async () => {
    const server = fixture();
    try {
        const fields = { laboratory_id: 1, warehouse_id: 1, category: 'oncologicos', medicine_presentation_id: 10,
            barcode: '0001234567890', lote: 'LOTE-100', caducidad: '2028-12-31', frascos_ingresados: 2 };
        for (const override of [{ barcode: '999999' }, { category: 'antibioticos' }, { warehouse_id: 2 }, { medicine_presentation_id: 999 }, { frascos_ingresados: 0 }]) {
            const result = await server.send({ type: 'store', fields: { ...fields, ...override } });
            assert.equal(result.status, 422);
        }
        let snapshot = await server.send({ type: 'snapshot' });
        assert.equal(snapshot.movements.length, 0);
        assert.equal(Number(snapshot.batches.find(row => row.id === 100).stock_actual), 5);
        assert.equal((await server.send({ type: 'store', fields })).status, 201);
        snapshot = await server.send({ type: 'snapshot' });
        assert.equal(snapshot.movements.length, 1);
        assert.equal(Number(snapshot.batches.find(row => row.id === 100).stock_actual), 7);
        assert.equal(snapshot.batches.length, 8);
        // Entering a product manually remains supported without a barcode.
        assert.equal((await server.send({ type: 'store', fields: { ...fields, barcode: '', lote: 'MANUAL' } })).status, 201);
    } finally { await server.close(); }
});

