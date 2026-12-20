const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const test = require('node:test');
const { runInNewContext } = require('node:vm');

test('an incoming NPT request appears on the open list without page navigation', async () => {
    const count = {}, items = { replaceChildren(...children) { this.children = children; }, contains() { return false; } };
    const panel = { hidden: true, dataset: { liveKliniQuotes: '/admin/klini-en-vivo' }, querySelector: s => s.includes('count') ? count : items };
    const document = { hidden: false, activeElement: null, querySelector: () => panel, addEventListener() {},
        createElement: () => ({ append(child) { this.child = child; } }) };
    let tick, calls = 0;
    let data = { total: 0, items: [] };
    runInNewContext(readFileSync(join(__dirname, '../../public/js/live-klini-quotes.js'), 'utf8'), {
        document, window: { location: { href: 'http://localhost/admin/cotizaciones', origin: 'http://localhost' } },
        URL, AbortSignal, clearInterval, setInterval(fn, delay) { tick = fn; assert.equal(delay, 4000); },
        async fetch(url) { calls++; assert.equal(url, '/admin/klini-en-vivo'); return { ok: true, json: async () => data }; },
    });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(panel.hidden, true);
    data = { total: 1, items: [{ folio: 'SC-000002', hospital: 'Temoaya', klini_folio: 'COT-PRUEBA', url: '/admin/solicitud' }] };
    await tick();
    assert.equal(panel.hidden, false);
    assert.equal(count.textContent, '1 solicitud pendiente de importe');
    assert.match(items.children[0].child.textContent, /SC-000002 · Temoaya/);
    document.hidden = true;
    await tick();
    assert.equal(calls, 2);
});
