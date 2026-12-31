import test from 'node:test';
import assert from 'node:assert/strict';

import { aboutWhom, figureColumns, figureNotes, rowNotes } from './figureNotes.js';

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

const supposed = (basis) => ({ state: 'estimated', value: '300', basis, basis_ar: basis });
const months = [
    { name: 'March', quantity: supposed('2 of the 7 invoice lines may be costs.') },
    { name: 'April', quantity: ok },
    { name: 'May', quantity: missing('Most of the lines may be costs.') },
];
const invoiced = (total) => [{ label: 'Invoiced', total, of: (row) => row.quantity }];
const inRows = { t, locale: 'en', nameOf: (row) => row.name };

test('a total that is an estimate is explained once and for every row', () => {
    const total = supposed('9 of the 107 invoice lines may be costs.');

    assert.deepEqual(rowNotes(invoiced(total), months, inRows), [
        { figures: ['Invoiced'], text: '9 of the 107 invoice lines may be costs.', metric: total, rows: [], more: 0 },
    ]);
});

test('where the total is withheld, each sentence names the rows it is true of', () => {
    const said = rowNotes(invoiced(missing('Nothing.')), months, inRows);

    assert.deepEqual(said.map(({ text, rows }) => [text, rows]), [['2 of the 7 invoice lines may be costs.', ['March']]]);
});

test('beneath a chart the figure that is only a gap is named with its reason', () => {
    const said = rowNotes(invoiced(null), months, { ...inRows, missing: true });

    assert.deepEqual(said.map(({ text, rows }) => [text, rows]), [
        ['2 of the 7 invoice lines may be costs.', ['March']],
        ['Most of the lines may be costs.', ['May']],
    ]);
});

test('figures are laid out in rows as even as they can be', () => {
    assert.deepEqual([1, 2, 4, 5, 6, 7, 8, 9, 10, 11].map(figureColumns), [1, 2, 4, 5, 3, 4, 4, 5, 5, 4]);
});

test('a reason names those it holds for, and the few others where it holds for nearly all', () => {
    const five = ['One', 'Two', 'Three', 'Four', 'Five'];
    assert.deepEqual(aboutWhom(['One', 'Two', 'One'], five), { but: false, names: ['One', 'Two'], rest: 0 });
    assert.deepEqual(aboutWhom(['One', 'Two', 'Three', 'Four'], five), { but: true, names: ['Five'], rest: 0 });
    assert.deepEqual(aboutWhom(['One', 'Two', 'Three', 'Four'], [...five, 'Six', 'Seven']), { but: false, names: ['One', 'Two', 'Three'], rest: 1 });
    // Two figures of one name, of which one is meant: nobody else is there to be named.
    assert.deepEqual(aboutWhom(five, five), { but: false, names: ['One', 'Two', 'Three'], rest: 2 });
});
