/* Where things stand in the drawings: shares of a height, bands that lose nothing, squares as large as what they say. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { bandOutline, columnsOf, flowOf, wayOf } from './flow.js';
import { filled, stepsOf, weeksOf } from './heat.js';
import { areaPath, linePath, runsOf } from './lines.js';
import { REST, dashOf, hueOf, markOf } from './looks.js';
import { asStep, down, known, reach, slotAt, stretch, thinned, ticksOf } from './scale.js';
import { squaresOf } from './squares.js';
import { partsOf } from './steps.js';
import { walk } from '../../lib/waterfall.js';

const near = (one, other, by = 1e-6) => assert.ok(Math.abs(one - other) < by, `${one} is not ${other}`);

test('a figure that is not there is not a nought anywhere on its way into a picture', () => {
    for (const nothing of [null, undefined, '', 'abc', Number.NaN, true]) assert.equal(known(nothing), null);
    assert.equal(known('0.000'), 0);
    const scale = reach([null, '40', undefined, '100']);
    assert.equal(down(null, scale), null);
    assert.equal(stretch(0, null, scale), null);
    assert.equal(reach([null, null]).isEmpty, true);
    assert.equal(reach(['0', null]).isEmpty, false);
});

test('an axis has round steps, holds nought where sizes are compared, and stands when there is nothing but noughts', () => {
    assert.deepEqual(ticksOf(0, 100, 4), [0, 25, 50, 75, 100]);
    const below = reach(['-40', '-90']);
    assert.ok(below.high === 0 && below.low <= -90);
    assert.deepEqual(reach(['0', '0']).ticks, [0]);
    assert.ok(reach(['98', '102'], { zero: false }).low > 50, 'a course may begin elsewhere, and its drawing says so');
    const large = reach(['98765432109.875', '182962963120.875']);
    assert.ok(large.span > 0 && large.ticks.every(Number.isFinite));
});

test('a thin mark keeps its foot on nought', () => {
    const scale = reach(['1000', '1', '-1']);
    near(stretch(0, 1, scale, 0.02).at + 0.02, down(0, scale));
    near(stretch(0, -1, scale, 0.02).at, down(0, scale));
});

test('names under a picture are thinned out, and the last one always stands', () => {
    const names = Array.from({ length: 200 }, (_, at) => `Dec ${at}`);
    const shown = thinned(names, 400);
    assert.ok(shown.has(199) && shown.size < 10 && shown.size > 2);
    assert.equal(thinned(['Jan', 'Feb'], 600).size, 2);
    assert.equal(slotAt(1, 12), 11);
    assert.equal(slotAt(-0.2, 12), 0);
});

test('a line is broken where nothing was measured, and has no curve', () => {
    const scale = reach([10, 20, null, 30]);
    assert.equal(runsOf([10, 20, null, 30], scale).length, 2);
    for (const shape of ['step', 'straight']) {
        const path = linePath([10, 20, null, 30, 40], scale, shape);
        assert.equal(path.match(/M/g).length, 2);
        assert.doesNotMatch(path, /[CSQTA]/i, 'a curve says what lay between two figures, and nobody measured that');
    }
    assert.equal(areaPath([null, null], scale), '');
});

test('bands leave a node as thick as they came into it, on a scale all of them share', () => {
    const nodes = ['shop', 'web', 'revenue', 'cost', 'left'].map((key) => ({ key, name: key }));
    const links = [['shop', 'revenue', 60], ['web', 'revenue', 40], ['revenue', 'cost', 70], ['revenue', 'left', 30], ['web', 'cost', null]].map(([from, to, value]) => ({ from, to, value }));
    const { bands, nodes: placed } = flowOf(nodes, links, { height: 300 });
    const thick = (from, to) => bands.find((band) => band.from === from && band.to === to)?.thick;
    near(thick('shop', 'revenue') + thick('web', 'revenue'), thick('revenue', 'cost') + thick('revenue', 'left'), 0.01);
    near(thick('shop', 'revenue') / thick('revenue', 'left'), 2, 0.01);
    assert.equal(placed.length, 5);
    assert.match(bandOutline([[0, 10], [100, 40]], 20), /^M0 10C.*V60C.*Z$/);
    const { column, back } = columnsOf(nodes, [...links, { from: 'left', to: 'shop', value: 3 }]);
    assert.ok(column.get('shop') < column.get('revenue') && column.get('revenue') < column.get('left'));
    assert.ok(back.has('left>shop'), 'what comes back is known as that, and does not turn the order round');
    const way = wayOf(bands, 'shop');
    assert.deepEqual([way.nodes.has('left'), way.nodes.has('web')], [true, false], 'the way of the chosen one stays and the others step back');
});

test('squares fill the whole, each as large as its share, and one without a figure is named and not drawn', () => {
    const { tiles, left } = squaresOf([{ key: 'a', value: 50 }, { key: 'b', value: 30 }, { key: 'c', value: 20 }, { key: 'd', value: null }]);
    tiles.forEach((tile) => near(tile.wide * tile.tall, tile.share));
    near(tiles.reduce((sum, { share }) => sum + share, 0), 1);
    assert.deepEqual(left.map(({ key }) => key), ['d']);
});

test('a waterfall magnifies its small half and says by how much', () => {
    const steps = [['Revenue', '1000', 0], ['Cost', '900', -1], ['Gross', '100', 0], ['Rent', '60', -1], ['Net', '40', 0]].map(([label, value, sign]) => ({ label, value, sign }));
    const { runs, times } = partsOf(walk(steps));
    assert.equal(runs.length, 2);
    assert.ok(times > 1.5);
    assert.equal(partsOf(walk(steps), { glass: false }).runs.length, 1);
});

test('a calendar has a square for every day, and a day nobody knows is not a quiet one', () => {
    const days = filled([{ date: '2026-12-01', value: '10' }, { date: '2026-12-04', value: '0' }]);
    assert.deepEqual(days.map(({ value }) => known(value)), [10, null, null, 0]);
    assert.equal(weeksOf(days).flat().filter((day) => day !== null).length, 4);
    const look = stepsOf(['10', null, '0', '-5', '400']);
    assert.equal(look(null).look, 'unknown');
    assert.equal(look('0').look, 'none');
    assert.equal(look('-5').look, 'under');
    assert.equal(look('400').look, 'over');
});

test('eight series are told apart by hue, dash and mark, all of them names of the stylesheet', () => {
    const eight = Array.from({ length: 8 }, (_, at) => at);
    assert.deepEqual(eight.slice(0, 4).map(hueOf), ['var(--violet-hue)', 'var(--teal-hue)', 'var(--azure-hue)', 'var(--coral-hue)']);
    assert.equal(new Set([...eight.map(hueOf), REST]).size, 9);
    assert.equal(hueOf(8), hueOf(0));
    assert.equal(dashOf(0), 'none');
    assert.equal(new Set(eight.map((at) => `${dashOf(at)} ${markOf(at)}`)).size, 8, 'a printed page is still readable');
});

test('a step of an axis is written round: what is after the point stays only where it tells one step from the next', () => {
    assert.deepEqual(['100.0K', '2.5M', '-50.0K', '3,0M', '0', '40', '10.0'].map(asStep), ['100K', '2.5M', '-50K', '3M', '0', '40', '10.0']);
});
