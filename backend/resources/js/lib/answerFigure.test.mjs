import test from 'node:test';
import assert from 'node:assert/strict';
import { barsOf, figureOf, hueOf, readAs, together } from './answerFigure.js';

test('a figure of an answer stands apart from how it moved, in the words of the server', () => {
    assert.deepEqual(figureOf('1,048,212.500 KWD (9.12% vs. compared period)'), { figure: '1,048,212.500 KWD', sign: 'up', moved: '+9.12%', against: 'vs. compared period' });
    assert.deepEqual(figureOf('86 (-3.4٪ عن الفترة المقارنة)'), { figure: '86', sign: 'down', moved: '-3.4٪', against: 'عن الفترة المقارنة' });
    assert.deepEqual(figureOf('86 (0.00% vs. compared period)'), { figure: '86', sign: null, moved: '0.00%', against: 'vs. compared period' });
    assert.deepEqual(figureOf('1,204 KWD (estimated)'), { figure: '1,204 KWD (estimated)', sign: null, moved: null, against: null });
    assert.equal(figureOf('+9.12%').sign, 'up');
    assert.equal(figureOf('-9.12%').sign, null, 'a rate below nought is not said to have fallen');
});

test('the rows of one measured column are drawn against the longest, and what cannot be laid side by side is not', () => {
    const table = (...values) => ({ columns: [{ key: 'who', kind: 'dimension' }, { key: 'sum', kind: 'metric' }], rows: values.map((sum) => ({ who: 'x', sum })) });
    assert.deepEqual(barsOf(table('1,200.000 KWD', '300.000 KWD (estimated)')), [{ share: 1, estimate: false }, { share: 0.25, estimate: true }]);
    assert.equal(barsOf(table('1,200.000 KWD', '300.000 USD')), null, 'two currencies are not one scale');
    assert.equal(barsOf(table('1,200.000 KWD', 'not available')), null, 'what is not known has no length');
    assert.equal(barsOf(table('1,200.000 KWD', '-300.000 KWD')), null);
    assert.equal(barsOf(table('0 KWD', '0 KWD')), null);
    assert.deepEqual(readAs('7,784,960.195 KWD'), { whole: '7,784,960', rest: '.195\u00a0KWD' });
});

test('a figure and its currency are one, and the hue is of the page it was read from', () => {
    assert.equal(together('960,604.250 KWD'), '960,604.250\u00a0KWD');
    assert.equal(hueOf([{ href: '/sales?from=2026-11-01' }]), 'violet');
    assert.equal(hueOf([]), 'petrol');
});
