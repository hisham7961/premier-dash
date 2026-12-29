/* Which stretches a panel measured by the day asks for in days, and how a bucket is named. */
import assert from 'node:assert/strict';
import test from 'node:test';
import '../testing/openPage.mjs';

const { isWithinDays, nameOf, shortOf } = await import('./usePanel.js');

test('a payment has no hour, so a day of payments is asked for as a day', () => {
    const now = '2026-10-02';
    for (const range of ['today', 'yesterday', 'last_7_days', 'last_60_days', 'this_week', 'month_to_date', 'last_month', 'this_quarter']) assert.equal(isWithinDays({ range }, now), true, range);
    for (const range of ['last_90_days', 'last_365_days', 'last_quarter', 'last_year', 'this_year', 'year_to_date']) assert.equal(isWithinDays({ range }, now), false, range);
    assert.equal(isWithinDays({ range: 'year_to_date' }, '2027-01-01'), true);
    assert.equal(isWithinDays({ range: 'custom', start: '2026-12-29', end: '2026-12-29' }, now), true);
    assert.equal(isWithinDays({ range: 'custom', start: '2026-01-01', end: '2026-12-29' }, now), false);
});

test('an hour is named as a clock says it, a day by its date', () => {
    assert.deepEqual([nameOf('2026-12-29 14:00:00', 'hour', 'ar'), shortOf('2026-12-29 14:00:00', 'hour', 'en')], ['14:00', '14:00']);
    assert.equal(shortOf('2026-12-29 00:00:00', 'day', 'en'), '29 Dec');
});
