/* What makes numbers, days and lists is made once for each language and way of writing, and never confused with another. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { daysIn, listsIn, numbersIn } from './intl.js';

test('what writes a number is made once, and says what a new one would', () => {
    assert.equal(numbersIn('en', { minimumFractionDigits: 3 }), numbersIn('en', { minimumFractionDigits: 3 }));
    for (const locale of ['en', 'ar']) for (const options of [undefined, { useGrouping: true }, { style: 'percent', maximumFractionDigits: 0 }, { minimumFractionDigits: 3 }]) {
        assert.equal(numbersIn(locale, options).format(1234567.5), new Intl.NumberFormat(locale, options).format(1234567.5));
    }
});

test('two that differ in the language, in the clock or in one part of the day are two', () => {
    const noon = new Date('2026-12-30T21:30:00Z'), day = { day: 'numeric', month: 'long' };
    assert.equal(daysIn('en', { ...day, timeZone: 'UTC' }).format(noon), 'December 30');
    assert.equal(daysIn('en', { ...day, timeZone: 'Asia/Kuwait' }).format(noon), 'December 31');
    assert.equal(daysIn('en-GB', { ...day, timeZone: 'UTC' }).format(noon), '30 December');
    assert.equal(daysIn('en', { day: 'numeric', timeZone: 'UTC' }).format(noon), '30');
});

test('a day told by the clock of the machine is asked of the machine each time', () => {
    const was = process.env.TZ;
    try {
        const late = new Date('2026-12-30T21:30:00Z'), said = () => daysIn('en', { day: 'numeric' }).format(late);
        process.env.TZ = 'UTC';
        assert.equal(said(), '30');
        process.env.TZ = 'Asia/Kuwait';
        assert.equal(said(), '31');
    } finally {
        if (was === undefined) delete process.env.TZ; else process.env.TZ = was;
    }
});

test('a clock nobody knows is refused each time it is named', () => {
    for (let at = 0; at < 2; at++) assert.throws(() => daysIn('en', { timeZone: 'Moon/Sea' }), RangeError);
});

test('a list of all and a list of either are two', () => {
    assert.equal(listsIn('en', { style: 'long', type: 'conjunction' }).format(['A', 'B']), 'A and B');
    assert.equal(listsIn('en', { style: 'long', type: 'disjunction' }).format(['A', 'B']), 'A or B');
});
