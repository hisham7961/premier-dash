/*
 * The business-profile label resolver — V3 §15.
 *
 * The rule under test is "default, unless": a label only changes when the profile has a word
 * for that exact thing, in the locale being read, and the enabled activities agree on it.
 * Every other path keeps the default, and no path returns an empty label — a blank nav item
 * is a worse outcome than a retail owner reading "Orders".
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
 * Enough of a document for `@vue/runtime-dom` to load and for `applyDocumentLocale()` to set
 * `lang` and `dir` on. Not a DOM: nothing here renders a component, only the resolver and the
 * store are under test.
 */
globalThis.document = {
    documentElement: {},
    createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
};

const { computed, createApp } = await import('vue');
const { createPinia, setActivePinia } = await import('pinia');
const { resolveTerm, useTerminologyStore, TERM_KEYS } = await import('./terminology.js');
const { useFilterStore } = await import('./filters.js');
const { useAuthStore } = await import('./auth.js');
const { intelligence } = await import('../api/endpoints.js');
const { setLocale } = await import('../i18n/index.js');
const { readerScopedPlugin, forgetReaderScopedStores } = await import('./readerScoped.js');
const { forgetMetricCatalogue } = await import('../api/metricsCatalogue.js');

/**
 * A fresh Pinia, and a tab that remembers no selection.
 *
 * `useFilterStore` restores the selection from `sessionStorage`, which outlives a Pinia — so a
 * test that only replaced the Pinia would inherit whichever companies the test before it chose,
 * and the scope assertions below would be reading each other.
 */
function freshPinia() {
    globalThis.sessionStorage.removeItem('premier.filters');

    /*
     * Two module-level caches outlive a Pinia as well, and both have to go with it or a test
     * is reading the one before it:
     *
     *  - `api/metricsCatalogue.js` holds one promise per company scope, shared between this
     *    store and `useMetricDictionary` so that a cold page load asks `/analytics/metrics`
     *    once rather than twice. Across tests that sharing is a stale answer.
     *  - `stores/readerScoped.js` holds every store Pinia has made, so that sign-out can
     *    clear them all without anyone having to remember a new one. Stores belonging to a
     *    discarded Pinia must not stay in that set.
     *
     * And the plugin is installed here for the same reason `app.js` installs it: without it
     * `forceSignOut()` has no stores to reset, so the sign-out assertions below would be
     * passing against a mechanism that is not running.
     */
    forgetMetricCatalogue();
    forgetReaderScopedStores();

    const pinia = createPinia();
    pinia.use(readerScopedPlugin);
    /*
     * A Pinia plugin does not run until the Pinia is installed into an app — `pinia.use()`
     * queues it on `toBeInstalled` and `install()` is what moves it across. So the harness
     * installs one, with no component in it: without this the sign-out assertions below
     * would pass against a reset that never ran.
     */
    createApp({}).use(pinia);
    setActivePinia(pinia);
}

/**
 * Answer `/analytics/metrics` with `profile`, recording the query each call carried.
 *
 * Returns the recorded calls and a `restore`; every test that stubs must restore, or the next
 * one in the file is testing this stub.
 */
function stubMetrics(profileFor) {
    const real = intelligence.metrics;
    const calls = [];

    intelligence.metrics = (params) => {
        calls.push(params);

        return Promise.resolve({ data: [], meta: { profile: profileFor(params) } });
    };

    return { calls, restore: () => { intelligence.metrics = real; } };
}

/** The retail activity's table, exactly as `ActivityRegistry` declares it. */
const RETAIL = {
    kind: 'retail',
    configured: true,
    terminology: { order: 'Sale', orders: 'Sales', customer: 'Shopper' },
    terminology_ar: { order: 'عملية بيع', orders: 'عمليات البيع', customer: 'المتسوّق' },
    disputed_terms: [],
};

