import { test } from 'node:test';
import assert from 'node:assert/strict';

import en from './en.js';

/*
 * `i18n/index.js` reaches `api/client.js`, which reads `window.__PREMIER__` the moment it loads —
 * the app's bootstrap data, injected into the page by the server. Node has no `window`, so one is
 * stood up here rather than the module being refactored to tolerate its absence: the module is
 * correct as it is, and a browser global faked in a test is cheaper than an indirection in the
 * shipping code that exists only for the test.
 */
globalThis.window ??= { __PREMIER__: { locale: 'ar', apiBase: '/api/v1' } };
globalThis.document ??= {
    documentElement: {},

    // Vue's reactivity warms up by creating a node; it never touches the result here.
    createElement: () => ({ style: {}, setAttribute() {}, appendChild() {} }),
    createTextNode: () => ({}),
    querySelector: () => null,
    addEventListener() {},
};
globalThis.localStorage ??= {
    store: new Map(),
    getItem(key) { return this.store.has(key) ? this.store.get(key) : null; },
    setItem(key, value) { this.store.set(key, String(value)); },
    removeItem(key) { this.store.delete(key); },
};

/*
 * A language the owner adds in the dashboard has to reach this bundle without a release, and three
 * things have to be true for that to be safe.
 */
test('a served language layers over the compiled one and never replaces it', async () => {
    const i18n = await import('./index.js');

    i18n.adoptServedLocales([
        { code: 'ar', native_name: 'العربية', direction: 'rtl', is_built_in: true },
        { code: 'en', native_name: 'English', direction: 'ltr', is_built_in: true },
        { code: 'fa', native_name: 'فارسی', direction: 'rtl', is_built_in: false, coverage: { percent: 0 } },
    ]);

    i18n.adoptServedMessages('fa', { 'nav.dashboard': 'داشبورد' });
    i18n.setLocale('fa', true);

    // The one served key.
    assert.equal(i18n.t('nav.dashboard'), 'داشبورد');

    /*
     * And everything else still reads, in English, rather than rendering as a key. A language at 2%
     * must leave a usable screen — otherwise nobody can add one incrementally, which is the whole
     * feature.
     */
    assert.notEqual(i18n.t('nav.reports'), 'nav.settings');
    assert.equal(typeof i18n.t('nav.reports'), 'string');
});

test('direction comes from the language, not from a comparison with Arabic', async () => {
    const i18n = await import('./index.js');

    i18n.adoptServedLocales([
        { code: 'ar', native_name: 'العربية', direction: 'rtl', is_built_in: true },
        { code: 'en', native_name: 'English', direction: 'ltr', is_built_in: true },
        { code: 'fa', native_name: 'فارسی', direction: 'rtl', is_built_in: false },
    ]);

    i18n.setLocale('fa', true);

    /*
     * `locale === 'ar' ? 'rtl' : 'ltr'` was right while there were two languages, and would render
     * Persian as a left-to-right page in a right-to-left script — the one i18n bug a reader cannot
     * work around.
     */
    assert.equal(i18n.direction.value, 'rtl');

    i18n.setLocale('en', true);
    assert.equal(i18n.direction.value, 'ltr');
});

test('the compiled languages stay on the menu whatever the server says', async () => {
    const i18n = await import('./index.js');

    // A server that answered with nothing — unreachable, or misconfigured.
    i18n.adoptServedLocales([]);

    const codes = i18n.LOCALES.map((l) => l.key).sort();

    assert.deepEqual(codes, ['ar', 'en'], 'the app would have had no language at all');
});

test('a reader on a withdrawn language is moved rather than left on a half-broken screen', async () => {
    const i18n = await import('./index.js');

    i18n.adoptServedLocales([
        { code: 'ar', native_name: 'العربية', direction: 'rtl', is_built_in: true },
        { code: 'en', native_name: 'English', direction: 'ltr', is_built_in: true },
        { code: 'fa', native_name: 'فارسی', direction: 'rtl', is_built_in: false },
    ]);
    i18n.setLocale('fa', true);
    assert.equal(i18n.locale.value, 'fa');

    // The owner withdraws it.
    i18n.adoptServedLocales([
        { code: 'ar', native_name: 'العربية', direction: 'rtl', is_built_in: true },
        { code: 'en', native_name: 'English', direction: 'ltr', is_built_in: true },
    ]);

    assert.equal(i18n.locale.value, 'ar', 'the reader was left on a language that is gone');
});

test('replacing a served dictionary drops a translation the owner deleted', async () => {
    const i18n = await import('./index.js');

    i18n.adoptServedLocales([
        { code: 'ar', native_name: 'العربية', direction: 'rtl', is_built_in: true },
        { code: 'fa', native_name: 'فارسی', direction: 'rtl', is_built_in: false },
    ]);

    // Found rather than guessed, for the same reason as above.
    const key = `nav.${Object.keys(en.nav).find((k) => k !== 'dashboard' && typeof en.nav[k] === 'string')}`;

    i18n.adoptServedMessages('fa', { 'nav.dashboard': 'داشبورد', [key]: 'تنظیمات' });
    i18n.setLocale('fa', true);

    assert.equal(i18n.t(key), 'تنظیمات');

    // The owner deletes that one translation.
    i18n.adoptServedMessages('fa', { 'nav.dashboard': 'داشبورد' });

    /*
     * A merge would have left the removed string in memory until the next reload, and the owner
     * correcting a mistranslation by deleting it would have watched nothing happen.
     */
    assert.notEqual(i18n.t('nav.reports'), 'تنظیمات');
});
