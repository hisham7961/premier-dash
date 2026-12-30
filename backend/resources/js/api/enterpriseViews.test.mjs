/*
 * What the requests of the enterprise center look like when they leave, with `fetch` and `sessionStorage` stubbed.
 *
 * The door of the center reads the companies from the address, of a file as of a page: named in the body alone, a file
 * is refused as a question about no company.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};
globalThis.sessionStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };

const { enterpriseViews } = await import('./enterpriseViews.js');

test('a file is asked for with its companies in the address and the question in the body', async () => {
    const sent = [];
    globalThis.fetch = async (url, { body }) => {
        sent.push({ url: String(url), body: JSON.parse(body) });
        return new Response('{"data":{}}', { status: 200, headers: { 'Content-Type': 'application/json' } });
    };

    await enterpriseViews.file('supply.ahead', { companies: '1,3', range: 'last_30_days', format: 'pdf' });

    const { pathname, searchParams } = new URL(sent[0].url, 'https://premier.example');
    assert.match(pathname, /\/enterprise\/views\/supply\.ahead\/file$/);
    assert.equal(searchParams.get('companies'), '1,3');
    assert.deepEqual(sent[0].body, { range: 'last_30_days', format: 'pdf' });
});
