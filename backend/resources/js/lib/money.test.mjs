import { strict as assert } from 'node:assert';
import test from 'node:test';
import { decimalsOf, decimalsOfTick, moneyDecimals } from './money.js';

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

test('the server answers how many places a currency has, and nobody else does', () => {
    // The defect this closes: every money call site in this client passed a hard-coded 3,
    // which is the dinar's precision. A dirham total printed 1,234.500 where the books say
    // 1,234.50, with nothing on screen saying the third place was invented.
    assert.equal(moneyDecimals(2), 2);
    assert.equal(moneyDecimals(0), 0);
    assert.equal(moneyDecimals(3), 3);

    // The first answer wins, so a row's own precision beats the page's.
    assert.equal(moneyDecimals(2, 3), 2);
    assert.equal(moneyDecimals(undefined, 2), 2);
    assert.equal(moneyDecimals(null, undefined, 0), 0);

    // Nothing that is not a precision is taken for one. A string is what an older payload
    // would carry if the key were ever serialised loosely, and a negative or absurd number is
    // not a number of decimal places.
    assert.equal(moneyDecimals('2'), 3);
    assert.equal(moneyDecimals(-1), 3);
    assert.equal(moneyDecimals(9), 3);
    assert.equal(moneyDecimals(2.5), 3);
    assert.equal(moneyDecimals(NaN), 3);

    // The fallback is the home currency's three, and it is reached only where a payload has
    // no precision at all — an older cached response. It keeps the screen reading as it did
    // rather than silently changing a figure to two places.
    assert.equal(moneyDecimals(), 3);
    assert.equal(moneyDecimals(undefined, null), 3);
});

test('the figure\'s own scale is never the fallback for a record row', () => {
    // Amounts arrive at the column's stored scale of six, so reading the places off the figure
    // prints six of them: this is why the hard-coded 3 existed and why `decimalsOf` must not
    // be what replaces it.
    assert.equal(decimalsOf('105.000000'), 6);
    assert.equal(moneyDecimals(undefined), 3);
});

test('the ticks of an axis under ten keep what tells them apart, and those above it stay whole', () => {
    assert.deepEqual([0, 0.2, 0.25, 1, 1.5, 12, 1500].map(decimalsOfTick), [0, 1, 2, 0, 1, 0, 0]);
    assert.equal(decimalsOfTick(0.1 + 0.2), 1);
});
