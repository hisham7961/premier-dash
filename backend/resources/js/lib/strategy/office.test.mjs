/* What the office names on its own: hours, days and months, and the way to a brief. */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};
const { briefAt, hourName, monthName, weekdayName } = await import('./office.js');

test('the week begins on Sunday, as the server counts it, and a month is named and not numbered', () => {
    assert.equal(weekdayName(0, 'en'), 'Sunday');
    assert.equal(weekdayName(5, 'ar'), 'الجمعة');
    assert.equal(monthName(1, 'en'), 'January');
    assert.equal(monthName(12, 'ar'), 'ديسمبر');
});

test('an hour is written as a clock shows it, and a brief is opened by its number', () => {
    assert.equal(hourName(7), '07:00');
    assert.equal(hourName(0), '00:00');
    assert.equal(briefAt(9), '/strategy/briefings/9');
});
