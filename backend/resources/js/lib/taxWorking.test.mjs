import assert from 'node:assert/strict';
import test from 'node:test';

globalThis.window = {};

const { partsOf } = await import('./taxWorking.js');

const line = (key, level, value = null) => ({ key, level, label: key, amount: value === null ? null : { value, currency: 'KWD' } });

/** The lines of a tax on profit, in the order the server sends them. */
const onProfit = {
    lines: [
        line('profit', 'heading'),
        line('accounting_profit', 'line', '1000.00'),
        line('before_losses', 'total', '1000.00'),
        line('losses', 'line', '-100.00'),
        line('taxable_profit', 'total', '900.00'),
        line('years', 'memo', '40.00'),
        line('tax', 'heading'),
        line('charge', 'line', '135.00'),
        line('withheld_abroad', 'line', '-15.00'),
        line('credits', 'total', '15.00'),
        line('due', 'total', '120.00'),
    ],
};

test('every line of a working stands in one of its parts, a total that another total follows as well', () => {
    const parts = partsOf(onProfit);
    const said = parts.flatMap(({ heading, total, steps, noughts, memos }) => [heading, total, ...steps, ...noughts, ...memos]).filter(Boolean).map(({ key }) => key);

    assert.deepEqual(said.toSorted(), onProfit.lines.map(({ key }) => key).toSorted());

    const tax = parts.at(-1);
    assert.equal(tax.heading.key, 'tax');
    assert.equal(tax.total.key, 'due', 'the last total is what the part comes to');
    assert.deepEqual(tax.memos.map(({ key }) => key), ['credits']);
});

test('parts without a heading are told apart', () => {
    const keys = partsOf({ lines: [line('a', 'line', '1'), line('b', 'total', '1'), line('c', 'line', '2'), line('d', 'total', '3'), line('e', 'line', '4'), line('f', 'total', '7')] }).map(({ key }) => key);

    assert.equal(new Set(keys).size, 3);
});
