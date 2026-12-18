import { strict as assert } from 'node:assert';
import test from 'node:test';
import { decimalsOf } from './money.js';

test('an amount carries its own precision, so a KWD figure keeps its fils', () => {
    // The server writes each amount at its own currency's scale. Reading it back as a
    // constant two decimals turns 9,710.000 KWD into 9,710.00 — a different figure to anyone
    // who reads it aloud, and the one place a dashboard cannot afford to round.
    assert.equal(decimalsOf('9710.000'), 3);
    assert.equal(decimalsOf('9710.00'), 2);
    assert.equal(decimalsOf('-1234.5678'), 4);

    // A whole number states no precision, so the caller's default stands.
    assert.equal(decimalsOf('9710'), 2);
    assert.equal(decimalsOf('9710', 3), 3);
    assert.equal(decimalsOf(null), 2);
    assert.equal(decimalsOf(''), 2);
    // A trailing point is not a precision either.
    assert.equal(decimalsOf('9710.'), 2);
});
