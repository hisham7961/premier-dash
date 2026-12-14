/*
 * The global filter, where a link names the period.
 *
 * A pasted link is untrusted input: it reaches the analytics endpoints as a range, so an
 * unknown preset or a malformed date must fall back to the default rather than be sent on.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    _v: null,
    getItem() { return this._v; },
    setItem(_key, value) { this._v = value; },
};

const { createPinia, setActivePinia } = await import('pinia');
const { useFilterStore } = await import('./filters.js');

function storeFor(search) {
    window.location.search = search;
    sessionStorage._v = null;
    setActivePinia(createPinia());
    return useFilterStore();
}

test('a link that names a period opens on that period', () => {
    const store = storeFor('?range=last_365_days');
    assert.equal(store.range, 'last_365_days');
    assert.equal(store.query.range, 'last_365_days');
});

test('a link may carry a custom range, and both dates must be real dates', () => {
    const good = storeFor('?range=custom&start=2026-01-01&end=2026-03-31');
    assert.equal(good.range, 'custom');
    assert.equal(good.query.start, '2026-01-01');
    assert.equal(good.query.end, '2026-03-31');

    // A custom range missing an end, or carrying something that is not a date, is not a
    // range at all; the default stands rather than a half-specified window being sent.
    assert.equal(storeFor('?range=custom&start=2026-01-01').range, 'last_30_days');
    assert.equal(storeFor('?range=custom&start=yesterday&end=today').range, 'last_30_days');
});

test('a period the server does not answer is ignored, not forwarded', () => {
    assert.equal(storeFor('?range=since_the_dawn_of_time').range, 'last_30_days');
    assert.equal(storeFor("?range=last_30_days'; DROP TABLE").range, 'last_30_days');
    assert.equal(storeFor('').range, 'last_30_days');
});

test('a period in the link beats the one saved from an earlier page', () => {
    window.location.search = '?range=last_7_days';
    sessionStorage._v = JSON.stringify({ range: 'this_year' });
    setActivePinia(createPinia());
    assert.equal(useFilterStore().range, 'last_7_days');
});
