import assert from 'node:assert/strict';
import test from 'node:test';
import { cellWords } from './reportShape.js';

const row = { tax: 'VAT 5% (Purchases)', direction: 'paid to suppliers', direction_ar: 'مدفوعة للموردين', note: null };

test('a cell is read in the language of the reader where the server says it in both', () => {
    assert.equal(cellWords(row, { id: 'direction', localised: true }, 'ar'), 'مدفوعة للموردين');
    assert.equal(cellWords(row, { id: 'direction', localised: true }, 'en'), 'paid to suppliers');
});

test('a name the books have in one language only stands in both, and never as an empty cell', () => {
    assert.equal(cellWords(row, { id: 'tax', localised: true }, 'ar'), 'VAT 5% (Purchases)');
    assert.equal(cellWords(row, { id: 'tax' }, 'ar'), 'VAT 5% (Purchases)');
});

test('what the server did not say stays unsaid', () => {
    assert.equal(cellWords(row, { id: 'note', localised: true }, 'ar'), null);
});
