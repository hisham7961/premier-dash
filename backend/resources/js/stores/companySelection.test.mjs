/*
 * Which act stores the reader's company selection, on the web.
 *
 * The owner's decision of 2026-12-19: a company selection is stored only by a request that
 * means to store one. `ResolveCompanyContext` used to treat the presence of a `companies`
 * parameter as an explicit choice and write it down, and this store attaches `companies` to
 * every scoped read once the reader has a selection — so a second tab, a deep link or a
 * background poll relocated the reader's other surfaces mid-session, and a record list they
 * were reading became a 404 with no act of theirs
 * (`a-read-request-rewrites-the-readers-default-company-scope`, P2, CONFIRMED).
 *
 * The server half is pinned in `tests/Feature/Access/ScopeStickinessTest`. This is the client
 * half: the switcher has to say so on the one request a reader actually switches with, and
 * nothing else may say it. `fetch` is stubbed, so the store's own action and the real
 * `api/client.js` are exercised rather than a re-implementation of either.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const sessionStore = new Map();
globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    getItem: (key) => (sessionStore.has(key) ? sessionStore.get(key) : null),
    setItem: (key, value) => sessionStore.set(key, String(value)),
    removeItem: (key) => sessionStore.delete(key),
};

const { createPinia, setActivePinia } = await import('pinia');
const { useFilterStore } = await import('./filters.js');
const { setToken } = await import('../api/client.js');

const HERE = dirname(fileURLToPath(import.meta.url));
const SHEET = readFileSync(join(HERE, '..', 'components', 'DateFilterSheet.vue'), 'utf8');
const ENDPOINTS = readFileSync(join(HERE, '..', 'api', 'endpoints.js'), 'utf8');

/** Record every request, and answer each with the given status and payload. */
function recordFetch(status = 200, payload = { data: { companies: [] } }) {
    const calls = [];
    globalThis.fetch = async (url, options) => {
        calls.push({ url: String(url), method: options.method, body: options.body });
        return {
            ok: status >= 200 && status < 300,
            status,
            text: async () => JSON.stringify(payload),
        };
    };
    return calls;
}

/** A fresh store on a tab that remembers nothing: the selection outlives a Pinia otherwise. */
function freshStore() {
    sessionStore.clear();
    setActivePinia(createPinia());
    setToken('token-for-the-stub');
    return useFilterStore();
}

test('choosing companies sends exactly one switch request, naming them', async () => {
    const filters = freshStore();
    const calls = recordFetch(200, { data: { companies: [3, 7] } });

    await filters.chooseCompanies([3, 7]);

    assert.equal(calls.length, 1, 'a switch is one request, not one per company and not none');
    assert.equal(calls[0].method, 'PUT', 'choosing is a write, not a read with a side effect');
    assert.match(calls[0].url, /\/companies\/selection$/);
    assert.deepEqual(JSON.parse(calls[0].body), { companies: [3, 7] });

    // And the local selection moved with it, which is what every read on this tab carries.
    assert.deepEqual(filters.companies, [3, 7]);
    assert.deepEqual(filters.query.companies, [3, 7]);
});

test('a request no page scoped still names the companies on this tab', async () => {
    /*
     * The list was asked for with the filters and the record behind it with nothing, so once a
     * second tab had chosen another company the record was looked for there and not found.
     */
    const filters = freshStore();
    filters.setCompanies([3]);
    const calls = recordFetch(200, { data: {} });

    const { api } = await import('../api/client.js');
    await api.get('/orders/41');
    await api.post('/legal/obligations/7/tasks', { title: 'Collect the certificate' });
    await api.get('/auth/me');
    await api.get('/dashboard', { params: { companies: [7] } });

    const named = calls.map((call) => decodeURIComponent(call.url).split('?')[1] ?? '');
    assert.deepEqual(named, ['companies[]=3', 'companies[]=3', '', 'companies[]=7']);
    assert.deepEqual(JSON.parse(calls[1].body), { title: 'Collect the certificate' }, 'the body is the page\'s own');
});

test('a refused switch is not an error in front of the reader', async () => {
    const filters = freshStore();
    // What a combination without `reports.view_combined` comes back as — the same refusal the
    // server would give every read under that scope.
    recordFetch(403, { error: 'combined_scope_not_permitted' });

    await assert.doesNotReject(() => filters.chooseCompanies([3, 7]));

    // The selection is applied locally regardless: every read carries it in its own query, so
    // the figures on this tab are right either way. What a failure costs is stickiness.
    assert.deepEqual(filters.companies, [3, 7]);
});

test('setting companies without choosing them sends nothing at all', async () => {
    const filters = freshStore();
    const calls = recordFetch();

    // `confineToGranted` and the screens that correct a stale selection go through here. A
    // correction is not a choice, and must not be written down as one.
    filters.setCompanies([3]);
    filters.toggleCompany(7);
    filters.confineToGranted([{ id: 3 }]);

    assert.deepEqual(filters.companies, [3]);
    assert.equal(calls.length, 0, 'moving the selection locally asked the server to store it');
});

test('a read carrying the scope is still only a read', async () => {
    const filters = freshStore();
    filters.setCompanies([3]);
    const calls = recordFetch(200, { data: {} });

    const { analytics } = await import('../api/endpoints.js');
    await analytics.dashboard(filters.query);

    assert.equal(calls.length, 1);
    assert.equal(calls[0].method, 'GET');
    assert.match(calls[0].url, /companies(%5B%5D|\[\])?=3/, 'the read still names the scope it is about');
    assert.doesNotMatch(calls[0].url, /\/companies\/selection/);
});

test('the filter sheet switches with the act, not with the setter', () => {
    assert.match(
        SHEET,
        /filters\.chooseCompanies\(companies\.value\)/,
        'Apply is where a reader switches company; it must be what stores the selection',
    );
    assert.doesNotMatch(
        SHEET,
        /filters\.setCompanies\(/,
        'the sheet went back to the local-only setter, so a switch stores nothing',
    );
});

test('the switch has one path and one verb in the endpoint list', () => {
    assert.match(ENDPOINTS, /chooseCompanies: \(companies\) => api\.put\('\/companies\/selection', \{ companies \}\)/);
});