/** SaaS, which renames a customer but says nothing about a product. */
const SAAS = {
    kind: 'saas',
    configured: true,
    terminology: { order: 'Subscription', orders: 'Subscriptions', customer: 'Subscriber' },
    terminology_ar: { order: 'اشتراك', orders: 'الاشتراكات', customer: 'المشترك' },
    disputed_terms: [],
};

test('the profile\'s word replaces the default where the profile has one', () => {
    assert.equal(resolveTerm(RETAIL, 'orders', 'Orders', 'en'), 'Sales');
    assert.equal(resolveTerm(RETAIL, 'order', 'Order', 'en'), 'Sale');
    assert.equal(resolveTerm(RETAIL, 'customer', 'Customer', 'en'), 'Shopper');

    // Arabic is the default locale, so it is the case that matters most, not an afterthought.
    assert.equal(resolveTerm(RETAIL, 'orders', 'الطلبات', 'ar'), 'عمليات البيع');
    assert.equal(resolveTerm(RETAIL, 'customer', 'العملاء', 'ar'), 'المتسوّق');
    assert.equal(resolveTerm(SAAS, 'orders', 'الطلبات', 'ar'), 'الاشتراكات');
});

test('the default stands where the profile defines no word for that thing', () => {
    // Retail says nothing about products: a shop still sells products.
    assert.equal(resolveTerm(RETAIL, 'product', 'Product', 'en'), 'Product');
    assert.equal(resolveTerm(RETAIL, 'products', 'المنتجات', 'ar'), 'المنتجات');

    // SaaS says nothing about an undelivered quantity.
    assert.equal(resolveTerm(SAAS, 'qty_undelivered', 'Undelivered', 'en'), 'Undelivered');
});

test('the default stands when nobody has classified the business', () => {
    const unclassified = { kind: 'unclassified', configured: false, terminology: {}, terminology_ar: {} };

    assert.equal(resolveTerm(unclassified, 'orders', 'Orders', 'en'), 'Orders');
    assert.equal(resolveTerm(null, 'orders', 'Orders', 'en'), 'Orders');
    assert.equal(resolveTerm(undefined, 'orders', 'الطلبات', 'ar'), 'الطلبات');
    // Wholesale and e-commerce are configured profiles that declare no terminology at all.
    assert.equal(resolveTerm({ kind: 'wholesale', configured: true }, 'orders', 'Orders', 'en'), 'Orders');
});

test('a term the enabled activities disagree about keeps the default', () => {
    /*
     * Retail and services both rename an order, to different words. The server gives the word
     * to the first in registry order and names the term in `disputed_terms` so an interface can
     * decline to pick a side. Declining is the whole point: the owner enabled both and was never
     * asked which word wins.
     */
    const mixed = {
        kind: 'mixed',
        configured: true,
        terminology: { order: 'Sale', orders: 'Sales', customer: 'Shopper', product: 'Service', products: 'Services' },
        terminology_ar: { order: 'عملية بيع', orders: 'عمليات البيع', customer: 'المتسوّق', product: 'خدمة', products: 'الخدمات' },
        disputed_terms: ['order', 'orders'],
    };

    assert.equal(resolveTerm(mixed, 'orders', 'Orders', 'en'), 'Orders');
    assert.equal(resolveTerm(mixed, 'order', 'Order', 'en'), 'Order');
    assert.equal(resolveTerm(mixed, 'orders', 'الطلبات', 'ar'), 'الطلبات');

    // The terms they do agree on still change.
    assert.equal(resolveTerm(mixed, 'customer', 'Customer', 'en'), 'Shopper');
    assert.equal(resolveTerm(mixed, 'products', 'الخدمات-default', 'ar'), 'الخدمات');
});

