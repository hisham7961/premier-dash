import test from 'node:test';
import assert from 'node:assert/strict';

import { figureColumns, figureNotes } from './figureNotes.js';

const t = (key) => key;
const missing = (detail, detailAr = null) => ({ state: 'unavailable', value: null, reason: 'x', detail, detail_ar: detailAr });
const ok = { state: 'ok', value: '1.000', currency: 'KWD', decimals: 3 };
const estimated = { state: 'estimated', value: '1.000', basis: 'At the approved rate.', basis_ar: 'بالنسبة المعتمدة.' };

test('one refusal over several figures is one sentence that names them', () => {
    const notes = figureNotes(
        [
            { label: 'Collected', metric: ok },
            { label: 'Sales', metric: missing('No exchange rate.') },
            { label: 'Undecided', metric: missing('No exchange rate.') },
            { label: 'Paid', metric: missing('Not yours to see.') },
        ],
        { t, locale: 'en' },
    );

    assert.deepEqual(notes, [
        { text: 'No exchange rate.', labels: ['Sales', 'Undecided'], all: false },
        { text: 'Not yours to see.', labels: ['Paid'], all: false },
    ]);
});

test('a sentence that holds for every figure says so, and one figure is every figure', () => {
    const [one] = figureNotes([{ label: 'Net', metric: missing('Nothing on file.') }], { t, locale: 'en' });

    assert.equal(one.all, true);
});

test('a figure the payload never sent is missing, not nought', () => {
    assert.deepEqual(figureNotes([{ label: 'Net', metric: null }], { t, locale: 'en' }), [
        { text: 'metric.missing', labels: ['Net'], all: true },
    ]);
});

test('what an estimate rests on is said only where it is asked for, in the reader’s language', () => {
    const figures = [{ label: 'Estimated', metric: estimated }];

    assert.deepEqual(figureNotes(figures, { t, locale: 'en' }), []);
    assert.equal(figureNotes(figures, { t, locale: 'en', basis: true })[0].text, 'At the approved rate.');
    assert.equal(figureNotes(figures, { t, locale: 'ar', basis: true })[0].text, 'بالنسبة المعتمدة.');
    assert.equal(figureNotes([{ label: 'Net', metric: missing('Nothing.', 'لا شيء.') }], { t, locale: 'ar' })[0].text, 'لا شيء.');
});

test('two bounds are explained rather than reported as missing', () => {
    const range = { state: 'range', value: null, low: '1.000', high: '2.000' };

    assert.equal(figureNotes([{ label: 'Penalty', metric: range }], { t, locale: 'en' })[0].text, 'metric.rangeNote');
});

test('figures are laid out in rows as even as they can be', () => {
    assert.deepEqual([1, 2, 4, 5, 6, 7, 8, 9, 10, 11].map(figureColumns), [1, 2, 4, 5, 3, 4, 4, 5, 5, 4]);
});
