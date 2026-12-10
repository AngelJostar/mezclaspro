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
const script = buildSync({ stdin: { contents: "import './resources/js/catalog-barcode-editor'; import './resources/js/barcode-scanner';", resolveDir: root },
    bundle: true, write: false, format: 'iife', loader: { '.css': 'empty' },
}).outputFiles[0].text;
const catalogUrl = category => 'http://catalog.test/mezclaspro/public/admin/catalogo-listas/' + category + '/catalogo';

function fixture() {
    const php = spawn('php', ['-d', 'display_errors=stderr', '-d', 'extension=pdo_sqlite', '-d', 'extension=sqlite3', 'tests/Browser/fixtures/catalog-barcode-editor.php'],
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

test('authorized catalog users can cancel, scan and save only a presentation barcode, on desktop and mobile', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    try {
        for (const [category, role, width] of [
            ['oncologicos', 'Admin', 1440], ['oncologicos', 'Super Admin', 390],
            ['antibioticos', 'Admin', 1440], ['nutricionales', 'Super Admin', 1440],
            ['insumos', 'Admin', 1440], ['todos', 'Admin', 390],
        ]) {
            const server = fixture();
            const page = await browser.newPage({ viewport: { width, height: 950 } });
            page.setDefaultTimeout(10000);
            let posts = 0;
            let failNextSave = false;
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            try {
                await page.route('**/*', async route => {
                    const url = new URL(route.request().url());
                    if (url.origin !== 'http://catalog.test') return route.abort();
                    if (route.request().method() === 'POST') {
                        posts++;
                        const body = new Response(route.request().postDataBuffer(), { headers: { 'content-type': route.request().headers()['content-type'] } });
                        const fields = Object.fromEntries(await body.formData());
                        assert.equal(fields._method, 'PATCH');
                        assert.deepEqual(Object.keys(fields).sort(), ['_method', '_token', 'barcode']);
                        if (failNextSave) {
                            failNextSave = false;
                            return route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ errors: { barcode: ['Código rechazado en prueba.'] } }) });
                        }
                        const match = url.pathname.match(/catalogo-listas\/([^/]+)\/productos\/(\d+)\/codigo-barras$/);
                        assert.ok(match);
                        const result = await server.send({ type: 'update', category: match[1], id: Number(match[2]), role, fields });
                        return route.fulfill({ status: result.status, contentType: 'application/json', body: JSON.stringify(result.json) });
                    }
                    const result = await server.send({ type: 'catalog', category, role });
                    return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}body{font-family:Arial;padding:16px}</style></head><body>${result.html}<script>${script}</script></body></html>` });
                });
                await page.goto(catalogUrl(category));
                const before = await server.send({ type: 'snapshot' });
                const pencil = page.locator('[data-edit-barcode]').first();
                const row = pencil.locator('xpath=ancestor::tr');
                const modal = page.locator('[data-catalog-barcode-modal]');
                const field = modal.locator('[data-barcode-input]');
                const save = modal.getByRole('button', { name: 'Guardar cambios', exact: true });
                await pencil.click();
                assert.equal(await modal.isVisible(), true);
                assert.equal(await field.evaluate(el => el === document.activeElement), true);
                const box = await modal.boundingBox();
                assert.ok(box.x >= 0 && box.x + box.width <= width);
                assert.ok(box.y >= 0 && box.y + box.height <= 950);
                assert.equal(await field.inputValue(), '');
                await field.fill('DO-NOT-SAVE');
                await modal.getByRole('button', { name: 'Cancelar', exact: true }).click();
                assert.equal(posts, 0);
                assert.deepEqual(await server.send({ type: 'snapshot' }), before);
                await pencil.click();
                assert.equal(await field.inputValue(), '');
                await modal.getByRole('button', { name: 'Escanear', exact: true }).click();
                const scanner = page.locator('#barcode-scanner-dialog');
                assert.equal(await scanner.isVisible(), true);
                assert.equal(await scanner.locator('[data-barcode-reader-input]').evaluate(el => el === document.activeElement), true);
                await page.keyboard.type('0012345678905');
                await page.keyboard.press('Enter');
                assert.equal(await scanner.count(), 0);
                assert.equal(await field.inputValue(), '0012345678905');
                assert.equal(posts, 0, 'Scanning must not save automatically');
                if (category === 'oncologicos') {
                    await page.screenshot({ path: path.join(root, `tmp/barcode-editor-${width}.png`), fullPage: false });
                }
                failNextSave = true;
                await save.click();
                await modal.locator('[data-barcode-error]:not([hidden])').waitFor();
                assert.equal(await field.inputValue(), '0012345678905');
                assert.deepEqual(await server.send({ type: 'snapshot' }), before);
                await save.click();
                await modal.waitFor({ state: 'hidden' });
                assert.equal(await row.locator('[data-catalog-barcode-value]').textContent(), '0012345678905');
                assert.equal(page.url(), catalogUrl(category));
                const after = await server.send({ type: 'snapshot' });
                const changed = Object.entries(after).flatMap(([table, rows]) => rows.filter((item, i) => item.barcode !== before[table][i].barcode));
                assert.equal(changed.length, 1);
                assert.equal(changed[0].barcode, '0012345678905');
                await pencil.click();
                assert.equal(await field.inputValue(), '0012345678905');
                await field.fill('UNSAVED');
                await modal.getByRole('button', { name: 'Cerrar edición de código de barras' }).click();
                assert.equal(await modal.isVisible(), false);
                const search = page.locator('#catalogSearch');
                await search.fill('0012345678905');
                assert.equal(await row.isVisible(), true);
                await search.fill('UNSAVED');
                assert.equal(await row.isVisible(), false);
                await search.fill('');
                await pencil.click();
                await page.keyboard.press('Escape');
                assert.equal(await modal.isVisible(), false);
                await page.reload();
                assert.equal(await pencil.getAttribute('data-barcode'), '0012345678905');
                assert.deepEqual(errors, []);
            } finally {
                await page.close();
                await server.close();
            }
        }
    } finally {
        await browser.close();
    }
});


