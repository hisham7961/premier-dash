/*
 * One cold page load, one `/analytics/metrics` request.
 *
 * Two consumers read this endpoint for two fields of the same response —
 * `useMetricDictionary` for `data`, the vocabulary behind every "how is this measured?", and
 * `stores/terminology` for `meta.profile`, what this business calls a customer — and each
 * held its own cache. The landing page and each of the four main sections therefore asked
 * twice on a cold load, against an endpoint the server builds from the whole metric registry
 * per company context.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
};
globalThis.document = {
    documentElement: {},
    createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
};

const { createApp } = await import('vue');
const { createPinia, setActivePinia } = await import('pinia');
const { intelligence, analytics } = await import('./endpoints.js');
const { forgetMetricCatalogue } = await import('./metricsCatalogue.js');
const { readerScopedPlugin, forgetReaderScopedStores } = await import('../stores/readerScoped.js');
const { useTerminologyStore } = await import('../stores/terminology.js');
const { loadMetricDictionary, resetMetricDictionary } = await import('../composables/useMetricDictionary.js');

function freshTab() {
    globalThis.sessionStorage._v = {};
    forgetMetricCatalogue();
    resetMetricDictionary();
    forgetReaderScopedStores();

    const pinia = createPinia();
    pinia.use(readerScopedPlugin);
    createApp({}).use(pinia);
    setActivePinia(pinia);
}

/** Count the requests each endpoint receives, and restore the real ones afterwards. */
function counting() {
    const realMetrics = intelligence.metrics;
    const realDefinitions = analytics.definitions;
    const calls = { metrics: [], definitions: 0 };

    intelligence.metrics = (params) => {
        calls.metrics.push(params ?? null);
        return Promise.resolve({ data: [], meta: { profile: null, groups: {} } });
    };
    analytics.definitions = () => {
        calls.definitions += 1;
        return Promise.resolve({ data: {} });
    };

    return {
        calls,
        restore() {
            intelligence.metrics = realMetrics;
            analytics.definitions = realDefinitions;
        },
    };
}

test('a page load with both consumers on it asks the catalogue once', async () => {
    freshTab();
    const counter = counting();

    try {
        // What a cold load does: the sidebar asks the terminology store for its words while a
        // MetricHint under a card asks the dictionary for a derivation.
        await Promise.all([useTerminologyStore().load(), loadMetricDictionary()]);
    } finally {
        counter.restore();
    }

    assert.equal(
        counter.calls.metrics.length,
        1,
        `the catalogue was fetched ${counter.calls.metrics.length} times for one page load`,
    );
    // The other endpoint only one consumer reads, unchanged.
    assert.equal(counter.calls.definitions, 1);
});

test('the same question in any order costs one request', async () => {
    freshTab();
    const counter = counting();

    try {
        await loadMetricDictionary();
        await useTerminologyStore().load();
    } finally {
        counter.restore();
    }

    assert.equal(counter.calls.metrics.length, 1);
});

test('a reader without the dashboards is not refused on every page, because nobody asks for them', async () => {
    freshTab();
    const { useAuthStore } = await import('../stores/auth.js');
    useAuthStore().user = { id: 7, is_owner: false, permissions: ['legal.view'] };
    const counter = counting();

    try {
        await useTerminologyStore().load();
        useAuthStore().user = { id: 7, is_owner: false, permissions: ['legal.view', 'dashboard.view'] };
        await useTerminologyStore().load();
    } finally {
        counter.restore();
    }

    assert.equal(counter.calls.metrics.length, 1, 'asked once, and only once the reader had them');
});

test('a different company scope is a different question', async () => {
    /*
     * The cache is keyed by the question, not by the caller. The profile is computed from the
     * companies in scope and the catalogue is permission-filtered, so collapsing these two
     * into one answer would hand the switcher's narrowed scope the unnarrowed profile — which
     * is a defect of its own, recorded against the terminology store.
     */
    freshTab();
    const { useFilterStore } = await import('../stores/filters.js');
    const counter = counting();

    try {
        await loadMetricDictionary();
        useFilterStore().setCompanies([2, 1]);
        await useTerminologyStore().load();
    } finally {
        counter.restore();
    }

    assert.equal(counter.calls.metrics.length, 2);
    assert.deepEqual(counter.calls.metrics[0], null, 'the dictionary named companies it was not given');
    assert.deepEqual(counter.calls.metrics[1], { companies: [2, 1] });
});

test('a failed request is not remembered as an answer', async () => {
    // Both consumers treat a missing catalogue as "keep the defaults and say nothing", so a
    // cached rejection would make one dropped connection permanent for the rest of the tab.
    freshTab();
    const real = intelligence.metrics;
    let attempts = 0;
    intelligence.metrics = () => {
        attempts += 1;
        return attempts === 1 ? Promise.reject(new Error('offline')) : Promise.resolve({ data: [], meta: {} });
    };

    try {
        const { metricCatalogue } = await import('./metricsCatalogue.js');
        await metricCatalogue().catch(() => null);
        await metricCatalogue();
    } finally {
        intelligence.metrics = real;
    }

    assert.equal(attempts, 2);
});

test('the catalogue does not outlive the reader it was filtered for', async () => {
    freshTab();
    const { useAuthStore } = await import('../stores/auth.js');
    const counter = counting();

    try {
        await loadMetricDictionary();
        useAuthStore().forceSignOut();
        await loadMetricDictionary();
    } finally {
        counter.restore();
    }

    assert.equal(counter.calls.metrics.length, 2, "the next reader was handed the last one's catalogue");
});
