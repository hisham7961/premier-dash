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
const { codeComes, codeComesWithThePress, openAnewWhereCodeIsGone } = await import('./pageCode.js');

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

test('the code of the page a window opens on is asked for at once, that of the page and of the center around it', async () => {
    const asked = [];
    const page = (name) => () => { asked.push(name); return Promise.resolve({}); };
    codeComes({ matched: [{ components: { default: page('center') } }, { components: { default: page('page') } }, { components: { default: { name: 'is there already' } } }, {}] });
    await new Promise((then) => { setTimeout(then); });
    assert.deepEqual(asked, ['center', 'page']);
});

test('what does not arrive there is left to the opening of the page, which asks again and tells it', async () => {
    let times = 0;
    codeComes({ matched: [{ components: { default: () => { times += 1; throw GONE; } } }, { components: { default: () => { times += 1; return Promise.reject(GONE); } } }] });
    await new Promise((then) => { setTimeout(then); });
    assert.equal(times, 2);
});

test('the code of a page is on its way as soon as a link to it is pressed', async () => {
    const asked = [];
    let press = null;
    const link = { getAttribute: () => '/finance?from=2026-01-01' };
    const router = { resolve: (way) => ({ matched: [{ components: { default: () => { asked.push(way); return Promise.resolve({}); } } }] }) };
    codeComesWithThePress(router, { addEventListener: (name, act) => { assert.equal(name, 'pointerdown'); press = act; } });
    press({ target: { closest: (what) => (what === 'a[href^="/"]' ? link : null) } });
    press({ target: { closest: () => null } });
    press({ target: {} });
    await new Promise((then) => { setTimeout(then); });
    assert.deepEqual(asked, ['/finance?from=2026-01-01']);
});
