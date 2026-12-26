/* How the figures of the center are written: a limit as it was set, a share only where enough was counted. */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../../testing/openPage.mjs';

const [{ digitsOfLimit }, { tooFewFor }, { soLong }] = await Promise.all(['cost', 'quality', 'health'].map((name) => import(`./${name}.js`)));

test('a limit is written as it was set and never rounded to another', () => {
    assert.equal(digitsOfLimit('0.055', '0.02'), 3);
    assert.equal(digitsOfLimit('4.00', '1.20'), 2);
    assert.ok(digitsOfLimit(null, '0.0246') >= 2);
});

test('below how many results no share is told is said once, and not where nothing was counted', () => {
    const of = (over) => ({ share: null, denominator: 3, least_sample: 10, ...over });
    assert.equal(tooFewFor([of({ share: 0.5 }), of({})]), 10);
    assert.equal(tooFewFor([of({ denominator: 0 }), of({ share: 1 }), of({ least_sample: 0 })]), null);
});

test('what took no whole second is less than one, and not nought', () => {
    const tn = (key, n) => `${key.split('.').at(-1)} ${n}`;
    assert.deepEqual([0, 3, 180].map((seconds) => soLong(seconds, tn)), ['underASecond 0', 'seconds 3', 'minutes 3']);
});
