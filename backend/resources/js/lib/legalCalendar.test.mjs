import test from 'node:test';
import assert from 'node:assert/strict';
import { byMonth, byPlace, daysFrom, weekdayName, weekdayOf, weeksOf, whyNotCertain } from './legalCalendar.js';

test('a day is listed once under its month, however much falls on it', () => {
    const months = byMonth([{ on: '2027-01-05' }, { on: '2026-12-31', key: 'a' }, { on: '2026-12-31', key: 'b' }], [{ on: '2026-12-31', name: 'Example holiday' }]);

    assert.deepEqual(months.map(({ month, days }) => [month, days.map(({ on, holidays, entries }) => [on, holidays.length, entries.length])]), [
        ['2026-12', [['2026-12-31', 1, 2]]],
        ['2027-01', [['2027-01-05', 0, 1]]],
    ]);
});

test('days are counted over the turn of a year', () => {
    assert.equal(daysFrom('2026-12-22', 90), '2027-03-22');
    assert.equal(daysFrom('2026-12-22', 365), '2027-12-22');
});

test('a month is laid out from Sunday, with nothing where the row belongs to another month', () => {
    const february = weeksOf('2027-02');

    assert.deepEqual(february[0], [null, '2027-02-01', '2027-02-02', '2027-02-03', '2027-02-04', '2027-02-05', '2027-02-06']);
    assert.deepEqual(february.at(-1), ['2027-02-28', null, null, null, null, null, null]);
    assert.ok(february.every((week) => week.length === 7));
});

test('a weekday is numbered as the server numbers it, and a date keeps its own day of the week', () => {
    assert.deepEqual([5, 6, 7].map((day) => weekdayName(day, 'en')), ['Friday', 'Saturday', 'Sunday']);
    assert.equal(weekdayOf('2026-12-27', 'en'), 'Sunday');
    assert.equal(weekdayOf('2026-12-28', 'en'), 'Monday');
});

test('a reason several dates share is given once, with how many it stands for', () => {
    const entry = (code, standing = 'uncertain') => ({ standing: { code: standing }, because: { code, en: code } });

    assert.deepEqual(
        whyNotCertain([entry('unread'), entry('unchecked'), entry('unchecked'), entry('typed', 'recorded')]).map(({ code, count }) => [code, count]),
        [['unchecked', 2], ['unread', 1]],
    );
});

test('a place has one line for its weekend and one for each year', () => {
    const kuwait = { id: 1, name: 'Kuwait' };
    const [place] = byPlace([{ jurisdiction: kuwait, year: 2026, weekend: [5, 6], is_complete: false }, { jurisdiction: kuwait, year: 2027, weekend: [5, 6], is_complete: null }]);

    assert.deepEqual([place.name, place.weekend, place.years], ['Kuwait', [5, 6], [{ year: 2026, whole: false, lacking: [] }, { year: 2027, whole: null, lacking: [] }]]);

    // The list of the place itself is said by its own line, and one above it by its name.
    const above = { id: 2, name: 'Fixtureland' };
    const [below] = byPlace([{ jurisdiction: kuwait, year: 2026, weekend: null, is_complete: false, not_whole: [kuwait, above] }]);
    assert.deepEqual(below.years, [{ year: 2026, whole: false, lacking: [above] }]);
});
