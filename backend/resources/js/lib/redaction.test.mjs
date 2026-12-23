/*
 * What the page shows as removed is what the server removes: every place a passage stands, whatever
 * way it is written there.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { pieces, says, SHORTEST, standing } from './redaction.js';

const left = (words, ...passages) => pieces(words, standing(words, passages).parts).filter(({ out }) => !out).map(({ text }) => text).join('|');

test('a passage is found wherever it stands, whatever the case, the spacing or the word around it', () => {
    assert.deepEqual(standing('Example Trading, example  trading and Example\nTradings', ['example trading']).found, [3]);
    assert.equal(left('Example Trading pays. Example Tradings too.', 'example trading'), ' pays. |s too.');
});

test('the letters of one Arabic word written two ways are one word, with its marks or without', () => {
    assert.deepEqual(standing('شركة أمثلة، وشركه امثله، وشَرِكَة أمثلة', ['شركة أمثلة']).found, [3]);
    // The mark after the last letter goes with it, and none is left standing where a word was.
    assert.equal(left('قالَ محمدٌ نعم', 'محمد'), 'قالَ | نعم');
});

test('either set of digits is the same figure', () => {
    assert.deepEqual(standing('الرقم ١٢٣٤ أو 1234', ['1234']).found, [2]);
});

test('two passages that overlap leave one gap, and nothing between them survives', () => {
    const words = 'Sharq Example Trading Company';

    assert.deepEqual(standing(words, ['Sharq Example', 'Example Trading']).parts, [[0, 21]]);
    assert.equal(left(words, 'Sharq Example', 'Example Trading'), ' Company');
});

test('what cannot be looked for is found nowhere, and what is written like a pattern is only words', () => {
    assert.equal(SHORTEST, 2);
    assert.deepEqual(standing('a b (c) [d]', ['a', '(c)', 'x.*']).found, [0, 1, 0]);
    assert.deepEqual(standing('a/b + c^2 {n} $5 | \\d?', ['a/b + c^2', '{n} $5', '| \\d?']).found, [1, 1, 1]);
});

test('a dash is found however long it was drawn', () => {
    assert.deepEqual(standing('Al-Example, Al\u2013Example and AL \u2014 EXAMPLE', ['al-example', 'al - example']).found, [2, 3]);
});

test('a title or a reason that still says a passage is told apart from one that does not', () => {
    assert.equal(says('Contract with EXAMPLE trading', ['Example Trading']), true);
    assert.equal(says('Contract, redacted copy', ['Example Trading']), false);
    assert.equal(says(null, ['Example Trading']), false);
});
