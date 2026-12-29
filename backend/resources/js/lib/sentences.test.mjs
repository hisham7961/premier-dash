import assert from 'node:assert/strict';
import test from 'node:test';

import { LONG, sentencesIn } from './sentences.js';

const day = (n) => `Majlis Social example told an amount far from the usual on ${n} December 2026. Nobody has looked at it yet.`;

test('a short note stays as it came', () => {
    assert.deepEqual(sentencesIn('Estimated here: the cost. It rests on 3 of 7 lines.'), ['Estimated here: the cost. It rests on 3 of 7 lines.']);
    assert.deepEqual(sentencesIn(''), []);
    assert.deepEqual(sentencesIn(null), []);
});

test('a long note is its sentences, and joined they are the note again', () => {
    const text = [6, 7, 12, 13].map(day).join(' ');
    assert.ok(text.length > LONG);
    const out = sentencesIn(text);

    assert.equal(out.length, 8);
    assert.equal(out[0], 'Majlis Social example told an amount far from the usual on 6 December 2026.');
    assert.equal(out.join(' '), text);
});

test('an amount, a shortened word and a stop inside a name end no sentence', () => {
    const text = `Medora Trading Co. has not ordered for 153 days, and 1,825.474 KWD of it is open at old.cedarline.example today. ${day(6)} ${day(7)}`;
    const out = sentencesIn(text);

    assert.equal(out[0], 'Medora Trading Co. has not ordered for 153 days, and 1,825.474 KWD of it is open at old.cedarline.example today.');
    assert.equal(out.join(' '), text);
});

test('Arabic sentences end at their stop and at the question mark', () => {
    const one = 'ذكر Majlis Social example يوم 6 ديسمبر 2026 مبلغاً بعيداً جداً عن المعتاد، ولم يراجعه أحد بعد.';
    const text = [one, one.replace('6', '7'), 'هل ينبغي أن توجد؟', one.replace('6', '12')].join(' ');
    const out = sentencesIn(text);

    assert.equal(out.length, 4);
    assert.equal(out[2], 'هل ينبغي أن توجد؟');
    assert.equal(out.join(' '), text);
});
