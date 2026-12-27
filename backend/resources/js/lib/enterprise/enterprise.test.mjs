/* The figures, steps and places the blocks are drawn from. */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { layersOf } from './layers.js';
import { stepOf } from './steps.js';

globalThis.window = {};
const { isWelcome, lengthOf, longestOf, longestPiece, nameOfUnit, placeOf, unitOf, written } = await import('./figures.js');

const ok = (value, over = {}) => ({ state: 'ok', value, ...over });

test('a figure that is not known has no place and no length, and one of nought has both', () => {
    const missing = { state: 'unavailable', value: null };
    assert.equal(placeOf(missing), null);
    assert.equal(placeOf({ state: 'range', low: '1', high: '2', value: null }), null, 'a span is no place');
    assert.equal(lengthOf(missing, 10), null);
    assert.equal(lengthOf(ok('0'), 10), 0);
    assert.equal(lengthOf(ok('0.01'), 1000), 1, 'something is never drawn as nothing');
    assert.equal(lengthOf(ok('-5'), longestOf([ok('10'), ok('-5'), missing])), 50);
});

test('the unit is the one the server names, and none is guessed', () => {
    assert.deepEqual([ok('1', { currency: 'KWD' }), ok(3), ok('3.5'), ok('3', { meta: { unit: 'percent' } })].map(unitOf), ['money', 'count', 'quantity', 'percent']);
});

test('a movement is good or bad news only where the server says which way is better', () => {
    assert.equal(isWelcome(ok('4'), true), true);
    assert.equal(isWelcome(ok('4'), false), false);
    assert.equal(isWelcome(ok('-4'), false), true);
    assert.equal(isWelcome(ok('0.00'), true), null);
    assert.equal(isWelcome(ok('4'), null), null);
    assert.equal(isWelcome(null, true), null);
});

test('a day stands in the step it falls into, and nowhere before the first or after the last', () => {
    const weeks = ['2026-11-02', '2026-11-09'];
    assert.deepEqual(['2026-11-01', '2026-11-02', '2026-11-08', '2026-11-09', '2026-11-15', '2026-11-16'].map((day) => stepOf(day, weeks, 'week')), [null, 0, 0, 1, 1, null]);
    assert.equal(stepOf('2026-12-31', ['2026-12-01'], 'month'), 0);
});

test('a figure that is very small is not written as nought', () => {
    const reader = { t: () => 'pts', tn: () => '', locale: 'en' };
    const bare = (metric) => written(metric, reader).replace(/[\u2066-\u2069]/g, '');
    const percent = { meta: { unit: 'percent' } };

    assert.deepEqual([ok('0.004', percent), ok('-0.0004', percent), ok('0', percent), ok('4.956', percent)].map(bare), ['0.004%', '−0.0004%', '0%', '4.96%']);
    assert.equal(bare(ok('0.0042')), '0.004');
    assert.deepEqual(['0.001', '0.5'].map((value) => bare(ok(value, { meta: { unit: 'percentage_points' } }))), ['0.001 pts', '0.50 pts']);
});

test('a way back moves nothing, and no activity is lost', () => {
    const { columns, forward, back } = layersOf([{ key: 'a' }, { key: 'b' }, { key: 'c' }, { key: 'd' }], [{ from: 'a', to: 'b' }, { from: 'a', to: 'c' }, { from: 'c', to: 'd' }, { from: 'c', to: 'a' }, { from: 'd', to: 'd' }]);
    assert.deepEqual(columns.map((column) => column.map(({ key }) => key)), [['a'], ['b', 'c'], ['d']]);
    assert.deepEqual([forward.length, back.length], [3, 2]);
});

test('the longest number of a figure is counted without its currency, and an axis says a unit where there is one', () => {
    const reader = { t: (key, params) => (params ? `${params.low} to ${params.high}` : key), tn: (_key, _n, { n }) => `${n} hours`, locale: 'en' };
    const kwd = { currency: 'KWD', decimals: 3 };
    assert.equal(longestPiece(ok('-1234567890.125', kwd), reader), '-1,234,567,890.125'.length);
    assert.equal(longestPiece({ state: 'range', value: null, low: '9.500', high: '171000.000', ...kwd }, reader), '171,000.000'.length);
    assert.equal(longestPiece(ok('18', { meta: { unit: 'hours' } }), reader), 2);
    assert.equal(longestPiece({ state: 'unavailable', value: null }, reader), 0);

    const t = (key) => key;
    assert.deepEqual([ok('1', kwd), ok('1', { meta: { unit: 'percent' } }), ok('1', { meta: { unit: 'days' } }), ok(4)].map((one) => nameOfUnit(one, t)), ['KWD', '%', 'enterprise.ground.axis.days', null]);
});
