import assert from 'node:assert/strict';
import test from 'node:test';
import { firstWork, lookOf, monthsOf, threadsOf, WHICH } from './work.js';

const work = (key, state, over = {}) => ({ key, step: { state: { value: state } }, is_late: false, conflicts: [], milestones: [], waits_for: [], starts_on: '2026-11-01', due_on: '2026-12-31', ...over });

test('what is late comes before what is held up, and that before what is only due next', () => {
    const late = work('late', 'not_begun', { is_late: true, due_on: '2027-05-01' });
    const held = work('held', 'held_up');
    const next = work('next', 'underway', { due_on: '2026-11-30' });
    const stone = work('stone', 'underway', { milestones: [{ on: '2026-11-10', is_late: true }] });
    const done = work('done', 'done', { due_on: '2026-10-01' });

    assert.equal(firstWork([done, next, stone, held, late]).key, 'late');
    assert.equal(firstWork([done, next, stone, held]).key, 'held');
    assert.equal(firstWork([done, next, stone]).key, 'stone');
    assert.equal(firstWork([done, next, work('undated', 'underway', { due_on: null })]).key, 'next');
    assert.equal(firstWork([done]).key, 'done');
    assert.equal(firstWork([]), null);
    assert.equal(lookOf(late), 'late');
    assert.deepEqual([late, held, stone, done].map(WHICH.late), [true, false, true, false]);
    assert.deepEqual([held, done, next].map(WHICH.open), [true, false, true]);
});

test('a thread runs only between two pieces of work that are both shown', () => {
    const lines = [work('a', 'done'), work('b', 'underway'), work('c', 'not_begun', { waits_for: ['a', 'elsewhere'] })];

    assert.deepEqual(threadsOf(lines).map(({ from, to }) => [from, to]), [[0, 2]]);
});

test('the months hold every day that is known and today, and a day ends where the next begins', () => {
    const span = monthsOf([work('a', 'underway', { milestones: [{ on: '2027-01-09' }] })], '2026-10-15');

    assert.deepEqual(span.months.map(({ day }) => day), ['2026-10-01', '2026-11-01', '2026-12-01', '2027-01-01']);
    assert.equal(span.starts('2026-10-01'), 0);
    assert.equal(span.ends('2027-01-31'), 100);
    assert.equal(monthsOf([work('a', 'underway', { starts_on: null, due_on: null })], '2026-10-15'), null);
});
