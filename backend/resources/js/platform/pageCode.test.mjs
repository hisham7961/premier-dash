import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

const kept = new Map();
globalThis.window ??= {
    __PREMIER__: { apiBase: '/api/v1' }, location: { pathname: '/' }, addEventListener() {},
    matchMedia: () => ({ matches: false, addEventListener() {} }),
    // What is said goes again after a while, and nothing here waits for it.
    setTimeout: () => 0,
};
globalThis.document ??= { documentElement: { lang: 'en' }, addEventListener() {}, createElement: () => ({}), createElementNS: () => ({}) };
Object.defineProperty(globalThis, 'navigator', { value: { onLine: true }, configurable: true, writable: true });
globalThis.sessionStorage = {
    getItem: (key) => kept.get(key) ?? null,
    setItem: (key, value) => kept.set(key, String(value)),
    removeItem: (key) => kept.delete(key),
};
globalThis.localStorage ??= globalThis.sessionStorage;

const { createPinia, setActivePinia } = await import('pinia');
const { useUiStore } = await import('../stores/ui.js');
const { openAnewWhereCodeIsGone } = await import('./pageCode.js');

const FINANCE = { fullPath: '/finance?from=2026-01-01' };
const GONE = new TypeError('Failed to fetch dynamically imported module: https://dash.example/build/assets/FinancePage-old.js');

/** A router that fails and arrives when it is told to, and the addresses that were opened anew. */
function started() {
    const opened = [];
    const router = {
        onError(answer) { router.fail = answer; },
        afterEach(answer) { router.arrive = answer; },
        resolve: (address) => ({ href: `/app${address}` }),
    };
    openAnewWhereCodeIsGone(router, (address) => opened.push(address));

    return { router, opened, said: () => useUiStore().toasts.map(({ message }) => message) };
}

beforeEach(() => {
    kept.clear();
    navigator.onLine = true;
    setActivePinia(createPinia());
});

test('an address whose code is gone after an update is opened anew, with all that it names', () => {
    const { router, opened, said } = started();
    router.fail(GONE, FINANCE);

    assert.deepEqual(opened, ['/app/finance?from=2026-01-01']);
    assert.deepEqual(said(), []);
});

test('every browser says it in its own words', () => {
    for (const words of [
        'error loading dynamically imported module: https://dash.example/build/assets/FinancePage-old.js',
        'Importing a module script failed.',
        'Unable to preload CSS for /build/assets/FinancePage-old.css',
    ]) {
        kept.clear();
        const { router, opened } = started();
        router.fail(new Error(words), FINANCE);
        assert.equal(opened.length, 1, words);
    }
});

test('it is tried once, and then the reader is told instead of being sent round', () => {
    const { router, opened, said } = started();
    router.fail(GONE, FINANCE);
    router.fail(GONE, FINANCE);

    assert.equal(opened.length, 1);
    assert.equal(said().length, 1);
});

test('an address that opened is tried anew the next time its code is gone', () => {
    const { router, opened } = started();
    router.fail(GONE, FINANCE);
    router.arrive(FINANCE, {}, undefined);
    router.fail(GONE, FINANCE);

    assert.equal(opened.length, 2);
});

test('without a network the page that is open stays', () => {
    navigator.onLine = false;
    const { router, opened, said } = started();
    router.fail(GONE, FINANCE);

    assert.deepEqual(opened, []);
    assert.equal(said().length, 1);
});

test('a fault of the page itself is left to whoever reports faults', () => {
    const { router, opened, said } = started();
    router.fail(new TypeError('Cannot read properties of undefined'), FINANCE);

    assert.deepEqual([opened, said()], [[], []]);
});
