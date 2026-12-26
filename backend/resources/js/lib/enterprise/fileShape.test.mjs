import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fieldOf, meaningsOf, openShape, wordsIn, writeShape } from './fileShape.js';

const field = (key, type = 'text', more = {}) => ({ key, name: key, name_ar: key, type, is_required: false, words: [], ...more });
const bank = { dataset: 'movements', parts: [], sums: {}, fields: [field('booked_on', 'day'), field('amount', 'money'), field('state', 'one_of', { words: [{ key: 'booked' }, { key: 'pending' }] })] };
const carrier = {
    dataset: 'payouts', sums: { amount: 'payout_items.net' }, fields: [field('made_on', 'day'), field('amount', 'money'), field('payout_items.kind', 'one_of'), field('payout_items.net', 'money'), field('payout_items.for_key')],
    parts: [{ dataset: 'payout_items', fixed: { kind: 'cod' }, name: 'Cash on delivery' }, { dataset: 'payout_items', fixed: { kind: 'fee' }, name: 'Fee' }],
};
const found = { headings: ['Date', 'In', 'Out', 'State'], headings_at: 3, sheet: 0, letters: null };

test('two columns for one amount go out as they came in', () => {
    const shape = { ...found, days: 'dmy', amounts: 'point', columns: { booked_on: { from: ['Date'] }, amount: { in: 'In', out: 'Out' }, state: { is: 'booked' } }, children: [], key: null };
    const form = openShape(bank, shape);

    assert.deepEqual(form.means, { Date: ['booked_on'], In: ['amount:in'], Out: ['amount:out'] });
    assert.deepEqual(writeShape(bank, found, form), { dataset: 'movements', ...found, columns: { booked_on: { from: ['Date'] }, amount: { in: 'In', out: 'Out' }, state: { is: 'booked' } }, children: [], key: null, days: 'dmy', amounts: 'point', currency: null, zone: null });
});

test('what a column says is worth more than what was said for every line', () => {
    const form = openShape(bank, { ...found, columns: { state: { is: 'booked' } } });
    form.means.State = ['state'];
    form.words.state = { Done: 'booked' };
    form.others.state = 'pending';

    assert.deepEqual(writeShape(bank, found, form).columns, { state: { from: ['State'], words: { Done: 'booked' }, else: 'pending' } });
});

test('a part of the thing keeps what is the same for its kind, and one column may number two parts', () => {
    const headings = ['AWB', 'Net', 'Fee'];
    const child = (kind, amount) => ({ dataset: 'payout_items', columns: { kind: { is: kind }, for_key: { from: ['AWB'] }, net: { from: [amount] } } });
    const proposal = { headings, columns: { made_on: { asked: true }, amount: { sum: 'payout_items.net' } }, children: [child('cod', 'Net'), child('fee', 'Fee')], key: { asked: true } };
    const form = openShape(carrier, proposal);

    assert.deepEqual(form.means.AWB, ['part:0:for_key', 'part:1:for_key']);
    assert.deepEqual(form.asked, ['key', 'made_on']);
    const written = writeShape(carrier, proposal, form);
    assert.deepEqual([written.columns, written.children, written.key], [proposal.columns, proposal.children, { asked: true }]);

    form.means.Net = [];
    form.means.AWB = ['part:1:for_key'];
    assert.deepEqual(writeShape(carrier, proposal, form).children, [child('fee', 'Fee')], 'a part no column speaks of is not there');
});

test('a column can mean a field, a side of an amount or a part, and never what its kind says already', () => {
    assert.ok(meaningsOf(bank).some(({ value }) => value === 'amount:in'));
    assert.ok(!meaningsOf(carrier).some(({ value }) => value === 'part:0:kind' || value === 'amount:in'));
    assert.equal(fieldOf(carrier, 'part:1:net').key, 'payout_items.net');
});

test('the words of a column are those that are explained and those that stand there', () => {
    assert.deepEqual(wordsIn('State', { headings: ['Date', 'State'], rows: [['1', 'Done'], ['2', ' Open '], ['3', '']] }, { Paid: 'booked' }), ['Paid', 'Done', 'Open']);
});
