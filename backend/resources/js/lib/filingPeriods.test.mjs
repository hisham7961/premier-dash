/*
 * The filing-period menu, which until now was derived inside a `.vue` file and therefore tested
 * nowhere.
 *
 * It is only a menu — the server validates what comes back — but the arithmetic in it has two
 * boundaries that produce a *plausible* wrong answer rather than an obvious one, and a plausible
 * wrong period is the worst thing on a tax screen: nothing on the page looks broken, the figures
 * are internally consistent, and they are the wrong quarter's.
 *
 *   Counting back across January. Q1 minus four quarters is Q1 of the PREVIOUS year. Truncation
 *   towards zero leaves both in this year, and the menu then offers "Q1 2026" twice with
 *   different dates behind the two entries.
 *
 *   The last day of a quarter. Q1 ends on 31 March, Q2 on 30 June; February decides Q1 of a leap
 *   year only through the previous day of the following month, never through a table.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

import { filingPeriodFor, filingPeriodLabel, filingPeriods } from './filingPeriods.js';

/** Mid-February 2026: inside Q1, so every step back crosses a year boundary. */
const IN_Q1 = new Date(Date.UTC(2026, 1, 14));

/** Mid-November 2026: inside Q4, so no step back leaves the year until the fifth. */
const IN_Q4 = new Date(Date.UTC(2026, 10, 14));

test('the menu is eight quarters and three years, newest first', () => {
    const periods = filingPeriods(IN_Q4);

    assert.equal(periods.length, 11);
    assert.equal(periods.filter((row) => row.kind === 'quarter').length, 8);
    assert.equal(periods.filter((row) => row.kind === 'year').length, 3);

    assert.deepEqual(periods[0], {
        key: '2026-Q4',
        kind: 'quarter',
        year: 2026,
        quarter: 4,
        from: '2026-10-01',
        to: '2026-12-31',
    });
});

test('counting back from Q1 crosses into the previous year instead of repeating a quarter', () => {
    const periods = filingPeriods(IN_Q1);
    const quarters = periods.filter((row) => row.kind === 'quarter');

    assert.deepEqual(
        quarters.map((row) => row.key),
        [
            '2026-Q1', '2025-Q4', '2025-Q3', '2025-Q2',
            '2025-Q1', '2024-Q4', '2024-Q3', '2024-Q2',
        ],
    );

    // The failure this guards against is a duplicate key with two different windows behind it,
    // which a `<select>` renders as two identical-looking options.
    assert.equal(new Set(quarters.map((row) => row.key)).size, 8);
});

test('every window is a whole calendar quarter, last day included', () => {
    for (const row of filingPeriods(IN_Q1).filter((p) => p.kind === 'quarter')) {
        const first = `${row.year}-${String((row.quarter - 1) * 3 + 1).padStart(2, '0')}-01`;
        assert.equal(row.from, first, row.key);

        const last = new Date(`${row.to}T00:00:00Z`);
        const next = new Date(Date.UTC(last.getUTCFullYear(), last.getUTCMonth(), last.getUTCDate() + 1));

        // The day after `to` is the first of the next quarter's first month: 31 March → 1 April.
        assert.equal(next.getUTCDate(), 1, `${row.key} does not end on the last day of its quarter`);
        assert.equal(next.getUTCMonth() % 3, 0, `${row.key} does not end on a quarter boundary`);
    }
});

test('a leap February is read off the calendar, not off a table of month lengths', () => {
    // 2024 is a leap year, so its Q1 ends on 31 March either way — what differs is February, and
    // the first quarter of 2024 is the one that contains 29 February.
    const q1of2024 = filingPeriods(IN_Q1).find((row) => row.key === '2024-Q1');

    // Eight quarters back from Q1 2026 stops at Q2 2024, so Q1 2024 is deliberately NOT offered.
    assert.equal(q1of2024, undefined);

    const fromLeapYear = filingPeriods(new Date(Date.UTC(2024, 1, 29)));

    assert.equal(fromLeapYear[0].from, '2024-01-01');
    assert.equal(fromLeapYear[0].to, '2024-03-31');
});

test('a year entry covers the whole calendar year', () => {
    const years = filingPeriods(IN_Q4).filter((row) => row.kind === 'year');

    assert.deepEqual(years.map((row) => row.key), ['2026', '2025', '2024']);
    assert.deepEqual(
        years.map((row) => [row.from, row.to]),
        [['2026-01-01', '2026-12-31'], ['2025-01-01', '2025-12-31'], ['2024-01-01', '2024-12-31']],
    );
});

test('no window is longer than the 1,096 days the server accepts', () => {
    // The server refuses a span over three years. A menu offering one would put a validation
    // error where a figure belongs, which is a worse answer than a shorter period.
    for (const row of filingPeriods(IN_Q4)) {
        const days = (new Date(`${row.to}T00:00:00Z`) - new Date(`${row.from}T00:00:00Z`)) / 86400000;

        assert.ok(days <= 1096, `${row.key} spans ${days} days`);
    }
});

test('a year prints as an identifier and a quarter as its number', () => {
    const t = (key, params) => `${key}:${JSON.stringify(params)}`;
    const [quarter] = filingPeriods(IN_Q4);
    const year = filingPeriods(IN_Q4).find((row) => row.kind === 'year');

    // Interpolated as written, never through a number formatter: `2026`, not `2,026`.
    assert.equal(filingPeriodLabel(year, t), 'legal.tax.periodYear:{"year":"2026"}');
    assert.equal(filingPeriodLabel(quarter, t), 'legal.tax.periodQuarter:{"quarter":"4","year":"2026"}');
});

test('an unknown key falls back to the newest period rather than to nothing', () => {
    const periods = filingPeriods(IN_Q4);

    assert.equal(filingPeriodFor(periods, '2019-Q2'), periods[0]);
    assert.equal(filingPeriodFor(periods, null), periods[0]);
    assert.equal(filingPeriodFor(periods, '2025-Q2').key, '2025-Q2');
});
