import { strict as assert } from 'node:assert';
import test from 'node:test';
import { figureOf, isChart, isFigure, panelRoute, spanOf, viewFor } from './widgets.js';

test('each chart kind draws the view it is named for', () => {
    assert.equal(viewFor('line_chart'), 'line');
    assert.equal(viewFor('area_chart'), 'area');
    assert.equal(viewFor('donut_chart'), 'donut');
    assert.equal(viewFor('ranking'), 'bar', 'a ranking is sorted bars, which is what it means');
    assert.equal(viewFor('data_table'), 'table');
    assert.equal(isChart('kpi'), false);
    assert.equal(isFigure('scorecard'), true);
});

test('a total with no comparison is the figure itself', () => {
    const widget = { totals: { revenue: { state: 'ok', value: '12.000', currency: 'KWD' } } };
    const read = figureOf(widget, 'revenue');

    assert.equal(read.metric.value, '12.000');
    assert.equal(read.percent, null);
    assert.equal(read.direction, null);
});

/*
 * The shape that matters. With a comparison the slot holds a delta, and reading it as a metric
 * puts `[object Object]` where a figure belongs — or worse, a plausible wrong number.
 */
test('a total with a comparison carries the period figure under current', () => {
    const widget = {
        totals: {
            revenue: {
                current: { state: 'ok', value: '12.000', currency: 'KWD' },
                comparison: { state: 'ok', value: '10.000', currency: 'KWD' },
                absolute: '2.000',
                percent: '20',
                direction: 'up',
                favourable: true,
            },
        },
    };

    const read = figureOf(widget, 'revenue');

    assert.equal(read.metric.value, '12.000');
    assert.equal(read.percent, '20');
    assert.equal(read.direction, 'up');
    assert.equal(read.favourable, true);
});

test('a figure that is itself a percentage moves in points, not per cent', () => {
    const widget = {
        totals: {
            margin_percent: {
                current: { state: 'ok', value: '31.5' },
                comparison: { state: 'ok', value: '29.0' },
                points: '2.5',
                percent: null,
                direction: 'up',
            },
        },
    };

    const read = figureOf(widget, 'margin_percent');

    assert.equal(read.points, '2.5');
    assert.equal(read.percent, null, 'a percentage of a percentage is not what moved');
});

test('a missing total reads as nothing rather than as zero', () => {
    assert.equal(figureOf({ totals: {} }, 'revenue').metric, null);
    assert.equal(figureOf(null, 'revenue').metric, null);
});

test('a panel points only at a route the registry knows', () => {
    assert.equal(panelRoute('cash-flow.statement'), '/cash-flow');
    assert.equal(panelRoute('https://example.test/anything'), null);
    assert.equal(panelRoute('../../etc/passwd'), null);
});

test('a widget cannot span more columns than the grid has', () => {
    assert.deepEqual(spanOf({ width: 9, height: 9 }, 4), { width: 4, height: 3 });
    assert.deepEqual(spanOf({ width: 2, height: 2 }, 4), { width: 2, height: 2 });
    assert.deepEqual(spanOf({}, 2), { width: 1, height: 1 });
});
