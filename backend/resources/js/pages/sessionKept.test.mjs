/* A session ends when the server says so about that very session, and for no other reason. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const token = () => globalThis.sessionStorage.getItem('premier.token');
const list = { data: [], meta: {} };
const down = () => new Response('{}', { status: 503 });

for (const [what, answer, says] of [
    ['is down for a minute', down, /not answering[\s\S]*still signed in/],
    ['is not reached', () => { throw new TypeError('Failed to fetch'); }, /no connection\. You are still signed in/],
]) {
    test(`a reader whose session is good is told that the server ${what}, and is not asked to sign in`, async () => {
        const page = await openPage('/orders?page=2', { answers: { '/auth/me': answer }, otherwise: list });
        assert.match(page.text(), says);
        assert.equal(page.where().name, 'unreached');
        assert.equal(token(), 'a-token');
        assert.equal(page.all('input').length, 0);
        page.close();
    });
}

test('the page that was asked for opens as soon as the server answers', async () => {
    let isUp = false;
    const me = { user: { id: 1, name: 'Reader', is_owner: true, permissions: [], companies: [{ id: 1, name: 'First Trading' }], selected_company_ids: [1], preferences: {}, security: {} } };
    const page = await openPage('/orders?page=2', { answers: { '/auth/me': () => (isUp ? me : down()) }, otherwise: list });
    await page.click('Try again');
    assert.equal(page.where().name, 'unreached');
    isUp = true;
    await page.click('Try again');
    assert.equal(page.where().fullPath, '/orders?page=2');
    page.close();
});

test('a session the server has ended leads to the sign-in, with the way back', async () => {
    let answer = down;
    const page = await openPage('/orders', { answers: { '/auth/me': () => answer() }, otherwise: list });
    answer = () => new Response('{}', { status: 401 });
    await page.click('Try again');
    assert.equal(page.where().name, 'login');
    assert.equal(page.where().query.next, '/orders');
    assert.equal(token(), null);
    page.close();
});

test('nobody is led out of the application by the address they come back to', async () => {
    const page = await openPage('/unreached?next=//elsewhere.example', { otherwise: list });
    assert.equal(page.where().path, '/');
    page.close();
});

for (const [kind, ask] of [['a page', (api) => api.get('/orders')], ['a file', (api) => api.raw('/exports/download/1')]]) {
    test(`a late refusal of ${kind} asked for in the last session does not end the new one`, async () => {
        const page = await openPage('/definitions', { otherwise: list });
        const { api, setToken, getToken } = await import('../api/client.js');
        let answer;
        globalThis.fetch = () => new Promise((resolve) => { answer = () => resolve(new Response('{}', { status: 401 })); });
        const asked = ask(api).catch(() => null);
        setToken('the next session');
        answer();
        await asked;
        assert.equal(getToken(), 'the next session');
        page.close();
    });

    test(`a refusal of ${kind} asked for in this session ends it`, async () => {
        const page = await openPage('/definitions', { otherwise: list });
        const { api, getToken } = await import('../api/client.js');
        globalThis.fetch = async () => new Response('{}', { status: 401 });
        await ask(api).catch(() => null);
        assert.equal(getToken(), null);
        page.close();
    });
}
