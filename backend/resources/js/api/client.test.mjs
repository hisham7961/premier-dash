/*
 * The API client's refusal handling, with `fetch` and `sessionStorage` stubbed.
 *
 * The case that matters here is SEC-03's re-authentication window: an administrative request
 * comes back 403 `reauth_required`, the shell raises a password prompt, and the request must
 * then be sent again by itself. A client that treated that refusal as a sign-out, or that
 * retried for ever, would each be worse than not having the window at all.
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

const client = await import('./client.js');
const { api, ApiError, setAdviceHandler, setAuthorityHandler, setForbiddenHandler, setReauthHandler, setRequestLocale, setUnauthenticatedHandler, setToken, getToken } = client;

function respond(status, payload) {
    return {
        ok: status >= 200 && status < 300,
        status,
        text: async () => (payload === undefined ? '' : JSON.stringify(payload)),
    };
}

/** Queue a scripted sequence of responses and record what was asked for. */
function scriptFetch(responses) {
    const calls = [];
    globalThis.fetch = async (url, options) => {
        calls.push({ url, method: options.method, body: options.body });
        const next = responses.shift();
        if (!next) throw new Error('fetch called more times than the script allows');
        return next;
    };
    return calls;
}

test.beforeEach(() => {
    store.clear();
    setToken('token-abc');
    setUnauthenticatedHandler(() => {});
    setReauthHandler(async () => false);
});

test('a reauth refusal is not a sign-out', async () => {
    scriptFetch([respond(403, { error: 'reauth_required', window_minutes: 15 })]);

    await assert.rejects(
        () => api.patch('/admin/users/1', { name: 'Renamed' }),
        (error) => {
            assert.ok(error instanceof ApiError);
            assert.equal(error.needsReauth, true);
            assert.equal(error.isUnauthenticated, false);
            return true;
        },
    );

    assert.equal(getToken(), 'token-abc', 'the token was thrown away over a password prompt');
});

test('confirming the password sends the original request again, unchanged', async () => {
    const calls = scriptFetch([
        respond(403, { error: 'reauth_required', window_minutes: 15 }),
        respond(200, { data: { id: 1, name: 'Renamed' } }),
    ]);

    let promptedWith = null;
    setReauthHandler(async (error) => {
        promptedWith = error.payload.window_minutes;
        return true;
    });

    const result = await api.patch('/admin/users/1', { name: 'Renamed' });

    assert.deepEqual(result, { data: { id: 1, name: 'Renamed' } });
    assert.equal(promptedWith, 15, 'the prompt was not told how long the window lasts');
    assert.equal(calls.length, 2);
    assert.equal(calls[0].method, 'PATCH');
    assert.equal(calls[1].method, 'PATCH');
    assert.equal(calls[0].url, calls[1].url);
    assert.equal(calls[1].body, JSON.stringify({ name: 'Renamed' }), 'the retry lost the body');
});

test('cancelling the prompt lets the original request fail', async () => {
    const calls = scriptFetch([respond(403, { error: 'reauth_required', window_minutes: 15 })]);
    setReauthHandler(async () => false);

    await assert.rejects(() => api.post('/admin/users', { name: 'New' }), ApiError);
    assert.equal(calls.length, 1, 'a cancelled prompt still sent the request again');
});

test('a second refusal is reported rather than retried for ever', async () => {
    const calls = scriptFetch([
        respond(403, { error: 'reauth_required', window_minutes: 15 }),
        respond(403, { error: 'reauth_required', window_minutes: 15 }),
    ]);

    let prompts = 0;
    setReauthHandler(async () => {
        prompts += 1;
        return true;
    });

    await assert.rejects(() => api.delete('/admin/users/2'), ApiError);
    assert.equal(calls.length, 2, 'the client kept retrying');
    assert.equal(prompts, 1, 'the reader was asked for a password more than once');
});

test('an ordinary 403 does not raise the password prompt', async () => {
    scriptFetch([respond(403, { error: 'forbidden', message: 'You do not have permission to do this.' })]);

    let prompts = 0;
    setReauthHandler(async () => {
        prompts += 1;
        return true;
    });

    await assert.rejects(() => api.get('/finance'), (error) => error.needsReauth === false);
    assert.equal(prompts, 0);
});

test('a 401 clears the token and calls the sign-out handler', async () => {
    scriptFetch([respond(401, { error: 'unauthenticated' })]);

    let signedOut = 0;
    setUnauthenticatedHandler(() => {
        signedOut += 1;
    });

    await assert.rejects(() => api.get('/dashboard'), ApiError);
    assert.equal(getToken(), null);
    assert.equal(signedOut, 1);
});

test('what a policy said about an operation that went ahead reaches the shell, for a file as for an answer', async () => {
    const said = [];
    setAdviceHandler((message) => said.push(message));

    const advised = (status, message) => ({
        ...respond(status, { data: 1 }),
        headers: new Headers(message ? { 'X-Guardrail-Message': encodeURIComponent(message) } : {}),
    });
    scriptFetch([advised(200, 'A breach is on record.'), advised(200, 'توجد مخالفة مسجَّلة.'), advised(200, null), advised(409, 'Not advice: it was stopped.')]);

    await api.post('/analytics/query/export', {});
    await api.raw('/admin/reconciliation/export');
    await api.get('/exports');
    await assert.rejects(() => api.post('/exports', {}));

    assert.deepEqual(said, ['A breach is on record.', 'توجد مخالفة مسجَّلة.']);
    setAdviceHandler(() => {});
});

