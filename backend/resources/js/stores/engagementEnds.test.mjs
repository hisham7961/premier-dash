/*
 * An engagement that ends while its adviser is signed in.
 *
 * The server refuses them from that moment. What is held to here is that this tab hears of it: the menu,
 * the pages and what each request names are all drawn from the list it was given at sign-in. `fetch` is
 * stubbed, so the store and the real `api/client.js` are what runs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

const kept = new Map();
globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    getItem: (key) => kept.get(key) ?? null,
    setItem: (key, value) => kept.set(key, String(value)),
    removeItem: (key) => kept.delete(key),
};

const { createPinia, setActivePinia } = await import('pinia');
const { api, setToken } = await import('../api/client.js');
const { useAuthStore } = await import('./auth.js');

const engagement = (state) => ({ entity: { id: 2 }, state, areas: ['filings'], permissions: state === 'standing' ? ['legal.view'] : [] });

/** The server, as somebody signed in as `user` finds it. Whatever is not about the session is refused. */
async function signedIn(user) {
    kept.clear();
    setActivePinia(createPinia());
    setToken('token-for-the-stub');
    const server = { user, asked: [] };
    globalThis.fetch = async (url) => {
        const path = String(url).replace(/^.*\/api\/v1/, '').replace(/\?.*$/, '');
        server.asked.push(path);
        const [status, answer] = path === '/auth/me' && !server.shut ? [200, { user: server.user }] : [403, { error: 'engagement_revoked' }];

        return { ok: status === 200, status, text: async () => JSON.stringify(answer) };
    };
    const auth = useAuthStore();
    await auth.bootstrap();
    server.asked.length = 0;

    return { auth, server };
}
const readAgain = (server) => server.asked.filter((path) => path === '/auth/me').length;

test('it is heard of once for everything a page was refused, and what it opened is no longer theirs', async () => {
    const { auth, server } = await signedIn({ id: 9, from_outside: true, engagements: [engagement('standing')] });
    assert.equal(auth.can('legal.view'), true);

    server.user = { ...server.user, engagements: [engagement('revoked')] };
    const seen = await Promise.all(['/legal/filings', '/legal/obligations', '/legal/calendar'].map((path) => api.get(path).catch(() => auth.engagement.state)));

    // Each page heard of the refusal when the list had been read, and not before.
    assert.deepEqual(seen, ['revoked', 'revoked', 'revoked']);
    assert.equal(readAgain(server), 1);
    assert.equal(auth.can('legal.view'), false);
});

test('a page is told that it was refused where the list cannot be read again either', async () => {
    const { auth, server } = await signedIn({ id: 9, from_outside: true, engagements: [engagement('standing')] });
    server.shut = true;

    await assert.rejects(() => api.get('/legal/filings'), { status: 403 });
    // What they were engaged for is no answer to that, so nothing is taken from them here.
    assert.deepEqual([readAgain(server), auth.engagement.state], [1, 'standing']);
});

test('somebody who works here is told that they may not, and nothing is read again', async () => {
    const { server } = await signedIn({ id: 1, permissions: ['legal.view'] });
    await assert.rejects(() => api.get('/legal/filings'));

    assert.equal(readAgain(server), 0);
});

test('whoever signed out before the answer came stays signed out', async () => {
    const { auth, server } = await signedIn({ id: 9, from_outside: true, engagements: [engagement('standing')] });
    server.user = { ...server.user, engagements: [engagement('revoked')] };
    const refused = api.get('/legal/filings').catch(() => {});
    auth.user = null;
    await refused;

    assert.equal(auth.user, null);
});
