import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ar from '../../i18n/ar.js';
import en from '../../i18n/en.js';

// The names of countries follow the language of the reader, which is read from the browser.
globalThis.localStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
globalThis.window = { location: { search: '' }, localStorage: globalThis.localStorage };
globalThis.document = { documentElement: {} };
const { shownOf } = await import('./look.js');

const phone = readFileSync(new URL('../../../../../mobile/lib/l10n/strategy/look.dart', import.meta.url), 'utf8');

test('the addresses of a followed word say how many of all that are kept are shown', () => {
    const pages = Array.from({ length: 30 }, (_, at) => `https://news.example.test/${at}`);

    assert.deepEqual(shownOf({ pages, known: 35, found: 2 }), { n: 30, all: 35 });
    assert.equal(shownOf({ pages, known: 30 }), null, 'all of them are here');
    assert.equal(shownOf({ pages: [], known: 0 }), null);
    assert.equal(shownOf(null), null);
});

test('the web and the phone say it in the same words', () => {
    for (const words of [en, ar]) {
        assert.ok(phone.includes(`'strategy.look.phone.shownOf': '${words.strategy.look.value.shownOf}'`));
    }
});
