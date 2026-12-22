/*
 * What a sign-out takes with it, and what a saved selection is allowed to claim.
 *
 * `forceSignOut()` promised, in a comment, that "anything else this reader's session put in a
 * store goes with them", and cleared exactly one store by hand. Two others were not cleared,
 * and both are reachable on the default path with no reload between two readers — `TopBar`
 * signs out with `router.push('/login')`:
 *
 *  - `ui.askSubject` held `{kind: 'invoice', id: 9014, label: 'INV/2026/0014 — Gulfline
 *    Hospital'}`, and `AskPanel` prints that label as its own heading. The panel unmounts at
 *    the login screen (`App.vue` goes bare when nobody is authenticated) and re-mounts, with
 *    the stale subject, the moment the next reader is signed in. The server re-resolves the
 *    subject from scratch and refuses one this reader may not see, so no figure and no record
 *    crosses — but the caption is a customer's name and an invoice number.
 *  - `filters` held the previous reader's period, currency and company selection, and
 *    `restore()` validated the range and the tax presentation — the two that would make a
 *    request fail — and not the companies, which is the field that carries authority. The
 *    next reader's first screens were read under a scope they never chose, and a stale id
 *    could not be cleared through the interface because the only control writes it back.
 *
 * The cause of both is the same and it is the enumeration: a store written after that line
 * opted out of the reset by existing. So the thing under test here is not "ui is cleared" and
 * "filters is cleared" but "every store is cleared, and a new one cannot escape".
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
};
// Node defines `navigator` as a getter, so the ui store's `navigator.onLine` is read off
// the real one rather than a stub.
globalThis.localStorage = {
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
};
globalThis.document = {
    documentElement: { setAttribute() {} },
    createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
};
// `ui.resolvedTheme` asks for the system preference when the stored theme is 'system'.
globalThis.window.matchMedia = () => ({ matches: false });

const { createApp } = await import('vue');
const { createPinia, defineStore, setActivePinia } = await import('pinia');
const {
    readerScopedPlugin,
    resetReaderScopedStores,
    registerReaderScopedReset,
    forgetReaderScopedStores,
} = await import('./readerScoped.js');
const { useAuthStore } = await import('./auth.js');
const { useUiStore } = await import('./ui.js');
const { useFilterStore } = await import('./filters.js');
const { forgetMetricCatalogue } = await import('../api/metricsCatalogue.js');

/** A tab as the application builds it: the plugin installed before any store is used. */
function freshTab() {
    globalThis.sessionStorage._v = {};
    forgetMetricCatalogue();
    forgetReaderScopedStores();

    const pinia = createPinia();
    pinia.use(readerScopedPlugin);
    // A Pinia plugin is queued by `use()` and only runs once the Pinia is installed into an
    // app, so the harness installs one. Without it this file would test nothing.
    createApp({}).use(pinia);
    setActivePinia(pinia);

    return pinia;
}

test("the assistant's subject does not survive the reader who opened it", () => {
    freshTab();
    const ui = useUiStore();
    const auth = useAuthStore();

    ui.askSubject = { kind: 'invoice', id: 9014, label: 'INV/2026/0014 — Gulfline Hospital' };

    auth.forceSignOut();

    assert.equal(ui.askSubject, null, "the next reader's assistant is headed with the last one's invoice");
});

test("the period, the currency and the companies do not survive them either", () => {
    freshTab();
    const filters = useFilterStore();
    const auth = useAuthStore();

    filters.setRange('this_year');
    filters.setCompanies([3, 7]);
    filters.setCurrency('USD');
    filters.setTax('including');

    auth.forceSignOut();

    assert.equal(filters.range, 'last_30_days');
    assert.deepEqual(filters.companies, []);
    assert.equal(filters.currency, null);
    assert.equal(filters.tax, 'excluding');

    // And not out of `sessionStorage` on the next read, either: this store's `state()` reads
    // what it persisted, so `$reset()` alone would hand the selection straight back.
    assert.equal(globalThis.sessionStorage.getItem('premier.filters'), null);
    assert.deepEqual(useFilterStore().companies, []);
});

test('a store nobody remembered to list is cleared all the same', () => {
    /*
     * The regression that matters. Both findings above were a store added after a
     * hand-written line, so the test is a store added after everything: if this one is
     * cleared, the next one will be too.
     */
    freshTab();
    const useLater = defineStore('a-store-written-later', {
        state: () => ({ somethingOfTheirs: null }),
    });

    const later = useLater();
    later.somethingOfTheirs = 'the last reader typed this';

    useAuthStore().forceSignOut();

    assert.equal(later.somethingOfTheirs, null, 'a store added later escapes the sign-out');
});