test('a term with no Arabic word falls back to the Arabic default, never to the English word', () => {
    const halfTranslated = {
        kind: 'retail',
        configured: true,
        terminology: { orders: 'Sales' },
        terminology_ar: {},
        disputed_terms: [],
    };

    assert.equal(resolveTerm(halfTranslated, 'orders', 'الطلبات', 'ar'), 'الطلبات');
    // And the English reader still gets the word, because that half is present.
    assert.equal(resolveTerm(halfTranslated, 'orders', 'Orders', 'en'), 'Sales');
});

test('a blank or non-string word is not a label', () => {
    const blank = {
        configured: true,
        terminology: { orders: '   ', order: '', customer: null, product: 42 },
        terminology_ar: { orders: '', order: '  ' },
        disputed_terms: [],
    };

    assert.equal(resolveTerm(blank, 'orders', 'Orders', 'en'), 'Orders');
    assert.equal(resolveTerm(blank, 'order', 'Order', 'en'), 'Order');
    assert.equal(resolveTerm(blank, 'customer', 'Customer', 'en'), 'Customer');
    assert.equal(resolveTerm(blank, 'product', 'Product', 'en'), 'Product');
    assert.equal(resolveTerm(blank, 'orders', 'الطلبات', 'ar'), 'الطلبات');
});

test('a key the registry does not define is never renamed', () => {
    /*
     * `customers` is deliberately absent: the registry defines `customer` in the singular only,
     * and pluralising "المتسوّق" is guesswork rather than translation. A caller that asked for it
     * gets the default back rather than an invented word.
     */
    assert.ok(!TERM_KEYS.includes('customers'));

    const inventive = {
        configured: true,
        terminology: { customers: 'Shoppers', invoice: 'Bill' },
        terminology_ar: { customers: 'المتسوّقون' },
        disputed_terms: [],
    };

    assert.equal(resolveTerm(inventive, 'customers', 'Customers', 'en'), 'Customers');
    assert.equal(resolveTerm(inventive, 'invoice', 'Invoice', 'en'), 'Invoice');
});

test('no input makes the resolver return an empty label', () => {
    const cases = [null, undefined, {}, RETAIL, { terminology: null, terminology_ar: null }];

    for (const profile of cases) {
        for (const key of [...TERM_KEYS, 'nonsense']) {
            for (const code of ['ar', 'en']) {
                assert.notEqual(resolveTerm(profile, key, 'Fallback', code), '');
                // Even a caller that forgot its own default gets something readable.
                assert.notEqual(resolveTerm(profile, key, '', code), '');
                assert.notEqual(resolveTerm(profile, key, null, code), '');
            }
        }
    }
});

test('the store resolves against the locale the reader is on', () => {
    freshPinia();
    const store = useTerminologyStore();

    // Nothing loaded: every label is its default.
    assert.equal(store.term('orders', 'الطلبات'), 'الطلبات');
    assert.equal(store.hasTerms, false);

    store.$patch({ profile: RETAIL, status: 'ready' });

    setLocale('ar');
    assert.equal(store.term('orders', 'الطلبات'), 'عمليات البيع');
    assert.equal(store.term('products', 'المنتجات'), 'المنتجات');

    setLocale('en');
    assert.equal(store.term('orders', 'Orders'), 'Sales');
    assert.equal(store.term('products', 'Products'), 'Products');
    assert.equal(store.hasTerms, true);

    setLocale('ar');
});

test('a refused or failed catalogue leaves every default in place', async () => {
    freshPinia();
    const store = useTerminologyStore();

    const real = intelligence.metrics;
    intelligence.metrics = () => Promise.reject(new Error('403'));

    try {
        await store.load();
    } finally {
        intelligence.metrics = real;
    }

    assert.equal(store.status, 'unavailable');
    assert.equal(store.profile, null);
    assert.equal(store.term('orders', 'الطلبات'), 'الطلبات');
});

