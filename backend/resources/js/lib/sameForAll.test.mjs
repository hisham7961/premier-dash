import assert from 'node:assert/strict';
import test from 'node:test';

import { LEAST, sameForAll, USUAL_LEAST, USUAL_SHARE } from './sameForAll.js';

const how = {
    of: (row, key) => row.cells[key],
    said: (column, value, isUsual) => `${column.key}: ${value}${isUsual ? ' (mostly)' : ''}`,
};
const table = (keys, rows) => [keys.map((key) => ({ key })), rows.map((cells) => ({ cells }))];

test('a table of two columns whose second says one thing says it once', () => {
    const [columns, rows] = table(['name', 'state'], [
        { name: 'one', state: 'open' },
        { name: 'two', state: 'open' },
        { name: 'three', state: 'open' },
        { name: 'four', state: 'open' },
    ]);
    const out = sameForAll(columns, rows, how);

    assert.deepEqual(out.forAll, ['state: open']);
    assert.deepEqual(out.columns.map(({ key }) => key), ['name'], 'the column that names the rows stays, and no other');
    assert.deepEqual(out.usual, {});
});

test('a column most rows agree on is quieted rather than taken away', () => {
    const [columns, rows] = table(['name', 'state'], [
        { name: 'one', state: 'open' },
        { name: 'two', state: 'open' },
        { name: 'three', state: 'open' },
        { name: 'four', state: 'shut' },
    ]);
    const out = sameForAll(columns, rows, how);

    assert.deepEqual(out.forAll, ['state: open (mostly)']);
    assert.deepEqual(out.columns.map(({ key }) => key), ['name', 'state']);
    assert.deepEqual(out.usual, { state: 'open' });
});

test('the column that names the rows never leaves, whatever it carries', () => {
    const [columns, rows] = table(['name', 'state'], [
        { name: 'same', state: 'open' },
        { name: 'same', state: 'open' },
    ]);

    assert.deepEqual(sameForAll(columns, rows, how).columns.map(({ key }) => key), ['name']);
});

test('a table too short, or of one column, is left alone', () => {
    const [columns, rows] = table(['name', 'state'], [{ name: 'one', state: 'open' }]);

    assert.deepEqual(sameForAll(columns, rows, how), { columns, forAll: [], usual: {} });
    assert.equal(LEAST, 2);
    assert.equal(USUAL_LEAST, 4);
    assert.equal(USUAL_SHARE, 0.75);
});
