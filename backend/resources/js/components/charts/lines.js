/*
 * The path of a line through its figures, on a field of 1000 by 1000 that the picture stretches to its size.
 *
 * Two shapes and no third: a step, where each figure holds for the whole of its period, and a straight line
 * from the middle of one period to the middle of the next. A curve would draw values nobody measured. Where a
 * figure is missing the line ends and begins again behind the gap.
 */
import { down } from './scale.js';

export const FIELD = 1000;
const at = (share) => Number((share * FIELD).toFixed(2));

/** The unbroken stretches of a row: `[[index, share], …]` each. */
export function runsOf(values, scale) {
    const runs = [];
    let run = null;
    values.forEach((value, index) => {
        const y = down(value, scale);
        if (y === null) { run = null; return; }
        if (!run) runs.push(run = []);
        run.push([index, y]);
    });

    return runs;
}

/** Where the marks of one run stand: the corners of its steps, or the middles of its periods. */
function cornersOf(run, count, shape) {
    if (shape === 'step') return run.flatMap(([index, y]) => [[at(index / count), at(y)], [at((index + 1) / count), at(y)]]);
    // One figure between two gaps was measured: it is drawn as a short dash of its own period and not left out.
    if (run.length === 1) return [[at((run[0][0] + 0.25) / count), at(run[0][1])], [at((run[0][0] + 0.75) / count), at(run[0][1])]];

    return run.map(([index, y]) => [at((index + 0.5) / count), at(y)]);
}

export function linePath(values, scale, shape = 'step') {
    return runsOf(values, scale).map((run) => `M${cornersOf(run, values.length, shape).map(([x, y]) => `${x} ${y}`).join('L')}`).join('');
}

/** The same with the ground beneath it down to nought, or to the foot of the picture where nought is not in it. */
export function areaPath(values, scale, shape = 'step') {
    const foot = at(Math.min(1, Math.max(0, down(0, scale))));

    return runsOf(values, scale).map((run) => {
        const corners = cornersOf(run, values.length, shape);

        return `M${corners[0][0]} ${foot}L${corners.map(([x, y]) => `${x} ${y}`).join('L')}L${corners.at(-1)[0]} ${foot}Z`;
    }).join('');
}

/**
 * The ground between two rows, a polygon for each stretch that has both. Shares of the field, for `clip-path`: hatching
 * inside an `svg` that is stretched to its place would lean another way in every width.
 */
export function bandShapes(lows, highs, scale, shape = 'step') {
    const isBoth = lows.map((low, index) => down(low, scale) !== null && down(highs[index], scale) !== null);
    const cut = (values) => values.map((value, index) => (isBoth[index] ? value : null));
    const [under, over] = [runsOf(cut(lows), scale), runsOf(cut(highs), scale)];
    const f = (value) => `${(value / 10).toFixed(2)}%`;

    return over.map((run, index) => {
        const [top, foot] = [cornersOf(run, lows.length, shape), cornersOf(under[index], lows.length, shape).reverse()];

        return `polygon(${[...top, ...foot].map(([x, y]) => `${f(x)} ${f(y)}`).join(', ')})`;
    });
}
