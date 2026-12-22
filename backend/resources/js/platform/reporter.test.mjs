import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

/*
 * The reporter runs on the unhappy path, which is the one place where new work is most likely to
 * make things worse. These cases hold the three properties that keep it safe: it never throws, it
 * never floods, and it never sends what it was not asked to.
 */
globalThis.window ??= {
    __PREMIER__: { apiBase: '/api/v1', release: 'build-137' },
    location: { pathname: '/finance' },
    innerWidth: 1280,
    innerHeight: 800,
    addEventListener() {},
};
globalThis.document ??= { documentElement: { lang: 'ar' } };
globalThis.navigator ??= { onLine: true };
function fakeStorage() {
    return {
        store: new Map(),
        getItem(k) { return this.store.has(k) ? this.store.get(k) : null; },
        setItem(k, v) { this.store.set(k, String(v)); },
        removeItem(k) { this.store.delete(k); },
    };
}

globalThis.localStorage ??= fakeStorage();

// `api/client.js` keeps the bearer token in sessionStorage and reads it on every request. Without
// one here the client throws before `fetch`, the reporter swallows it, and these cases would pass
// by sending nothing — the exact failure they exist to catch.
globalThis.sessionStorage ??= fakeStorage();

const posts = [];

globalThis.fetch = async (url, init) => {
    posts.push({ url: String(url), body: JSON.parse(init?.body ?? '{}') });

    return {
        ok: true,
        status: 202,
        headers: { get: () => null },
        json: async () => ({ accepted: true }),
        text: async () => '',
    };
};

const reporter = await import('./reporter.js');

beforeEach(() => {
    posts.length = 0;
    reporter.reset();
});

test('a fault is sent with what makes it reproducible and nothing from the screen', async () => {
    reporter.report('TypeError', 'Cannot read total of undefined', { trace: ['Finance.vue:42'] });

    await new Promise((resolve) => setTimeout(resolve, 10));

    assert.equal(posts.length, 1);

    const { body } = posts[0];

    assert.equal(body.surface, 'web');
    assert.equal(body.kind, 'TypeError');
    assert.equal(body.release, 'build-137');
    assert.deepEqual(body.trace, ['Finance.vue:42']);

    /*
     * The viewport and the language make a fault reproducible; what was on the screen is what the
     * server would have to scrub. A reporter that helpfully attached the current page's data would
     * be the leak the server's scrubbing exists to prevent.
     */
    assert.equal(body.context.viewport, '1280x800');
    assert.equal(body.context.language, 'ar');
    assert.ok(!('data' in body.context));
    assert.ok(!('user' in body));
});

test('one fault that fires a thousand times is sent once', async () => {
    /*
     * A render error in a component re-rendered every frame would otherwise post thousands of
     * reports a minute — the owner's monitoring bill, their server's load and their error list, all
     * consumed by one bug. The server groups by fingerprint anyway, so the thousandth copy adds
     * nothing the first did not.
     */
    for (let i = 0; i < 1000; i += 1) {
        reporter.report('TypeError', 'Cannot read total of undefined', { trace: ['Finance.vue:42'] });
    }

    await new Promise((resolve) => setTimeout(resolve, 10));

    assert.equal(posts.length, 1);
});

test('the reporter falls silent after a session ceiling', async () => {
    // A page that is going to flood floods immediately, so the ceiling is per session rather than
    // per minute: sixty a minute for an hour would still have been three and a half thousand.
    for (let i = 0; i < 200; i += 1) {
        reporter.report('TypeError', `a distinct fault number ${i}`, { trace: [`File.vue:${i}`] });
    }

    await new Promise((resolve) => setTimeout(resolve, 10));

    const { ceiling } = reporter.stats();

    assert.equal(posts.length, ceiling);
    assert.ok(ceiling <= 50, 'the ceiling is not a ceiling');
});

test('reporting never throws, whatever it is handed', () => {
    /*
     * This runs inside an error handler. A reporter that threw would turn one fault into two and
     * lose the first — which is the fault somebody actually needs.
     */
    assert.doesNotThrow(() => reporter.report('X', undefined));
    assert.doesNotThrow(() => reporter.report('X', null, { trace: 'not an array' }));
    assert.doesNotThrow(() => reporter.report('X', { nested: { deeply: true } }));
    assert.doesNotThrow(() => reporter.report(Symbol('x'), 'message'));
});

test('a failing report does not produce a second fault', async () => {
    // The network is already suspect — that is often why we are here.
    const original = globalThis.fetch;

    globalThis.fetch = async () => {
        throw new Error('the network is gone');
    };

    assert.doesNotThrow(() => reporter.report('TypeError', 'something'));

    await new Promise((resolve) => setTimeout(resolve, 10));

    globalThis.fetch = original;
});

test('stopping the reporter stops it', async () => {
    reporter.stop();
    reporter.report('TypeError', 'after sign-out');

    await new Promise((resolve) => setTimeout(resolve, 10));

    assert.equal(posts.length, 0);
});