test('a reader who may not have the catalogue is not refused it on every page', async () => {
    freshPinia();
    const stub = stubMetrics(() => RETAIL);

    try {
        useAuthStore().user = { is_owner: false, permissions: ['legal.view'] };
        const store = useTerminologyStore();
        await store.load();

        assert.equal(stub.calls.length, 0);
        assert.equal(store.term('orders', 'Orders'), 'Orders');

        useAuthStore().user = { is_owner: false, permissions: ['dashboard.view'] };
        await store.load();
        assert.equal(stub.calls.length, 1, 'and one who may have it is asked for as before');
    } finally {
        stub.restore();
    }
});

test('the store reads the profile off the metrics response', async () => {
    freshPinia();
    const store = useTerminologyStore();

    const real = intelligence.metrics;
    let calls = 0;
    intelligence.metrics = () => {
        calls += 1;
        return Promise.resolve({ data: [], meta: { profile: SAAS } });
    };

    try {
        await store.load();
        // Idempotent: a second screen asking does not make a second request.
        await store.load();
    } finally {
        intelligence.metrics = real;
    }

    assert.equal(calls, 1);
    assert.equal(store.status, 'ready');
    assert.equal(store.term('orders', 'الطلبات'), 'الاشتراكات');
    assert.equal(store.term('customer', 'العميل'), 'المشترك');
});

test('a label computed from the store follows the profile when it lands', async () => {
    /*
     * The mechanism the navigation depends on. Every call site wraps `term()` in a `computed`,
     * because the profile arrives one request after the first paint: if reading it did not
     * register as a dependency, a reader who opened the app would keep the default label until
     * something else happened to re-render the sidebar.
     */
    freshPinia();
    const store = useTerminologyStore();

    const label = computed(() => store.term('orders', 'الطلبات'));
    assert.equal(label.value, 'الطلبات');

    const real = intelligence.metrics;
    intelligence.metrics = () => Promise.resolve({ data: [], meta: { profile: RETAIL } });

    try {
        await store.load();
    } finally {
        intelligence.metrics = real;
    }

    assert.equal(label.value, 'عمليات البيع');
});

test('a response with no profile is not a profile', async () => {
    freshPinia();
    const store = useTerminologyStore();

    const real = intelligence.metrics;
    intelligence.metrics = () => Promise.resolve({ data: [], meta: {} });

    try {
        await store.load();
    } finally {
        intelligence.metrics = real;
    }

    assert.equal(store.profile, null);
    assert.equal(store.term('orders', 'Orders'), 'Orders');
});

/*
 * ## The scope the words describe — V3 §7 and §9
 *
 * The server computes the profile from `CompanyContext`, so a request that names no company is
 * answered for whichever single company `ScopeSelection` fell back to. The store therefore
 * sends the switcher's selection and re-asks when it moves; without that, an owner whose grant
 * spans a retail and a SaaS company read the mixed profile for ever, with `order`/`orders`
 * disputed and so every default word standing, however they narrowed the scope.
 */

/** Retail and SaaS together: both rename an order, so the server names the term disputed. */
const MIXED = {
    kind: 'mixed',
    configured: true,
    terminology: { order: 'Sale', orders: 'Sales', customer: 'Shopper' },
    terminology_ar: { order: 'عملية بيع', orders: 'عمليات البيع', customer: 'المتسوّق' },
    disputed_terms: ['order', 'orders'],
};

test('the profile is asked for under the companies the switcher is on', async () => {
    freshPinia();
    const store = useTerminologyStore();
    useFilterStore().setCompanies([5, 3]);

    const stub = stubMetrics(() => RETAIL);

    try {
        await store.load();
    } finally {
        stub.restore();
    }

    assert.deepEqual(
        stub.calls,
        [{ companies: [5, 3] }],
        'the selection goes with the request, or the profile is some other scope\'s',
    );
});

test('an empty selection asks for nothing in particular, as it always did', async () => {
    freshPinia();
    const store = useTerminologyStore();

    const stub = stubMetrics(() => RETAIL);

    try {
        await store.load();
    } finally {
        stub.restore();
    }

    assert.deepEqual(stub.calls, [undefined], 'no selection is no parameter, not companies=[]');
});

