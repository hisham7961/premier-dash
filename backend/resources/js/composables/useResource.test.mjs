/*
 * A reply computed for the scope you have left must never land on the screen.
 *
 * This is §49's property 13 in `docs/v3/ISOLATION_TEST_MATRIX.md`, and the matrix recorded it as
 * NOT PROVEN for a reason worth keeping in view: the server genuinely cannot stop a browser
 * rendering a reply to a request issued under the previous company scope. What it can do — and
 * what every panel on the web client goes through `useResource` to get — is abort the older
 * request and refuse its payload if it arrives anyway.
 *
 * Both halves matter. Aborting alone is not enough, because `fetch` may already have the bytes
 * when `abort()` is called and a promise that has resolved will still resolve. So the guard is
 * the second check: a payload whose own signal is aborted is dropped rather than assigned. The
 * failure it prevents is not cosmetic. Switch from company A to company B while A's dashboard is
 * in flight, and without this the reader is looking at A's revenue under B's heading, with
 * nothing on the screen saying so.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

// `api/client.js` reads `window.__PREMIER__` at module load, and `useResource` imports its
// error class, so the browser globals are stubbed before the dynamic import — the same shape
// `api/client.test.mjs` uses.
globalThis.window = {};
globalThis.sessionStorage = {
    getItem: () => null,
    setItem: () => {},
    removeItem: () => {},
};

const { useResource } = await import('./useResource.js');

/*
 * A loader that records the signal it was handed and hands each call its own promise, so a test
 * can resolve one request and leave the other pending.
 *
 * The per-call promise is the whole point, and a first draft of this file got it wrong: with one
 * shared promise both calls resolve together, the live one assigns the payload perfectly
 * correctly, and the stale-payload test fails while the code it is testing is right.
 */
function recorder() {
    const calls = [];

    const loader = (signal, ...args) => {
        let release;
        let fail;
        const promise = new Promise((resolve, reject) => { release = resolve; fail = reject; });
        calls.push({ signal, args, release, fail });
        return promise;
    };

    return { loader, calls };
}

test('a newer request aborts the one before it', async () => {
    const { loader, calls } = recorder();
    const resource = useResource(loader);

    const pending = resource.load('company A');
    assert.equal(calls.length, 1);
    assert.equal(calls[0].signal.aborted, false);

    // A second load on the same resource is what a company switch looks like from in here.
    resource.load('company B');

    assert.equal(calls[0].signal.aborted, true, 'the first request was not aborted');
    assert.equal(calls[1].signal.aborted, false, 'the request that replaced it was aborted too');

    calls[0].release({ revenue: 'company A' });
    await pending;
});

test('a payload that arrives after its own request was abandoned never becomes the data', async () => {
    const { loader, calls } = recorder();
    const resource = useResource(loader);

    const pending = resource.load('company A');
    resource.load('company B');                  // abandons the first; its own request stays pending

    calls[0].release({ revenue: 'company A' });   // ...and the abandoned one answers anyway
    const returned = await pending;

    assert.equal(returned, null, 'the abandoned request returned its payload to the caller');
    assert.equal(resource.data.value, null, "company A's answer reached the screen");
    assert.notEqual(resource.state.value, 'ready', 'a stale answer put the panel in its ready state');
});

test('an abandoned request is not reported to the reader as a failure', async () => {
    // A loader that rejects the way `fetch` does when its signal is aborted mid-flight.
    const resource = useResource((signal) => new Promise((_resolve, reject) => {
        signal.addEventListener('abort', () => {
            const error = new Error('aborted');
            error.name = 'AbortError';
            reject(error);
        });
    }));

    const pending = resource.load();
    resource.load();                       // aborts the first, which rejects

    assert.equal(await pending, null);
    assert.equal(resource.error.value, null, 'an abort was surfaced as an error');
    assert.equal(resource.blocked.value, false, 'an abort put the panel into a blocked state');
});

test('the answer to the request that was not abandoned does land', async () => {
    const { loader, calls } = recorder();
    const resource = useResource(loader);

    const pending = resource.load('company B');
    calls[0].release({ revenue: 'company B' });

    assert.deepEqual(await pending, { revenue: 'company B' });
    assert.deepEqual(resource.data.value, { revenue: 'company B' });
    assert.equal(resource.state.value, 'ready');
});

test('a page that renews itself keeps the last that was known where nobody can be reached, and says that it is old', async () => {
    const { ApiError } = await import('../api/client.js');
    const answers = [{ stuck: 2 }, new ApiError(0), new ApiError(503), { stuck: 3 }, new ApiError(0), new ApiError(500)];
    const resource = useResource(async () => { const next = answers.shift(); if (next instanceof Error) throw next; return next; });
    const now = () => [resource.data.value?.stuck ?? null, resource.state.value, resource.isOld.value];

    await resource.load();
    assert.deepEqual(now(), [2, 'ready', false]);
    await resource.again();
    assert.deepEqual(now(), [2, 'ready', true], 'an answer that could not be renewed went, or stands there as if it were new');
    await resource.load();
    assert.deepEqual(now(), [2, 'ready', true], 'pressing for it anew takes away what was known');
    await resource.again();
    assert.deepEqual(now(), [3, 'ready', false]);
    await resource.load();
    assert.equal(resource.state.value, 'offline', 'whoever asks by hand is told that nobody could be reached');
    await resource.again();
    assert.equal(resource.state.value, 'error', 'a server that answers with a fault is no old answer');
});
