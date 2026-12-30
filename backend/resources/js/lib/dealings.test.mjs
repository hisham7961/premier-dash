import assert from 'node:assert/strict';
import { test } from 'node:test';
// What a page looks for as it loads stands here too.
import '../testing/openPage.mjs';
import { linesWithoutFigure, longestOf, reachOf } from './dealings.js';

const kwd = (value) => ({ state: 'ok', value, currency: 'KWD', decimals: 3 });
const span = (low, high) => ({ state: 'range', value: null, low, high, currency: 'KWD', decimals: 3 });
const none = (detail) => ({ state: 'unavailable', value: null, reason: 'x', detail, detail_ar: detail });
const say = { t: (key) => key, locale: 'en' };

test('a bar is as long as its amount, a span up to the most it can be, and no figure has none', () => {
    assert.deepEqual(reachOf(kwd('50.000'), 200), { low: 0.25, high: 0.25 });
    assert.deepEqual(reachOf(span('0.000', '100.000'), 200), { low: 0, high: 0.5 });
    for (const metric of [null, none('Not known.'), kwd('0.000'), kwd('-5.000')]) assert.equal(reachOf(metric, 200), null);
    assert.equal(reachOf(kwd('50.000'), 0), null);
});

test('amounts in several currencies are not drawn against each other', () => {
    assert.equal(longestOf([kwd('5.000'), span('1.000', '9.000'), none('Not known.'), null]), 9);
    assert.equal(longestOf([kwd('5.000'), { ...kwd('9.00'), currency: 'AED' }]), 0);
    assert.equal(longestOf([]), 0);
});

test('lines without a figure stand by their reason, with what would settle it, and a line with one is not among them', () => {
    const line = (en, amount, toDo = null) => ({ called: { en, ar: en }, amount, to_do: toDo });
    const found = linesWithoutFigure([
        line('Turnover', none('Months are missing.'), { en: 'Bring them in.', ar: '', path: '/legal/entities/1' }),
        line('Goods', none('Its books do not say.')), line('Services', none('Its books do not say.')), line('Orders', kwd('0.000')),
    ], say);

    assert.deepEqual(found.map(({ names, text, toDo, path }) => [names, text, toDo, path]), [
        ['Turnover', 'Months are missing.', 'Bring them in.', '/legal/entities/1'],
        ['Goods, Services', 'Its books do not say.', null, null],
    ]);
});
