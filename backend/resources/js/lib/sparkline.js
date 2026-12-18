/*
 * The geometry of a sparkline — V3 §45.
 *
 * Kept out of the component because it is arithmetic, and arithmetic drawn wrong in a chart
 * does not throw: it just shows a shape that is not the shape of the data. Two rules this
 * holds that a decorative sparkline does not:
 *
 *   - A missing reading breaks the line. One path per unbroken run, so the space where
 *     nothing was measured stays empty rather than being crossed by a straight segment that
 *     claims a steady change nobody observed.
 *   - A lone reading between two gaps is still drawn, as a dot's worth of path. It was
 *     measured; a chart that silently drops it is hiding a measurement.
 *
 * The baseline is the series' own minimum rather than zero, which is only safe because a
 * sparkline carries no axis and no zero line: nothing in it can be read as a proportion. A
 * proportion needs a full chart with a labelled axis starting at zero.
 */

/** Padding inside the box, so the stroke and the end dot are not clipped. */
export const PAD = 2;

/** Decimal strings, numbers, nulls and rubbish, read as numbers or as nothing. */
export function readings(values) {
    return (values ?? []).map((value) => {
        if (value === null || value === undefined || value === '') return null;

        const amount = Number(value);

        return Number.isFinite(amount) ? amount : null;
    });
}

/**
 * The series' own bounds, or null where nothing was measured.
 *
 * @returns {{low: number, span: number, steps: number}|null}
 */
export function bounds(points) {
    const known = points.filter((value) => value !== null);

    if (known.length === 0) return null;

    const low = Math.min(...known);
    const high = Math.max(...known);

    return {
        low,
        // A flat series would divide by nothing; given a span of one it draws down the middle,
        // which is what flat looks like.
        span: high - low || 1,
        steps: Math.max(points.length - 1, 1),
    };
}

/**
 * One SVG path per unbroken run of readings.
 *
 * @param {Array<number|null>} points
 * @param {{width: number, height: number}} box
 * @returns {string[]}
 */
export function paths(points, box) {
    const scale = bounds(points);

    if (!scale) return [];

    const runs = [];
    let run = [];

    points.forEach((value, index) => {
        if (value === null) {
            if (run.length) runs.push(run);
            run = [];

            return;
        }

        run.push(place(value, index, scale, box));
    });

    if (run.length) runs.push(run);

    return runs.map((coordinates) => {
        const drawn = coordinates.map(({ x, y }) => `${x.toFixed(1)},${y.toFixed(1)}`);

        return drawn.length === 1 ? `M${drawn[0]} l0.01,0` : `M${drawn.join(' L')}`;
    });
}

/** Where the latest reading sits, for the dot a sparkline is read from. */
export function endPoint(points, box) {
    const scale = bounds(points);

    if (!scale) return null;

    for (let index = points.length - 1; index >= 0; index -= 1) {
        if (points[index] !== null) {
            return place(points[index], index, scale, box);
        }
    }

    return null;
}

function place(value, index, scale, box) {
    const usableWidth = box.width - PAD * 2;
    const usableHeight = box.height - PAD * 2;

    return {
        x: PAD + (usableWidth * index) / scale.steps,
        y: PAD + usableHeight - (usableHeight * (value - scale.low)) / scale.span,
    };
}
