import assert from 'node:assert/strict';
import test from 'node:test';
import { placeAfter } from './alongKeys.js';

test('the arrows walk along the days in the order of time and stop at both ends', () => {
    assert.equal(placeAfter('ArrowRight', 1, 4), 2);
    assert.equal(placeAfter('ArrowRight', 3, 4), 3);
    assert.equal(placeAfter('ArrowLeft', 0, 4), 0);
    assert.equal(placeAfter('Home', 2, 4), 0);
    assert.equal(placeAfter('End', 0, 4), 3);
});

test('any other key, and a drawing without a mark, are left alone', () => {
    assert.equal(placeAfter('Enter', 1, 4), null);
    assert.equal(placeAfter('End', 0, 0), null);
});
