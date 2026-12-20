const { test } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');
const { buildSync } = require('esbuild');

const script = buildSync({
    stdin: {
        contents: "import './resources/js/preparation-refresh'; import './resources/js/table-column-filters'; import './resources/js/request-process-confirmations';",
        resolveDir: path.resolve(__dirname, '../..'),
    },
    bundle: true, write: false, format: 'iife',
}).outputFiles[0].text;

test('Preparación updates the status and actions while preserving the selected hospital and open dialog', async () => {
    const browser = await chromium.launch({ headless: true, channel: process.env.PLAYWRIGHT_CHANNEL || undefined });
    try {
        const page = await browser.newPage({ viewport: { width: 768, height: 1024 }, hasTouch: true });
        const url = 'https://inventory.test/admin/solicitudes?estado=preparacion';
        const row = (id, hospital, status, action) =>
            `<tr data-preparation-key="${id}"><td>${hospital}</td><td>${status}</td><td>
                <form data-request-process-form><button>${action}</button></form></td></tr>`;
        const initial = row('1', 'Hospital Norte', 'Aprobada', 'Dispensar')
            + row('2', 'Hospital Sur', 'Dispensada', 'Preparar');
        let snapshot = row('1', 'Hospital Norte', 'Dispensada', 'Preparar')
            + row('2', 'Hospital Sur', 'Preparada', 'Inspeccionar');
        let requests = 0;
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.clock.install();
        await page.addInitScript(() => {
            window.confirmations = 0;
            window.Swal = {
                isVisible: () => false,
                fire: async () => {
                    window.confirmations++;
                    return { isConfirmed: false };
                },
            };
        });
        await page.route(url, route => {
            if (route.request().headers()['x-preparation-refresh'] === '1') {
                requests++;
                return route.fulfill({ body: snapshot, headers: { 'X-Preparation-Snapshot': '1' } });
            }
            return route.fulfill({ contentType: 'text/html; charset=utf-8', body: `<!doctype html><style>.hidden,.automatic-column-filter-hidden{display:none}</style>
                <main class="admin-page"><table><thead><tr><th>Hospital</th><th>Estado</th><th data-command-column>Proceso</th></tr></thead>
                <tbody data-preparation-rows>${initial}</tbody></table></main>
                <dialog><input aria-label="En edición"></dialog><script>${script}</script>` });
        });
        await page.goto(url);
        await page.getByRole('button', { name: 'Filtrar Hospital' }).click();
        await page.getByRole('checkbox', { name: 'Hospital Sur' }).uncheck();
        await page.getByRole('button', { name: 'Aceptar' }).click();
        const visibleRows = page.locator('tbody tr:visible');
        assert.equal(await visibleRows.count(), 1);
        await page.clock.fastForward(10000);
        assert.equal(requests, 0);
        await page.clock.fastForward(10000);
        await visibleRows.getByRole('button', { name: 'Preparar', exact: true }).waitFor();
        assert.match(await visibleRows.innerText(), /Hospital Norte.*Dispensada/s);
        await visibleRows.getByRole('button', { name: 'Preparar', exact: true }).click();
        assert.equal(await page.evaluate(() => window.confirmations), 1);
        assert.equal(page.url(), url);

        const editor = page.getByRole('textbox', { name: 'En edición' });
        await page.locator('dialog').evaluate(dialog => dialog.showModal());
        await editor.fill('Texto en curso');
        snapshot = row('2', 'Hospital Sur', 'Revisada', 'Entregar');
        await page.clock.fastForward(20000);
        assert.equal(requests, 1);
        assert.equal(await editor.inputValue(), 'Texto en curso');
        await page.locator('dialog').evaluate(dialog => dialog.close());
        await page.clock.fastForward(20000);
        await page.locator('tr[data-preparation-key="1"]').waitFor({ state: 'detached' });
        assert.equal(await visibleRows.count(), 0);
        await page.locator('thead button[data-column="0"]').click();
        const panel = page.locator('[data-filter-options]');
        assert.equal(await panel.getByRole('checkbox', { name: 'Hospital Sur' }).isChecked(), false);
        await page.getByRole('button', { name: 'Cancelar' }).click();
        assert.equal(page.url(), url);
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
