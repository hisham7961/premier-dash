/* How far something is, drawn as one bar: solid is what happened, from where reading begins, and it says its share to the ear. */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const { default: ProgressBar } = await import('./ProgressBar.vue');
const drawn = (props) => renderToString(createSSRApp({ render: () => h(ProgressBar, props) }));

test('the bar is as long as the share, never shorter than it is thick, and is called what it is', async () => {
    const html = await drawn({ percent: '45.00', label: 'Of the year', height: 8 });
    assert.match(html, /role="progressbar"[^>]*aria-valuenow="45"[^>]*aria-label="Of the year"/);
    assert.match(html, /inline-size:max\(8px, 45%\)/);
    assert.doesNotMatch(html, /translateX|\bleft\b|\bright\b/, 'where it begins is left to the direction of the page');
});

test('nothing done draws nothing, and more than all of it fills the bar', async () => {
    assert.match(await drawn({ percent: '0' }), /class="bar__fill[^>]*display:none/);
    assert.match(await drawn({ percent: '140' }), /max\(10px, 100%\)/);
});

test('what nobody knows is hatched and read out without a figure', async () => {
    const html = await drawn({ percent: null, label: 'Of the year' });
    assert.match(html, /bar--unknown/);
    assert.doesNotMatch(html, /aria-valuenow/);
});
