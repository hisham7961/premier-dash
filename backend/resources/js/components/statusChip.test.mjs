/*
 * A chip stays on one line, and one whose words are longer than a phone is wide may take a second.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const { default: StatusChip } = await import('./StatusChip.vue');
const drawn = (label) => renderToString(createSSRApp({ render: () => h(StatusChip, { label, tone: 'info' }) }));

test('a chip with a sentence in it wraps, and a word does not', async () => {
    assert.match(await drawn('Political, economic, social, technological, legal and environmental factors'), /chip--info chip--long/);
    assert.doesNotMatch(await drawn('Partly known'), /chip--long/);
});
