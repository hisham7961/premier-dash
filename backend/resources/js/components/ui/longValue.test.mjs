/*
 * A long value in a narrow column breaks where the value itself has a separator, and keeps what it says.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const LongValue = (await import('./LongValue.vue')).default;

const drawn = async (value) => (await renderToString(createSSRApp({ render: () => h(LongValue, { value }) }))).replace(/<!--.*?-->/g, '');
const said = (html) => html.replace(/<wbr>/g, '').replace(/<[^>]+>/g, '');

test('an address may break after its separators and nowhere else', async () => {
    const html = await drawn('accounts.payable@medora-distribution.example');
    assert.equal(said(html), 'accounts.payable@medora-distribution.example');
    assert.match(html, /accounts\.<wbr>payable@<wbr>medora-<wbr>distribution\.<wbr>example/);
});

test('a value with no separator is left whole', async () => {
    const html = await drawn('KW99000000000000000001');
    assert.equal(said(html), 'KW99000000000000000001');
    assert.doesNotMatch(html, /<wbr>/);
});

test('a value that is not there draws nothing to read', async () => {
    assert.equal(said(await drawn(null)), '');
    assert.equal(said(await drawn('')), '');
});
