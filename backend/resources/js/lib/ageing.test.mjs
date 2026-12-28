/*
 * A band owed back to the customer is not a band of nought.
 *
 * An unapplied credit note or an unmatched receipt leaves an ageing band in credit. The row
 * computed its width as `value / total * 100`, `ProgressBar` clamped the negative result to
 * zero through `progressWidth()`, and the row had no other channel for the sign — so "1–30
 * days: -190.000" was drawn against a completely empty track. Every figure on the row and
 * the total were right; what the drawing said was that the band was empty.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import { ageingRow } from './ageing.js';

const total = { state: 'ok', value: '3825002.939' };

test('a band in credit is marked as one, not drawn as nothing', () => {
    const row = ageingRow({ state: 'ok', value: '-190.000' }, total);

    assert.equal(row.credit, true);
    assert.equal(row.measured, true);
    // A magnitude: a bar has no negative length, and the sign is carried by `credit`.
    assert.ok(row.share > 0, 'a band in credit is given a width of nought');
});

test('an ordinary band keeps its share of the total', () => {
    const row = ageingRow({ state: 'ok', value: '437918.369' }, total);

    assert.equal(row.credit, false);
    assert.equal(row.measured, true);
    assert.ok(Math.abs(row.share - (437918.369 / 3825002.939) * 100) < 1e-9);
});

test('a band of nought is a measurement and stays one', () => {
    const row = ageingRow({ state: 'ok', value: '0.000' }, total);

    assert.deepEqual(row, { measured: true, credit: false, share: 0 });
});

test('a band with no figure draws no bar at all', () => {
    // Not a bar of nought: an unavailable band has no length to draw, and a zero-width track
    // is indistinguishable from a band that is genuinely empty.
    for (const bucket of [null, undefined, { state: 'unavailable', reason: 'not_permitted', value: null }]) {
        assert.deepEqual(ageingRow(bucket, total), { measured: false, credit: false, share: 0 });
    }

    assert.equal(ageingRow({ state: 'ok', value: 'not a number' }, total).measured, false);
});

test('a book that is net in credit still ranks its bands against each other', () => {
    // The denominator is the magnitude of the total. Without that, every band on a book
    // whose total is negative came out at nought and the whole table was blank.
    const inCredit = { state: 'ok', value: '-1000.000' };
    const row = ageingRow({ state: 'ok', value: '-250.000' }, inCredit);

    assert.equal(row.credit, true);
    assert.ok(Math.abs(row.share - 25) < 1e-9);
});

test('no band is drawn wider than the whole', () => {
    assert.equal(ageingRow({ state: 'ok', value: '9999.000' }, { state: 'ok', value: '100.000' }).share, 100);
});

test('the page marks a band in credit with a word and claims no share for it', () => {
    const page = readFileSync(new URL('../pages/FinancePage.vue', import.meta.url), 'utf8');

    // The band is read through `ageingRow`, which is where the three cases are decided and tested.
    assert.match(page, /ageingRow\(/, 'the page works out a band of its own instead of asking `lib/ageing.js`');
    assert.match(page, /band\.credit/, 'the page does not tell a band in credit from one that is owed');
    assert.match(page, /finance\.ageingCredit/, 'a band in credit carries no word of its own');
    assert.match(
        page,
        /band\.measured && !band\.credit \? band\.share/,
        'a band in credit is given a share, which is a magnitude and would read as money owed',
    );
    assert.ok(
        !/ProgressBar/.test(page),
        'a band is still drawn by a bar that clamps a signed percentage to nought',
    );

    for (const dictionary of ['en.js', 'ar.js']) {
        const words = readFileSync(new URL(`../i18n/${dictionary}`, import.meta.url), 'utf8');
        assert.match(words, /ageingCredit:/, `${dictionary} has no word for a band in credit`);
    }
});
