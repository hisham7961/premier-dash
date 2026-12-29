/* How a score and a share are written: the same on the web, on the phone (`strategy_parts_test.dart`) and by the server. */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../../testing/openPage.mjs';

const { pointsOf, shareOf } = await import('./words.js');

test('a score has one decimal at the most, and what comes after it is left out', () => {
    for (const [sent, told] of [['58.75', '58.7'], ['59.96', '59.9'], ['99.95', '99.9'], ['12.50', '12.5'], ['64.00', '64']]) assert.equal(pointsOf(sent, 'en'), told);
    assert.equal(pointsOf(null, 'en'), null);
    assert.equal(shareOf('99.95', 'en'), '99%');
});

test('a name in two languages is read in the reader’s, and in the other where there is only that', async () => {
    const { sentenceOf } = await import('./words.js');
    assert.deepEqual([sentenceOf({ en: 'Moving average', ar: 'المتوسط المتحرك' }, 'ar'), sentenceOf({ en: 'Moving average' }, 'ar'), sentenceOf({ text: 'One', text_ar: 'واحد' }, 'en'), sentenceOf({ state: 'ok', value: 1 }, 'en')], ['المتوسط المتحرك', 'Moving average', 'One', null]);
});
