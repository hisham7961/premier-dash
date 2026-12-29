/*
 * "Nobody can tell yet" is a state of its own, and it reads as neither empty nor broken.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser
import ar from '../i18n/ar.js';
import en from '../i18n/en.js';

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const { i18nPlugin, setLocale } = await import('../i18n/index.js');
const { default: StateBlock } = await import('./StateBlock.vue');

function drawn(props, locale) {
    setLocale(locale, true);

    return renderToString(createSSRApp({ render: () => h(StateBlock, props) }).use(i18nPlugin));
}

test('an unknown state says so in both languages, with no "try again" to press', async () => {
    for (const [locale, words] of [['en', en], ['ar', ar]]) {
        const html = await drawn({ state: 'unknown' }, locale);

        assert.ok(html.includes(words.states.unknownTitle), locale);
        assert.ok(html.includes(words.states.unknownBody), locale);
        assert.match(html, /state__icon--unknown/);
        assert.ok(!html.includes(words.states.emptyTitle) && !html.includes(words.states.errorTitle), locale);
        assert.ok(!html.includes(words.app.retry), 'asking again does not supply what is missing');
    }
});

test('a page that is waited for is named so, and a record that is not here says that and why', async () => {
    for (const [locale, words] of [['en', en], ['ar', ar]]) {
        assert.ok((await drawn({ state: 'loading', page: true }, locale)).includes(`>${words.states.loading}</h1>`), locale);

        const gone = await drawn({ state: 'missing', page: true }, locale);
        assert.ok(gone.includes(words.states.notFound), locale);
        assert.ok(gone.includes(words.legal.decision.notHereBody), locale);
    }
});
