import test from 'node:test';
import assert from 'node:assert/strict';
import { limitRows, nearestLimit } from './thresholds.js';
import { money, unavailable } from '../testing/legal.mjs';

const row = (over = {}) => ({
    rule_version_id: 10, amount: '20000', currency: 'KWD', decimals: 3,
    figure: money('5000.000'), crossed: false, headroom: '15000.000', ...over,
});

const only = (over) => limitRows({ thresholds: [row(over)] })[0];

test('a limit that was compared says how much of it is used and what is left', () => {
    const { state, share, over, room, limit } = only();

    assert.deepEqual({ state, share, over }, { state: 'under', share: 25, over: false });
    assert.equal(room.value, '15000.000');
    assert.deepEqual(limit, { state: 'ok', value: '20000', currency: 'KWD', decimals: 3 });
});

test('a limit that was passed says by how much, and past the end of the bar', () => {
    const { state, share, over, room } = only({ figure: money('48000.000'), crossed: true, headroom: '-28000.000' });

    assert.deepEqual({ state, share, over }, { state: 'crossed', share: 240, over: true });
    assert.equal(room.value, '28000.000');
});

test('a limit reached to the fils is reached and not passed', () => {
    const { state, over, room } = only({ figure: money('20000.000'), crossed: true, headroom: '0.000' });

    assert.deepEqual({ state, over }, { state: 'crossed', over: false });
    assert.equal(room.value, '0.000');
});

test('nothing compared is not a nought against the limit', () => {
    for (const over of [
        { crossed: null, headroom: null, figure: unavailable('missing_exchange_rate') },
        { crossed: null, headroom: null, figure: null },
        { crossed: null, headroom: null },
    ]) {
        const { state, share, room } = only(over);

        assert.deepEqual({ state, share, room }, { state: 'unknown', share: null, room: null });
    }
});

test('each limit meets its own projection, and none until the forecast is here', () => {
    const position = { thresholds: [row(), row({ rule_version_id: 11 })] };

    assert.deepEqual(limitRows(position).map((limit) => limit.projected), [null, null]);

    const [first, second] = limitRows(position, { forecasts: [{ rule_version_id: 11, crossing: { crosses: false } }] });
    assert.equal(first.projected, null);
    assert.equal(second.projected.crossing.crosses, false);
});

test('the nearest limit leads, and the first where none could be compared', () => {
    const rows = limitRows({ thresholds: [
        row({ rule_version_id: 1, crossed: null, figure: null }),
        row({ rule_version_id: 2 }),
        row({ rule_version_id: 3, figure: money('19000.000'), headroom: '1000.000' }),
    ] });

    assert.equal(nearestLimit(rows).rule_version_id, 3);
    assert.equal(nearestLimit(rows.slice(0, 1)).rule_version_id, 1);
    assert.equal(nearestLimit([]), null);
    assert.deepEqual(limitRows(null), []);
});
