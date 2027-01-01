import assert from 'node:assert/strict';
import test from 'node:test';
import { broughtBy } from './improvements.js';

const word = (key) => ({ 'kinds.leak': 'Money that is missing', 'kinds.saving': 'A saving', 'causes.money_missing': 'Money missing', 'causes.slow': 'Takes too long' })[key];

test('money that is missing because money is missing is said once, and every other cause follows what it brings', () => {
    assert.deepEqual(broughtBy({ kind: 'leak', cause: 'money_missing' }, word), ['Money that is missing']);
    assert.deepEqual(broughtBy({ kind: 'leak', cause: 'slow' }, word), ['Money that is missing', 'takes too long']);
    assert.deepEqual(broughtBy({ kind: 'saving', cause: 'money_missing' }, word), ['A saving', 'money missing']);
    assert.deepEqual(broughtBy({ kind: 'saving', cause: null }, word), ['A saving']);
});
