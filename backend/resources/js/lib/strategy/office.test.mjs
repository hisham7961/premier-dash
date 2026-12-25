/* What the office names on its own: hours, days and months, and the way to a brief. */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};
const { briefAt, evidenceOf, hourName, linesOfTheGroup, monthName, weekdayName } = await import('./office.js');
const { inOrder } = await import('./group.js');

test('the week begins on Sunday, as the server counts it, and a month is named and not numbered', () => {
    assert.equal(weekdayName(0, 'en'), 'Sunday');
    assert.equal(weekdayName(5, 'ar'), 'الجمعة');
    assert.equal(monthName(1, 'en'), 'January');
    assert.equal(monthName(12, 'ar'), 'ديسمبر');
});

test('what a point rests on is told as open, in part, or not brought along', () => {
    const fact = { evidence_ids: [1, 2] };
    assert.deepEqual(evidenceOf({ rows: [{ id: 1 }, { id: 2 }, { id: 3 }] }, fact), { rows: [{ id: 1 }, { id: 2 }], withheld: false });
    assert.deepEqual(evidenceOf({ rows: [{ id: 1 }] }, fact), { rows: [{ id: 1 }], withheld: true });
    assert.equal(evidenceOf(undefined, fact), null);
    assert.equal(evidenceOf({ rows: [] }, { evidence_ids: [] }), null);
});

test('an hour is written as a clock shows it, and a brief is opened by its number', () => {
    assert.equal(hourName(7), '07:00');
    assert.equal(hourName(0), '00:00');
    assert.equal(briefAt(9), '/strategy/briefings/9');
});

test('of several companies the line that presses at any of them comes first, and each answer stays under its own', () => {
    const card = (key, state) => ({ key, state, question: 'inside', title: key });
    const lines = linesOfTheGroup('inside', [
        { company: { id: 1 }, cards: [card('calm', 'good'), card('silent', 'unknown'), card('sites', 'good')] },
        { company: { id: 2 }, cards: [card('calm', 'plain'), card('sites', 'act'), { ...card('elsewhere', 'act'), question: 'next' }] },
    ], ({ title }) => title);

    assert.deepEqual(lines.map(({ key }) => key), ['sites', 'silent', 'calm']);
    assert.equal(lines[0].facts[1].state, 'good');
    assert.equal(lines[1].facts[2], null);
});

test('health and what is open stand before the other lines of the portfolio, which keep the order they came in', () => {
    const keys = ['board.decisions', 'markets.gaps', 'know.completeness', 'plans.health.commission', 'plans.health.unknown_kind'];

    assert.deepEqual(inOrder(keys.map((key) => ({ key }))).map(({ key }) => key), ['plans.health.commission', 'plans.health.unknown_kind', 'board.decisions', 'markets.gaps', 'know.completeness']);
});
