import test from 'node:test';
import assert from 'node:assert/strict';
import { limitRows, nearestLimit } from './thresholds.js';
import { money, unavailable } from '../testing/legal.mjs';

const row = (over = {}) => ({
    rule_version_id: 10, amount: '20000', currency: 'KWD', decimals: 3,
    figure: money('5000.000'), crossed: false, position: 'below', share_used: '25.0', headroom: '15000.000', ...over,
});

const only = (over) => limitRows({ thresholds: [row(over)] })[0];

test('a limit that was compared says how much of it is used and what is left', () => {
    const { state, share, over, room, limit } = only();

    assert.deepEqual({ state, share, over }, { state: 'under', share: 25, over: false });
    assert.equal(room.value, '15000.000');
    assert.deepEqual(limit, { state: 'ok', value: '20000', currency: 'KWD', decimals: 3 });
});

test('a limit that was passed says by how much, and past the end of the bar', () => {
    const { state, share, over, room } = only({ figure: money('48000.000'), crossed: true, position: 'crossed', share_used: '240.0', headroom: '-28000.000' });

    assert.deepEqual({ state, share, over }, { state: 'crossed', share: 240, over: true });
    assert.equal(room.value, '28000.000');
});

test('a limit reached to the fils is reached and not passed', () => {
    const { state, over, room } = only({ figure: money('20000.000'), crossed: true, position: 'crossed', share_used: '100.0', headroom: '0.000' });

    assert.deepEqual({ state, over }, { state: 'crossed', over: false });
    assert.equal(room.value, '0.000');
});

test('near a limit is what the server says it is, and a share of it is never worked out here', () => {
    const { state, share, over } = only({ figure: money('19999.999'), position: 'approaching', share_used: '99.9', headroom: '0.001' });

    assert.deepEqual({ state, share, over }, { state: 'near', share: 99.9, over: false });
    assert.equal(only({ amount: '0', position: 'crossed', crossed: true, share_used: null }).share, null, 'nothing is a share of a limit of nought');
});

test('nothing compared is not a nought against the limit', () => {
    for (const over of [
        { crossed: null, position: 'unknown', share_used: null, headroom: null, figure: unavailable('missing_exchange_rate') },
        { crossed: null, position: null, share_used: null, headroom: null, figure: null },
        { crossed: null, position: 'unknown', share_used: null, headroom: null },
    ]) {
        const { state, share, room } = only(over);

        assert.deepEqual({ state, share, room }, { state: 'unknown', share: null, room: null });
    }
});

test('a figure that is short of some months is at least its share of the limit, and never below it', () => {
    const { state, share, atLeast, room } = only({ crossed: null, position: 'unknown', at_least: true, share_used: '25.0', headroom: null });

    assert.deepEqual({ state, share, atLeast, room }, { state: 'unknown', share: 25, atLeast: true, room: null });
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
        row({ rule_version_id: 1, crossed: null, position: 'unknown', share_used: null, figure: null }),
        row({ rule_version_id: 2 }),
        row({ rule_version_id: 3, figure: money('19000.000'), position: 'approaching', share_used: '95.0', headroom: '1000.000' }),
    ] });

    assert.equal(nearestLimit(rows).rule_version_id, 3);
    assert.equal(nearestLimit(rows.slice(0, 1)).rule_version_id, 1);
    assert.equal(nearestLimit([]), null);
    assert.deepEqual(limitRows(null), []);
});
