/*
 * The outlines more than one drawing takes: a bar whose corners are round, each by its own, a part of a ring with round corners, and
 * a point on a ring. Turns are counted from the top, 0 to 1, the way a clock goes.
 */
const n = (value) => Math.round(value * 100) / 100;
export const onRing = (cx, cy, radius, turn) => { const angle = (turn - 0.25) * 2 * Math.PI; return [n(cx + radius * Math.cos(angle)), n(cy + radius * Math.sin(angle))]; };

export function barOf(x, y, wide, tall, top, bottom = top) {
    const a = Math.max(0, Math.min(top, wide / 2, tall));
    const b = Math.max(0, Math.min(bottom, wide / 2, tall - a));

    return `M${n(x)} ${n(y + a)}a${n(a)} ${n(a)} 0 0 1 ${n(a)} ${n(-a)}h${n(wide - 2 * a)}a${n(a)} ${n(a)} 0 0 1 ${n(a)} ${n(a)}v${n(tall - a - b)}a${n(b)} ${n(b)} 0 0 1 ${n(-b)} ${n(b)}h${n(-(wide - 2 * b))}a${n(b)} ${n(b)} 0 0 1 ${n(-b)} ${n(-b)}Z`;
}

/** From one turn to another, between two radii. `gap` is the ground left to its neighbour. */
export function ringPart(cx, cy, outer, inner, from, to, round = 8, gap = 3) {
    const T = 2 * Math.PI;
    const span = (to - from) * T;
    const [go, gi] = [gap / 2 / outer, gap / 2 / inner];
    const c = Math.max(0, Math.min(round, (outer - inner) / 2, ((span - 2 * gi) * inner) / 2.05));
    const [ao, bo, ai, bi] = [from + go / T, to - go / T, from + gi / T, to - gi / T];
    const [co, ci] = [c / outer / T, c / inner / T];
    const p = (radius, turn) => onRing(cx, cy, radius, turn).join(' ');
    const big = (one, other) => (other - one > 0.5 ? 1 : 0);

    return `M${p(outer, ao + co)}A${outer} ${outer} 0 ${big(ao + co, bo - co)} 1 ${p(outer, bo - co)}Q${p(outer, bo)} ${p(outer - c, bo)}L${p(inner + c, bi)}Q${p(inner, bi)} ${p(inner, bi - ci)}A${inner} ${inner} 0 ${big(ai + ci, bi - ci)} 0 ${p(inner, ai + ci)}Q${p(inner, ai)} ${p(inner + c, ai)}L${p(outer - c, ao)}Q${p(outer, ao)} ${p(outer, ao + co)}Z`;
}
