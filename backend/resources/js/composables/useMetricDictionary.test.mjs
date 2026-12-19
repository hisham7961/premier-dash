/*
 * The metric dictionary's cache — V3 §27 and §29.
 *
 * The dictionary is a module-global cache, not a Pinia store, and what it holds is
 * permission-filtered and computed per company scope. Three things therefore have to be true
 * of it, and this file asserts each one separately:
 *
 *  1. **The fetch states its scope.** `GET /analytics/metrics` is answered for whichever
 *     companies the request names, and a request that names none is answered for whichever
 *     single company `ScopeSelection` fell back to — never for the companies the reader is
 *     actually looking at. A dictionary loaded with no scope is a dictionary for a question
 *     nobody asked.
 *  2. **A scope change is a new question.** The `state === 'ready'` short-circuit used to be a
 *     bare flag, so the first scope a tab loaded was the only one it ever had: after a company
 *     switch the dictionary still described the previous company's business profile and no
 *     request was made to find out otherwise.
 *  3. **A session end empties it.** Sign-out here is SPA navigation with no page reload, so
 *     module state survives between one reader and the next in a tab. The next reader must get
 *     a request of their own rather than the previous reader's permission-filtered definitions.
 *
 * Nothing in this file widens what the client asks for: the only scope ever sent is the filter
 * store's own selection, which the server gave the client and intersects with the reader's
 * grant again on arrival.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};
globalThis.sessionStorage = {
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
};
/*
 * Enough of a document for `@vue/runtime-dom` to load. Not a DOM: nothing here renders a
 * component, only the composable's cache is under test.
 */
globalThis.document = {
    documentElement: {},
    createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
};

const { createApp } = await import('vue');
const { createPinia, setActivePinia } = await import('pinia');
const { loadMetricDictionary, resetMetricDictionary, useMetricDictionary } = await import(
    './useMetricDictionary.js'
);
const { useFilterStore } = await import('../stores/filters.js');
const { useAuthStore } = await import('../stores/auth.js');
const { analytics, intelligence } = await import('../api/endpoints.js');
const { readerScopedPlugin, forgetReaderScopedStores } = await import(
    '../stores/readerScoped.js'
);
const { forgetMetricCatalogue } = await import('../api/metricsCatalogue.js');

/**
 * A fresh Pinia, a tab that remembers no selection, and an empty dictionary.
 *
 * Three things outlive a Pinia and all three have to go with it, or a test is reading the one
 * before it: the selection in `sessionStorage`, the shared catalogue's promise-per-scope, and
 * the set of stores `readerScoped` resets on sign-out. The plugin is installed for the same
 * reason `app.js` installs it — without it `forceSignOut()` has no stores to reset.
 */
function freshPinia() {
    globalThis.sessionStorage.removeItem('premier.filters');
    forgetMetricCatalogue();
    forgetReaderScopedStores();
    resetMetricDictionary();

    const pinia = createPinia();
    pinia.use(readerScopedPlugin);
    createApp({}).use(pinia);
    setActivePinia(pinia);
}

/**
 * Answer both halves of the dictionary, recording the query each `/analytics/metrics` call
 * carried. Every test that stubs must restore, or the next one is testing this stub.
 */
function stubSources() {
    const realMetrics = intelligence.metrics;
    const realDefinitions = analytics.definitions;
    const calls = [];

    intelligence.metrics = (params) => {
        calls.push(params ?? null);

        return Promise.resolve({
            data: [{ id: 'gross_margin', label: 'Gross margin', label_ar: 'هامش الربح' }],
            meta: { groups: {}, profile: null },
        });
    };
    analytics.definitions = () => Promise.resolve({ data: {} });

    return {
        calls,
        restore: () => {
            intelligence.metrics = realMetrics;
            analytics.definitions = realDefinitions;
        },
    };
}

test('the dictionary names the companies in scope when it asks for the catalogue', async () => {
    freshPinia();
    const stub = stubSources();

    try {
        useFilterStore().setCompanies([7, 3]);
        await loadMetricDictionary();

        assert.equal(stub.calls.length, 1, 'one request for the catalogue');
        assert.deepEqual(
            stub.calls[0],
            { companies: [7, 3] },
            'the request states the scope it is answered for',
        );
    } finally {
        stub.restore();
    }
});

test('a company switch is a new question and is asked', async () => {
    freshPinia();
    const stub = stubSources();

    try {
        const filters = useFilterStore();
        filters.setCompanies([7]);
        await loadMetricDictionary();

        filters.setCompanies([3]);
        await loadMetricDictionary();

        assert.equal(stub.calls.length, 2, 'the second scope issues a request of its own');
        assert.deepEqual(stub.calls[1], { companies: [3] });
    } finally {
        stub.restore();
    }
});

test('the same scope re-chosen in another order asks nothing further', async () => {
    freshPinia();
    const stub = stubSources();

    try {
        const filters = useFilterStore();
        filters.setCompanies([7, 3]);
        await loadMetricDictionary();

        filters.setCompanies([3, 7]);
        await loadMetricDictionary();

        assert.equal(stub.calls.length, 1, 'a re-ordered selection is the same question');
    } finally {
        stub.restore();
    }
});

test('ten components mounting together make one request between them', async () => {
    freshPinia();
    const stub = stubSources();

    try {
        useFilterStore().setCompanies([7]);
        await Promise.all(Array.from({ length: 10 }, () => loadMetricDictionary()));

        assert.equal(stub.calls.length, 1);
    } finally {
        stub.restore();
    }
});

test('signing out drops the dictionary, so the next reader asks for their own', async () => {
    freshPinia();
    const stub = stubSources();

    try {
        /*
         * One handle, taken once. `useMetricDictionary()` loads the dictionary as a side
         * effect — that is what lets a hint under a table cell not be a request — so calling
         * it again to read the state would itself be the second request this test counts.
         * The refs it returns are computed over the module's own state and stay live.
         */
        useFilterStore().setCompanies([7]);
        const dict = useMetricDictionary();
        await loadMetricDictionary();
        assert.equal(dict.ready.value, true);
        assert.equal(stub.calls.length, 1);

        useAuthStore().forceSignOut();

        assert.equal(
            dict.entry('gross_margin'),
            null,
            'the previous reader\'s definitions are gone',
        );

        await loadMetricDictionary();
        assert.equal(stub.calls.length, 2, 'the next reader is served from a request of their own');
    } finally {
        stub.restore();
    }
});

test('a dictionary that failed to load is retried under the next scope', async () => {
    freshPinia();
    const realMetrics = intelligence.metrics;
    const realDefinitions = analytics.definitions;
    const calls = [];
    intelligence.metrics = (params) => {
        calls.push(params ?? null);

        return Promise.reject(new Error('network'));
    };
    analytics.definitions = () => Promise.reject(new Error('network'));

    try {
        const filters = useFilterStore();
        filters.setCompanies([7]);
        const dict = useMetricDictionary();
        await loadMetricDictionary();
        assert.equal(dict.state.value, 'error');

        filters.setCompanies([3]);
        await loadMetricDictionary();

        assert.equal(calls.length, 2, 'a failure under one scope is not an answer for the next');
    } finally {
        intelligence.metrics = realMetrics;
        analytics.definitions = realDefinitions;
    }
});