test('narrowing the switcher re-resolves the profile', async () => {
    freshPinia();
    const store = useTerminologyStore();
    const filters = useFilterStore();
    filters.setCompanies([1, 2]);

    // The retail company alone is retail; with the SaaS one beside it the term is disputed.
    const stub = stubMetrics((params) => (params?.companies?.length === 1 ? RETAIL : MIXED));

    try {
        await store.load();
        assert.equal(store.term('orders', 'الطلبات'), 'الطلبات', 'disputed: the default stands');

        // What the scope switcher does. The store follows it, so nothing else has to.
        filters.setCompanies([1]);
        await store.load();
    } finally {
        stub.restore();
    }

    assert.deepEqual(stub.calls, [{ companies: [1, 2] }, { companies: [1] }]);
    assert.equal(store.term('orders', 'الطلبات'), 'عمليات البيع');
});

test('the same selection in another order is the same question, and costs no request', async () => {
    freshPinia();
    const store = useTerminologyStore();
    const filters = useFilterStore();
    filters.setCompanies([2, 1]);

    const stub = stubMetrics(() => RETAIL);

    try {
        await store.load();
        filters.setCompanies([1, 2]);
        await store.load();
    } finally {
        stub.restore();
    }

    assert.equal(stub.calls.length, 1);
});

/*
 * ## What a sign-out takes with it
 *
 * `TopBar` signs out with `router.push('/login')` — SPA navigation, no page reload — so
 * nothing in the tab resets Pinia between one reader and the next. These hold the residue
 * that left B reading A's business words.
 */

test('signing out empties the store, so the next reader is fetched afresh', async () => {
    freshPinia();
    const store = useTerminologyStore();
    const auth = useAuthStore();

    let answer = RETAIL;
    const stub = stubMetrics(() => answer);

    try {
        await store.load();
        assert.equal(store.term('orders', 'الطلبات'), 'عمليات البيع');

        // A reads their company's words; A signs out; B signs in on the same tab.
        auth.forceSignOut();

        assert.equal(store.status, 'idle', 'a ready store short-circuits every later load()');
        assert.equal(store.profile, null, "the last reader's business is not the next one's");
        assert.equal(store.term('orders', 'الطلبات'), 'الطلبات');

        answer = SAAS;
        await store.load();
    } finally {
        stub.restore();
    }

    assert.equal(stub.calls.length, 2, 'B was re-fetched rather than handed A\'s profile');
    assert.equal(store.term('orders', 'الطلبات'), 'الاشتراكات');
});

test('a reply already in flight when the session ends never lands', async () => {
    freshPinia();
    const store = useTerminologyStore();
    const auth = useAuthStore();

    const real = intelligence.metrics;
    let release = null;
    intelligence.metrics = () => new Promise((resolve) => { release = resolve; });

    try {
        const pending = store.load();

        // A's request is still open when A signs out. A promise cannot be cancelled, so the
        // answer arrives — into a store that no longer belongs to the person who asked.
        auth.forceSignOut();
        release({ data: [], meta: { profile: RETAIL } });
        await pending;
    } finally {
        intelligence.metrics = real;
    }

    assert.equal(store.status, 'idle');
    assert.equal(store.profile, null);
    assert.equal(store.term('orders', 'الطلبات'), 'الطلبات');
});

test('an expired session clears the words too, not only the explicit sign-out', async () => {
    // `forceSignOut('expired')` is what the 401 handler calls, and it is the same residue.
    freshPinia();
    const store = useTerminologyStore();

    const stub = stubMetrics(() => RETAIL);

    try {
        await store.load();
    } finally {
        stub.restore();
    }

    useAuthStore().forceSignOut('expired');

    assert.equal(store.status, 'idle');
    assert.equal(store.scope, null);
});
