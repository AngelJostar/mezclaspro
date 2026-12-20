const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const test = require('node:test');
const { runInNewContext } = require('node:vm');

function load({ signature = 'a'.repeat(64), remote, busy = false } = {}) {
    const listeners = {}, store = new Map();
    const root = { dataset: { quotationLiveRefresh: signature }, isConnected: true };
    const state = { reloads: 0, calls: 0, headers: null, remote, busy, timer: null, cleared: 0, status: 200 };
    const document = {
        hidden: false, activeElement: busy ? { tagName: 'INPUT' } : { tagName: 'BODY' },
        querySelector: selector => selector === 'dialog[open]' ? null : root,
        querySelectorAll: () => [], addEventListener: (name, fn) => { listeners[name] = fn; },
    };
    const context = {
        document, URL, AbortSignal, requestAnimationFrame: fn => fn(),
        clearInterval: () => { state.cleared++; },
        setInterval: (fn, delay) => { assert.equal(delay, 15000); state.timer = fn; return 1; },
        sessionStorage: { getItem: key => store.get(key) ?? null, setItem: (key, value) => store.set(key, value), removeItem: key => store.delete(key) },
        window: { location: { href: 'http://localhost/admin/solicitudes/cotizacion', reload: () => { state.reloads++; } },
            scrollX: 0, scrollY: 240, scrollTo: (x, y) => { state.restored = [x, y]; }, getSelection: () => ({ toString: () => '' }) },
        async fetch(url, options) {
            state.calls++; state.headers = options.headers;
            return { ok: state.status === 200, status: state.status, json: async () => ({ signature: state.remote }) };
        },
    };
    runInNewContext(readFileSync(join(__dirname, '../../public/js/quotation-live-refresh.js'), 'utf8'), context);
    return { state, listeners, store, document };
}

test('a changed quotation list reloads the open page and keeps the scroll position', async () => {
    const { state, store } = load({ remote: 'b'.repeat(64) });
    await state.timer();
    assert.equal(state.headers['X-Quotation-Refresh'], '1');
    assert.equal(state.reloads, 1);
    assert.deepEqual(JSON.parse(store.get('quotation-live-refresh-scroll')), { url: 'http://localhost/admin/solicitudes/cotizacion', x: 0, y: 240 });
});

test('an unchanged list never reloads and a hidden tab does not poll', async () => {
    const { state, document } = load({ remote: 'a'.repeat(64) });
    await state.timer();
    assert.equal(state.reloads, 0);
    document.hidden = true;
    await state.timer();
    assert.equal(state.calls, 1);
});

test('it waits while the user is typing and reloads on the next check', async () => {
    const { state, document } = load({ remote: 'b'.repeat(64), busy: true });
    await state.timer();
    assert.equal(state.reloads, 0);
    document.activeElement = { tagName: 'BODY' };
    await state.timer();
    assert.equal(state.reloads, 1);
});

test('it stops polling when the session is no longer allowed', async () => {
    const { state } = load({ remote: 'b'.repeat(64) });
    state.status = 403;
    await state.timer();
    assert.equal(state.cleared, 1);
    await state.timer();
    assert.equal(state.calls, 1);
});
