/*
 * What the page shows as removed is what the server removes: every place a passage stands, whatever
 * way it is written there. The server and the phone are asked for the same list (`HoweverWrittenTest`,
 * `redaction_test.dart`).
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { isTooShort, MARK, pieces, says, SHORTEST, standing } from './redaction.js';

const given = JSON.parse(readFileSync(new URL('../../../tests/Fixtures/passages.json', import.meta.url), 'utf8'));

for (const { name, words, passages, found, left } of given.cases) {
    test(`a passage is found however the paper writes it: ${name}`, () => {
        const { found: times, parts } = standing(words, passages);

        assert.deepEqual(times, found);
        // A page that ended inside a passage still ends there: the server's copy keeps the sign for it.
        assert.equal(pieces(words, parts).map(({ text, out }) => (out ? MARK + text.replace(/[^\f]/g, '') : text)).join(''), left);
        assert.equal(says(words, passages), found.some((one) => one > 0));
    });
}

test('every other form of a letter is the plain one', () => {
    const wrong = [];

    for (const [first, forms] of Object.entries(given.letters)) {
        let code = parseInt(first, 16);

        for (const form of forms.split(' ')) {
            const [, plain, times] = form.match(/^(.+?)(?:\*(\d+))?$/u);
            const letters = plain === '\u2205' ? '' : plain.replaceAll('\u2423', ' ');

            for (let left = Number(times ?? 1); left > 0; left -= 1, code += 1) {
                const one = String.fromCodePoint(code);
                const [words, passage] = letters === '' ? [`a${one}b`, 'ab'] : [one + one, letters + letters];
                if (!says(words, [passage]) || (letters !== '' && !says(passage, [words]))) wrong.push(`${code.toString(16)} is not ${plain}`);
            }
        }
    }

    assert.deepEqual(wrong, []);
});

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
    assert.deepEqual([' a ', '\u0645\u064f', '\u00ad\u0640', '\u0645\u0646'].map(isTooShort), [true, true, true, false]);
    assert.deepEqual(standing('a b (c) [d]', ['a', '(c)', 'x.*']).found, [0, 1, 0]);
    assert.deepEqual(standing('a/b + c^2 {n} $5 | \\d?', ['a/b + c^2', '{n} $5', '| \\d?']).found, [1, 1, 1]);
});

test('a dash is found however long it was drawn', () => {
    assert.deepEqual(standing('Al-Example, Al\u2013Example and AL \u2014 EXAMPLE', ['al-example', 'al - example']).found, [3, 3]);
});

test('a title or a reason that still says a passage is told apart from one that does not', () => {
    assert.equal(says('Contract with EXAMPLE trading', ['Example Trading']), true);
    assert.equal(says('Contract, redacted copy', ['Example Trading']), false);
    assert.equal(says(null, ['Example Trading']), false);
});
