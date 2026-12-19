import { strict as assert } from 'node:assert';
import test from 'node:test';
import { bounds, endPoint, paths, readings } from './sparkline.js';

const BOX = { width: 102, height: 22 };

test('decimal strings, numbers and nothing are read for what they are', () => {
    assert.deepEqual(readings(['1.500', 2, null, undefined, '', 'nonsense', 0]), [1.5, 2, null, null, null, null, 0]);
    assert.deepEqual(readings(undefined), []);
    assert.equal(readings([0])[0], 0, 'a measured nought is a reading, not a gap');
});

test('a series with no reading at all has no bounds and no path', () => {
    assert.equal(bounds([null, null]), null);
    assert.deepEqual(paths([null, null], BOX), []);
    assert.equal(endPoint([null], BOX), null);
});

test('the baseline is the series own minimum', () => {
    const scale = bounds([10, 20, 30]);

    assert.equal(scale.low, 10);
    assert.equal(scale.span, 20);
    assert.equal(scale.steps, 2);
});

test('a flat series draws down the middle rather than dividing by nothing', () => {
    const scale = bounds([7, 7, 7]);

    assert.equal(scale.span, 1, 'a span of one, not of nought');

    const [only] = paths([7, 7, 7], BOX);
    const ys = [...only.matchAll(/,(\d+\.\d)/g)].map((match) => Number(match[1]));

    assert.equal(new Set(ys).size, 1, 'every point at the same height');
});

test('a rise goes up the box, which is down the SVG y axis', () => {
    const [only] = paths([0, 100], BOX);
    const [first, second] = only.replace('M', '').split(' L').map((pair) => Number(pair.split(',')[1]));

    assert.ok(second < first, 'the later, larger reading is nearer the top');
});

test('a gap breaks the line into separate paths rather than crossing it', () => {
    const drawn = paths([10, 20, null, 40, 50], BOX);

    assert.equal(drawn.length, 2, 'two runs, not one line straight through the month nobody measured');
    assert.equal(drawn[0].split(' L').length, 2);
    assert.equal(drawn[1].split(' L').length, 2);
});

test('a lone reading between two gaps is still drawn', () => {
    const drawn = paths([null, 30, null], BOX);

    assert.equal(drawn.length, 1);
    assert.match(drawn[0], /l0\.01,0$/, 'a dot of path, because it was measured');
});

test('positions stay inside the box, padding included', () => {
    const drawn = paths([5, 95, 50], BOX);
    const coordinates = drawn[0].replace('M', '').split(' L').map((pair) => pair.split(',').map(Number));

    for (const [x, y] of coordinates) {
        assert.ok(x >= 2 && x <= BOX.width - 2, `x ${x} is inside the box`);
        assert.ok(y >= 2 && y <= BOX.height - 2, `y ${y} is inside the box`);
    }
});

test('the end dot marks the last reading, not the last slot', () => {
    const end = endPoint([10, 90, null, null], BOX);
    const fullRun = endPoint([10, 90], BOX);

    assert.ok(end, 'a series ending in gaps still has a latest reading');
    assert.equal(end.y, fullRun.y, 'at the height of the figure it measured');
    assert.ok(end.x < BOX.width - 2, 'and at its own slot, not pushed to the right edge');
});
