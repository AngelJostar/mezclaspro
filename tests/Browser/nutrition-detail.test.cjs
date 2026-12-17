const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const { buildSync } = require('esbuild');
const { chromium } = require('playwright');

const root = path.resolve(__dirname, '../..');
const shell = readFileSync(path.join(root, 'resources/views/layouts/includes/workflow-modal.blade.php'), 'utf8');
const source = buildSync({
    entryPoints: [path.join(root, 'resources/js/workflow-modal.js')],
    bundle: true, write: false, format: 'iife', loader: { '.css': 'empty' },
}).outputFiles[0].text;
const manifest = JSON.parse(readFileSync(path.join(root, 'public/build/manifest.json')));
const css = [manifest['resources/css/app.css'].file, ...manifest['resources/js/app.js'].css]
    .map(file => readFileSync(path.join(root, 'public/build', file), 'utf8')).join('\n');

test('hospital nutrition details stay in the list and print only the selected request', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    try {
        for (const [category, width] of [['todas', 1440], ['nutricionales', 390]]) {
            const { list, detail, print } = JSON.parse(execFileSync('php',
                ['tests/Browser/fixtures/nutrition-detail.php', category], { cwd: root, encoding: 'utf8' }));
            const page = await browser.newPage({ viewport: { width, height: 800 } });
            page.setDefaultTimeout(6000);
            let wrongDocument = false;
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.addInitScript(() => {
                window.Echo = { private: () => ({ notification() {} }) };
                window.print = () => { window.top.printed = document.body.innerText; };
            });
            await page.route('**/*', route => {
                const url = new URL(route.request().url());
                let body;
                if (url.pathname === '/list') {
                    body = '<!doctype html><style>' + css + '</style><main class="admin-content">' + list + '</main>' +
                        shell + '<script type="application/json" id="workflow-page-config">{"embedded":false}</script><script>' + source + '</script>';
                } else if (url.pathname.endsWith('/solicitudes/17') && url.searchParams.get('detail_popup') === '1') {
                    body = detail.replace('</head>', () => '<style>' + css + '</style></head>')
                        .replace('</body>', () => '<script>' + source + '</script></body>');
                } else if (url.pathname.endsWith('/solicitud/17') && url.searchParams.get('imprimir') === '1') {
                    body = wrongDocument ? print.replace('data-nutrition-document="17"', 'data-nutrition-document="18"') : print;
                } else if (url.pathname === '/img/logo-cbta.jpg') {
                    return route.fulfill({ path: path.join(root, 'public/img/logo-cbta.jpg') });
                } else return route.abort();
                return route.fulfill({ contentType: 'text/html; charset=utf-8', body });
            });
            const listUrl = 'http://workflow.test/list?categoria=' + category;
            await page.goto(listUrl);
            const link = page.locator('[data-nutrition-detail-popup]');
            await link.click();
            const dialog = page.getByRole('dialog', { name: 'Solicitud de nutrición parenteral #17' });
            await dialog.waitFor();
            const close = dialog.getByRole('button', { name: 'Cerrar ventana' });
            const detailFrame = page.frameLocator('[data-workflow-frame]');
            const button = detailFrame.getByRole('button', { name: 'Imprimir' });
            await button.waitFor();
            assert.ok(await detailFrame.locator('.admin-content').evaluate(el => el.scrollWidth <= el.clientWidth));
            const box = await dialog.boundingBox();
            const x = await close.boundingBox();
            const y = await button.boundingBox();
            assert.ok(box.width >= width * 0.92);
            assert.ok(box.x + box.width - x.x - x.width < 32 && x.y - box.y < 24);
            assert.ok(box.y + box.height - y.y - y.height < 24 && box.x + box.width - y.x - y.width < 40);
            await detailFrame.locator('[name="cedula"]').scrollIntoViewIfNeeded();
            assert.equal((await button.boundingBox()).y, y.y);
            await button.click();
            const printed = await page.evaluate(() => window.printed);
            assert.match(printed, /FTO-NPT-023-005/);
            assert.match(printed, /No\. 17/);
            assert.match(printed, /Paciente Prueba/);
            assert.match(printed, /Componente de prueba/);
            assert.doesNotMatch(printed, /Imprimir|Abrir PDF|Lista de Solicitudes/);
            await close.click();
            await dialog.waitFor({ state: 'hidden' });
            assert.equal(page.url(), listUrl);
            assert.ok(await link.evaluate(element => document.activeElement === element));

            wrongDocument = true;
            await link.click();
            await detailFrame.getByRole('alert').filter({ hasText: 'Abrir PDF' }).waitFor();
            assert.ok(await button.isDisabled());
            await detailFrame.getByRole('link', { name: 'Abrir PDF' }).press('Escape');
            await dialog.waitFor({ state: 'hidden' });
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