test('state outside Pinia is cleared too', () => {
    // `useMetricDictionary` and the shared metric catalogue are module globals, so a
    // Pinia-only plugin would never reach them — and both hold permission-filtered content.
    freshTab();
    let cleared = 0;
    const unregister = registerReaderScopedReset(() => { cleared += 1; });

    try {
        useAuthStore().forceSignOut();
        assert.equal(cleared, 1);
    } finally {
        unregister();
    }
});

test('the sign-out keeps the reason it is about to show', () => {
    /*
     * The auth store opts out, and must: `forceSignOut('expired')` has just written the
     * reason the login screen renders, and a generic `$reset()` over every store would wipe
     * it on the way past.
     */
    freshTab();
    const auth = useAuthStore();

    auth.forceSignOut('expired');

    assert.equal(auth.endedReason, 'expired');
    assert.equal(auth.status, 'guest');
    assert.equal(auth.user, null);
});

test('the application installs the plugin, and before it uses a store', () => {
    /*
     * The whole mechanism rests on this one line. A Pinia plugin only sees stores created
     * after the Pinia is installed into the app, so `pinia.use()` has to come first — and if
     * it were dropped, sign-out would quietly stop clearing anything and look exactly as it
     * does now.
     */
    const app = readFileSync(new URL('../app.js', import.meta.url), 'utf8');

    const registers = app.indexOf('pinia.use(readerScopedPlugin)');
    const installs = app.indexOf('app.use(pinia)');
    const firstStore = Math.min(
        ...['useAuthStore(', 'useUiStore(', 'useFilterStore(']
            .map((call) => app.indexOf(call, app.indexOf('const app = createApp')))
            .filter((at) => at !== -1),
    );

    assert.notEqual(registers, -1, 'app.js does not install the reader-scoped plugin');
    assert.notEqual(installs, -1, 'app.js does not install Pinia');
    assert.ok(registers < installs, 'the plugin is registered after Pinia is installed');
    assert.ok(installs < firstStore, 'a store is used before Pinia is installed into the app');
});

/*
 * ── A saved selection is not a grant ──────────────────────────────────────────────────────
 */

test('a company the reader was not granted is dropped from a restored selection', () => {
    freshTab();
    const filters = useFilterStore();

    filters.setCompanies([1, 2, 9]);
    // What `auth.companies` carries: the companies the server says this reader may see.
    filters.confineToGranted([{ id: 1, name: 'Premier Kuwait' }, { id: 2, name: 'Premier Dubai' }]);

    assert.deepEqual(filters.companies, [1, 2], 'an id outside the grant is still selected');
    assert.deepEqual(
        JSON.parse(globalThis.sessionStorage.getItem('premier.filters')).companies,
        [1, 2],
        'the narrowed selection was not written back, so the next read restores the stale id',
    );
});

test('an empty grant changes nothing, because it means nothing is known yet', () => {
    // `auth.companies` is empty before `/auth/me` lands. Confining against it then would
    // clear a perfectly good selection on every page load.
    freshTab();
    const filters = useFilterStore();

    filters.setCompanies([1, 2]);
    filters.confineToGranted([]);
    assert.deepEqual(filters.companies, [1, 2]);

    filters.confineToGranted(null);
    assert.deepEqual(filters.companies, [1, 2]);
});

test('a tab with no selection of its own names the company the server answers for', () => {
    freshTab();
    const filters = useFilterStore();

    filters.confineToGranted([{ id: 1 }, { id: 2 }], [2], true);
    assert.deepEqual(filters.companies, [2]);
    assert.deepEqual(filters.query.companies, [2], 'the read leaves it to the server to guess');

    // Nor one whose saved selection was another reader's.
    filters.setCompanies([9, 10]);
    filters.confineToGranted([{ id: 1 }, { id: 2 }], [1], true);
    assert.deepEqual(filters.companies, [1]);
});

test('a selection this tab made is not moved by what another device chose last', () => {
    freshTab();
    const filters = useFilterStore();

    filters.setCompanies([1]);
    filters.confineToGranted([{ id: 1 }, { id: 2 }], [2], true);

    assert.deepEqual(filters.companies, [1]);
});

test('a combination is dropped with the permission it needs', () => {
    // The server refuses it on every read, so a tab that kept it would show nothing but errors.
    freshTab();
    const filters = useFilterStore();

    filters.setCompanies([1, 2]);
    filters.confineToGranted([{ id: 1 }, { id: 2 }], [2], false);

    assert.deepEqual(filters.companies, [2]);
});

test('the restored selection is confined wherever the grant arrives', () => {
    // The call site, read rather than run: `auth` learns the companies from `/auth/me`, and
    // the selection saved on this tab has to be intersected with them at that moment.
    const auth = readFileSync(new URL('./auth.js', import.meta.url), 'utf8');
    assert.match(auth, /confineToGranted\(/, 'nothing confines the saved selection to the grant');
    assert.match(auth, /selected_company_ids/, 'the company the server answers for is not adopted');
});
