import assert from 'node:assert/strict';
import test from 'node:test';
import { laidInTime } from './decisionsInTime.js';

const act = (id, on, over = {}) => ({ id, decided_on: on, record_state: 'recorded', effect: { state: 'internal' }, ...over });

test('decisions stand in the order of their days, and two of one day stand over each other', () => {
    const { beads, levels } = laidInTime([act(3, '2026-04-26'), act(1, '2024-01-15'), act(2, '2026-04-26')]);

    assert.deepEqual(beads.map(({ id }) => id), [1, 3, 2]);
    assert.deepEqual(beads.map(({ level }) => level), [0, 0, 1]);
    assert.equal(beads[1].at, beads[2].at);
    assert.equal(levels, 2);
});

test('only what is on record here can have reached an authority, and a draft never did', () => {
    const { beads } = laidInTime([
        act(1, '2025-01-01', { effect: { state: 'registered' } }), act(2, '2025-06-01', { effect: { state: 'awaiting_registration' } }),
        act(3, '2025-12-01', { effect: { state: 'refused' } }), act(4, '2026-06-01', { record_state: 'drafted', effect: { state: 'registered' } }), act(5, '2026-12-01'),
    ]);

    assert.deepEqual(beads.map(({ authority }) => authority), ['done', 'awaited', 'refused', null, null]);
    assert.deepEqual(beads.map(({ held }) => held), [true, true, true, false, true]);
});

test('a decision whose day nobody knows is on no line, and one alone has a line to stand on', () => {
    assert.deepEqual(laidInTime([act(1, null)]), { beads: [], years: [], levels: 0 });
    const { beads, years } = laidInTime([act(1, '2026-05-01')]);
    assert.equal(beads[0].at, 4);
    assert.deepEqual(years, []);
});

test('the years between the first and the last are named, a few of them where there are many', () => {
    assert.deepEqual(laidInTime([act(1, '2024-06-01'), act(2, '2026-06-01')]).years.map(({ year }) => year), [2025, 2026]);
    assert.ok(laidInTime([act(1, '1990-06-01'), act(2, '2026-06-01')]).years.length <= 6);
});
