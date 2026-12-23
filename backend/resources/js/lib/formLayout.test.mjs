import assert from 'node:assert/strict';
import test from 'node:test';

import { withPlace } from './formLayout.js';

const one = {
    kind: 'fixed',
    places: [],
    fields: [{ key: 'B1', type: 'money' }, { key: 'C1', type: 'text' }],
    settings: { records: [{ key: 'r', name: 'Return' }] },
};
const alignOf = (said, layout = one) => withPlace(layout, null, { align: 'left', filling: '0', ...said })[0].align;

test('noughts stand before a number and never after it', () => {
    assert.equal(alignOf({ source: 'field', field: 'B1' }), 'right');
    assert.equal(alignOf({ source: 'fact', fact: 'entity.tax_identification_number' }), 'right');
    assert.equal(alignOf({ source: 'count', counted: 'r' }), 'right');
});

test('a place that holds words, or is filled with spaces, stays where it was put', () => {
    assert.equal(alignOf({ source: 'field', field: 'C1' }), 'left');
    assert.equal(alignOf({ source: 'fact', fact: 'entity.name' }), 'left');
    assert.equal(alignOf({ source: 'field', field: 'B1', filling: ' ' }), 'left');
});
