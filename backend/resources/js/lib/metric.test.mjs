/**
 * What a list or a chart says when it holds nothing: that there is nothing, or that nobody knows.
 *
 * Run with `node --test resources/js/lib/metric.test.mjs`.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { basisText, changeTone, emptyText } from './metric.js';

const words = {
    'metric.reason.never_synced': 'Nothing has been synchronised yet',
    'metric.unavailable': 'Not available',
};
const t = (key, params, otherwise) => words[key] ?? otherwise ?? key;
const NOTHING_LOW = 'Nothing is at or below its threshold.';

test('over stock nobody has read an empty list gives the reason and not a clean bill', () => {
    const unread = { state: 'unavailable', reason: 'never_synced', value: null };

    assert.equal(emptyText(unread, NOTHING_LOW, t, 'en'), 'Nothing has been synchronised yet');
    assert.equal(
        emptyText({ ...unread, detail: 'Not read.', detail_ar: 'لم يُقرأ.' }, NOTHING_LOW, t, 'ar'),
        'لم يُقرأ.',
    );
});

test('over stock that was read, or an answer that does not say, the list speaks for itself', () => {
    assert.equal(emptyText({ state: 'ok', value: 0 }, NOTHING_LOW, t, 'en'), NOTHING_LOW);
    assert.equal(emptyText({ state: 'estimated', value: 0 }, NOTHING_LOW, t, 'en'), NOTHING_LOW);
    assert.equal(emptyText(null, NOTHING_LOW, t, 'en'), NOTHING_LOW);
});

test('a movement nobody judges is told without a colour', () => {
    assert.equal(changeTone({ state: 'available', value: '12' }, { unjudged: true }), 'neutral');
    assert.equal(changeTone({ state: 'available', value: '12' }, { favourable: true }), 'positive');
});

test('a day inside the sentence a figure rests on is written the way the reader reads days', () => {
    const said = { basis: 'Said by Example head on 2026-11-22.', basis_ar: 'قالها Example head بتاريخ 2026-11-22.' };

    assert.equal(basisText(said, t, 'en'), 'Said by Example head on Nov 22, 2026.');
    assert.doesNotMatch(basisText(said, t, 'ar'), /\d{4}-\d{2}-\d{2}/);
    assert.match(basisText(said, t, 'ar'), /^قالها Example head بتاريخ .*2026\.$/);
    // A moment, a span of numbers or a reference that only looks like a day is left as it was written.
    assert.equal(basisText({ basis: 'Read at 2026-11-22T09:00:00Z of INV-2026-11-22-7.' }, t, 'en'), 'Read at 2026-11-22T09:00:00Z of INV-2026-11-22-7.');
});
