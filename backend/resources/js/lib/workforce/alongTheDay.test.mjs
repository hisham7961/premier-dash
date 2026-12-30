/* The hours of a day stand in their order, keep room between them, and the present one falls where it belongs. */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { alongTheDay, hourIn, nextOf, partsOf } from './alongTheDay.js';

test('hours stand in their order with room between them, and what lies between two keeps its share', () => {
    const at = alongTheDay(['18:00', '07:00', '08:00', '08:00', '16:00']);
    const places = ['07:00', '08:00', '16:00', '18:00'].map(at);
    assert.deepEqual([...places].sort((a, b) => a - b), places);
    assert.equal(places[0], 6);
    assert.ok(Math.abs(places.at(-1) - 94) < 1e-9);
    for (let n = 1; n < places.length; n += 1) assert.ok(places[n] - places[n - 1] >= 12 - 1e-9);
    assert.ok(Math.abs(at('12:00') - (places[1] + places[2]) / 2) < 1e-9);
    assert.ok(places[2] - places[1] > places[1] - places[0], 'a longer way is longer');
    assert.deepEqual([at('06:00'), at('21:00')], [null, null]);
});

test('one hour stands in the middle, many share what there is, and none has no place', () => {
    assert.equal(alongTheDay(['08:00'])('08:00'), 50);
    const all = Array.from({ length: 12 }, (_, n) => `${String(8 + n).padStart(2, '0')}:00`);
    const places = all.map(alongTheDay(all));
    assert.ok(places[0] >= 6 - 1e-9 && places.at(-1) <= 94 + 1e-9);
    assert.equal(alongTheDay([])('08:00'), null);
});

test('what has come and was not begun is told apart from what comes next', () => {
    const now = Date.parse('2026-12-30T12:00:00Z');
    const { due, next } = nextOf([{ id: 1, next_at: '2026-12-31T13:00:00Z' }, { id: 2, next_at: '2026-12-30T05:00:00Z' }, { id: 3, next_at: null }, { id: 4, next_at: '2026-12-30T11:59:30Z' }], now);
    assert.deepEqual([due.map(({ id }) => id), next.id], [[2], 4]);
    assert.deepEqual(partsOf('2026-12-31T16:00'), { day: '2026-12-31', hour: '16:00' });
    assert.equal(hourIn('Asia/Kuwait', new Date('2026-12-30T21:05:00Z')), '00:05');
});
