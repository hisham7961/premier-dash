/* Which incident wants somebody first, and where each lies on the days. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { byGravity, firstIncident, lanesOf, remediesThatWait, withDaysGone } from './incidents.js';

const one = (id, severity, opened_at, over = {}) => ({ id, severity, opened_at, last_seen_at: opened_at, state: 'open', holder: null, guardian: 'cash', guardian_name: { text: 'Cash' }, ...over });

test('the gravest that nobody has comes first, and the older of two alike', () => {
    const rows = [one(1, 'critical', '2026-01-01', { state: 'taken', holder: { id: 1 } }), one(2, 'high', '2026-02-01'), one(3, 'high', '2026-01-05'), one(4, 'low', '2025-01-01')];
    assert.equal(firstIncident(rows).id, 3);
    assert.equal(firstIncident([rows[0]]), null);
    assert.equal(firstIncident([one(5, 'critical', '2026-01-01', { state: 'settled' })]), null);
    assert.deepEqual(byGravity(rows).map(({ severity, rows: of }) => [severity, of.length]), [['critical', 1], ['high', 2], ['low', 1]]);
});

test('a strand runs from the day it opened to the day it was found last, in the lane of its guardian', () => {
    const { since, lanes } = lanesOf([one(1, 'high', '2026-01-01T09:00:00Z', { last_seen_at: '2026-01-06' }), one(2, 'low', '2026-01-06', { guardian: 'market', last_seen_at: null })], '2026-01-11');
    assert.equal(since, '2026-01-01');
    assert.deepEqual(lanes.map(({ guardian, strands }) => [guardian, strands[0].from, strands[0].to]), [['cash', 0, 50], ['market', 50, 50]]);
    assert.equal(lanesOf([one(1, 'high', '2026-01-01')], '2026-01-01').lanes[0].strands[0].from, 0);
});

test('what waits for a yes is answered by its day, and a day that went by meanwhile is told apart', () => {
    const remedies = withDaysGone([
        { id: 1, state: 'waiting', due_on: null }, { id: 2, state: 'waiting', due_on: '2027-01-13' },
        { id: 3, state: 'waiting', due_on: '2026-11-15' }, { id: 4, state: 'underway', due_on: '2026-11-01' },
    ], '2026-12-30');

    assert.deepEqual(remediesThatWait(remedies).map(({ id }) => id), [3, 2, 1]);
    assert.deepEqual(remedies.map(({ hasGone }) => hasGone), [false, false, true, false]);
});
