/*
 * The path of a line through its figures, on a field of 1000 by 1000 that the picture stretches to its size.
 *
 * Three shapes: a step, where each figure holds for the whole of its period; a straight line from the middle of one period to the
 * middle of the next; and a soft one, which goes through every figure and between two neighbours never leaves the span between
 * them, so that no top and no floor is drawn that nobody measured. Its figures stand on it as beads. Where a figure is missing
 * the line ends and begins again behind the gap.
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

/** A course through its points that never goes above the higher or under the lower of two neighbours (monotone, Fritsch and Carlson). */
export function softOf(points) {
    const count = points.length;
    if (count < 3) return `M${points.map(([x, y]) => `${x} ${y}`).join('L')}`;
    const slopes = points.slice(1).map(([x, y], index) => (y - points[index][1]) / (x - points[index][0] || 1));
    const leans = points.map((_, index) => (index === 0 ? slopes[0] : index === count - 1 ? slopes[count - 2] : slopes[index - 1] * slopes[index] <= 0 ? 0 : (slopes[index - 1] + slopes[index]) / 2));
    slopes.forEach((slope, index) => {
        if (slope === 0) { leans[index] = 0; leans[index + 1] = 0; return; }
        const [a, b] = [leans[index] / slope, leans[index + 1] / slope];
        const far = a * a + b * b;
        if (far > 9) { const by = 3 / Math.sqrt(far); leans[index] = by * a * slope; leans[index + 1] = by * b * slope; }
    });
    const f = (value) => Number(value.toFixed(2));

    return points.slice(1).reduce((path, [x, y], index) => {
        const [px, py] = points[index];
        const third = (x - px) / 3;

        return `${path}C${f(px + third)} ${f(py + leans[index] * third)} ${f(x - third)} ${f(y - leans[index + 1] * third)} ${f(x)} ${f(y)}`;
    }, `M${points[0][0]} ${points[0][1]}`);
}
const drawnThrough = (corners, shape) => (shape === 'soft' ? softOf(corners) : `M${corners.map(([x, y]) => `${x} ${y}`).join('L')}`);

export function linePath(values, scale, shape = 'step') {
    return runsOf(values, scale).map((run) => drawnThrough(cornersOf(run, values.length, shape), shape)).join('');
}

/** The same with the ground beneath it down to nought, or to the foot of the picture where nought is not in it. */
export function areaPath(values, scale, shape = 'step') {
    const foot = at(Math.min(1, Math.max(0, down(0, scale))));

    return runsOf(values, scale).map((run) => {
        const corners = cornersOf(run, values.length, shape);

        return `M${corners[0][0]} ${foot}L${drawnThrough(corners, shape).slice(1)}L${corners.at(-1)[0]} ${foot}Z`;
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
