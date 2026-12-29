/*
 * Several currents lying on each other, worked out: the whole of every period and what it was made of. No drawing here, only numbers.
 *
 * Between two periods every edge goes by the same curve, so a current keeps its share of the whole all the way and no two of them cross.
 */
import { known } from '../charts/scale.js';

/** The largest lies at the foot, and what is only the rest lies on top of all. */
export const ordered = (parts) => [...parts].map((one) => ({ ...one, of: one.values.reduce((sum, value) => sum + (known(value) ?? 0), 0) })).sort((a, b) => Number(Boolean(a.isRest)) - Number(Boolean(b.isRest)) || b.of - a.of);

/** A period stands only where each of its parts is known and none is under nought: a pile with a hole in it says a sum that is not so. */
export const stands = (parts, index) => parts.length > 0 && parts.every(({ values }) => (known(values[index]) ?? -1) >= 0);

/**
 * @returns {{ runs: number[][], gaps: number[], edges: number[][] }} the stretches of periods that stand, those that do not, and for every period
 *          the edges from nought up, one more than there are parts
 */
export function piled(parts, count) {
    const [runs, gaps] = [[], []];
    for (let i = 0; i < count; i += 1) {
        if (!stands(parts, i)) { gaps.push(i); continue; }
        if (i > 0 && runs.at(-1)?.at(-1) === i - 1) runs.at(-1).push(i); else runs.push([i]);
    }
    const edges = Array.from({ length: count }, (_, i) => (gaps.includes(i) ? [] : parts.reduce((up, { values }) => [...up, up.at(-1) + known(values[i])], [0])));

    return { runs, gaps, edges };
}

const n = (v) => Number(v.toFixed(2));
/** Along the points and level at each of them: `C` by the middle between two. */
export const levelled = (points) => points.map(([x, y], i) => { if (i === 0) return `${n(x)} ${n(y)}`; const [px, py] = points[i - 1], mid = n((px + x) / 2); return `C${mid} ${n(py)} ${mid} ${n(y)} ${n(x)} ${n(y)}`; }).join('');
/** What lies between two edges. */
export const banded = (over, under) => `M${levelled(over)}L${levelled([...under].reverse())}Z`;