test('advice cut short on the way does not make what went ahead look as if it had failed', async () => {
    const said = [];
    setAdviceHandler((message) => said.push(message));
    scriptFetch([{ ...respond(200, { data: 1 }), headers: new Headers({ 'X-Guardrail-Message': '%D8%AA%D9' }) }]);

    assert.deepEqual(await api.post('/exports', {}), { data: 1 });
    assert.deepEqual(said, []);
    setAdviceHandler(() => {});
});

test('a refusal is heard of before the page is told, and being asked for the password is not one', async () => {
    const order = [];
    setForbiddenHandler(async ({ error }) => { order.push(`heard ${error}`); });
    scriptFetch([
        respond(403, { error: 'engagement_revoked' }),
        respond(403, { error: 'engagement_ended' }),
        respond(403, { error: 'reauth_required' }),
        respond(404, { error: 'not_found' }),
    ]);

    for (const ask of [() => api.get('/legal/filings'), () => api.raw('/legal/portal/entities/1/documents/2/download'), () => api.post('/legal/tasks'), () => api.get('/legal/filings/9')]) {
        await ask().catch(({ error }) => order.push(`told ${error}`));
    }

    assert.deepEqual(order, ['heard engagement_revoked', 'told engagement_revoked', 'heard engagement_ended', 'told engagement_ended', 'told reauth_required', 'told not_found']);
    setForbiddenHandler(async () => {});
});

test('a request that failed says why in the language on screen, and never in a machine\u2019s words', async () => {
    const saying = async (answer, locale) => {
        setRequestLocale(locale, { unreached: 'No connection', unreadable: 'The server could not answer.' });
        globalThis.fetch = typeof answer === 'function' ? answer : async () => answer;

        return (await api.get('/exports').catch((error) => error)).message;
    };
    const both = respond(422, { message: 'Choose a period.', message_ar: 'اختر فترة.' });

    assert.equal(await saying(both, 'en'), 'Choose a period.');
    assert.equal(await saying(both, 'ar'), 'اختر فترة.');
    assert.equal(await saying(respond(422, { message: 'اختر فترة.' }), 'ar'), 'اختر فترة.', 'the server already answered in the reader\u2019s language');
    assert.equal(await saying(() => { throw new TypeError('Failed to fetch'); }, 'en'), 'No connection');
    assert.equal(await saying({ ok: false, status: 502, text: async () => '<html><title>502 Bad Gateway</title></html>' }, 'en'), 'The server could not answer.');
    assert.equal(await saying(respond(500), 'en'), 'The server could not answer.');
});

/* ── The rights an answer was given under ────────────────────────────────────────────────── */

const under = (mark, status, payload) => ({ ...respond(status, payload), headers: new Headers({ 'X-Authority': mark }) });

test('what was read under other rights is read once more, and what was written is not written twice', async (t) => {
    const heard = [];
    setAuthorityHandler(async (mark) => { heard.push(mark); return mark === 'new'; });
    t.after(() => setAuthorityHandler(async () => false));

    const reading = scriptFetch([under('new', 200, { data: 'before' }), under('new', 200, { data: 'after' })]);
    assert.deepEqual(await api.get('/orders'), { data: 'after' });
    assert.equal(reading.length, 2);

    const writing = scriptFetch([under('new', 200, { data: 'saved' })]);
    assert.deepEqual(await api.post('/targets', { name: 'EXAMPLE' }), { data: 'saved' });
    assert.equal(writing.length, 1);

    const same = scriptFetch([under('held', 200, { data: 'one' })]);
    assert.deepEqual(await api.get('/orders'), { data: 'one' });
    assert.equal(same.length, 1);

    // Who somebody is is asked in order to know the mark, so it is never asked again for its sake.
    const me = scriptFetch([under('new', 200, { user: { id: 1 } })]);
    await api.get('/auth/me');
    assert.equal(me.length, 1);
    assert.deepEqual(heard, ['new', 'new', 'new', 'held']);
});

test('a refusal under other rights is heard as well, and stays a refusal', async (t) => {
    const heard = [];
    setAuthorityHandler(async (mark) => { heard.push(mark); return true; });
    t.after(() => setAuthorityHandler(async () => false));

    const calls = scriptFetch([under('new', 403, { error: 'forbidden' })]);
    await assert.rejects(() => api.get('/orders'), (error) => error.status === 403);
    assert.equal(calls.length, 1);
    assert.deepEqual(heard, ['new']);
});

test('what stands beside an address are words, numbers and lists of them', () => {
    assert.equal(client.queryString({ search: 'zinc', ids: [3, 7], open: true, none: null, empty: '' }), '?search=zinc&ids%5B%5D=3&ids%5B%5D=7&open=1');
    // One step too deep it would be passed over there, and the answer to another question be read as the one to this.
    assert.throws(() => client.queryString({ params: { search: 'zinc' } }), /"params"/);
});
