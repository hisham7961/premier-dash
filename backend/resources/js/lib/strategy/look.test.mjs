import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import ar from '../../i18n/ar.js';
import en from '../../i18n/en.js';

// The names of countries follow the language of the reader, which is read from the browser.
globalThis.localStorage = { getItem: () => null, setItem: () => {}, removeItem: () => {} };
globalThis.window = { location: { search: '' }, localStorage: globalThis.localStorage };
globalThis.document = { documentElement: {}, createElement: () => ({}) };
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

test('every way to the web that the server knows is named on the web and on the phone, and what it does as well', () => {
    const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
    const ways = [...read('../../../../app/Models/ResearchAdapter.php').matchAll(/public const \w+ = '(\w+)';/g)].map(([, key]) => key);
    const [names, does] = ['fetch', 'parts'].map((piece) => read(`../../../../../mobile/lib/l10n/strategy/${piece}.dart`));
    assert.ok(ways.length > 5);

    for (const { strategy } of [en, ar]) {
        for (const way of ways) {
            assert.ok(strategy.fetch.ways[way].name, way);
            assert.ok(names.includes(`'strategy.fetch.ways.${way}.name': '${strategy.fetch.ways[way].name}'`), way);
        }
        for (const [what, words] of Object.entries(strategy.look.ways.does)) assert.ok(does.includes(`'strategy.parts.ways.does.${what}': '${words}'`), what);
        assert.equal(typeof strategy.fetch.ways.serviceField, 'string', 'the field where the service is chosen has a name of its own');
    }
});
