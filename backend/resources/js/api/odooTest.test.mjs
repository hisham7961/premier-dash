/*
 * Hotfix regression: "Test the connection" must send `confirm: true`.
 *
 * The server validates `confirm` as required+accepted, so a bare POST came back 422
 * "The confirm field is required." and the live JSON-2 test could never run.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const store = new Map();
globalThis.window = {};
globalThis.sessionStorage = {
    getItem: (key) => (store.has(key) ? store.get(key) : null),
    setItem: (key, value) => store.set(key, String(value)),
    removeItem: (key) => store.delete(key),
};

const { setToken, ApiError } = await import('./client.js');
const { admin } = await import('./endpoints.js');

function respond(status, payload) {
    return { ok: status >= 200 && status < 300, status, text: async () => JSON.stringify(payload) };
}

test('testOdoo posts confirm: true to the connection test route', async () => {
    setToken('token-abc');
    const calls = [];
    globalThis.fetch = async (url, options) => {
        calls.push({ url, method: options.method, body: options.body });
        return respond(200, { data: {}, meta: { result: { ok: true } } });
    };

    await admin.testOdoo(1);

    assert.equal(calls.length, 1);
    assert.equal(calls[0].method, 'POST');
    assert.match(String(calls[0].url), /\/admin\/odoo\/1\/test$/);
    assert.deepEqual(JSON.parse(calls[0].body), { confirm: true });
});

test('a failed connection test surfaces the server message', async () => {
    setToken('token-abc');
    globalThis.fetch = async () => respond(502, { error: 'connection_failed', message: 'Odoo rejected the API key.' });

    await assert.rejects(() => admin.testOdoo(1), (error) => {
        assert.ok(error instanceof ApiError);
        assert.equal(error.status, 502);
        assert.equal(error.message, 'Odoo rejected the API key.');
        return true;
    });
});
