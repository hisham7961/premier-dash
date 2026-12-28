/*
 * The outline of a piece: a rectangle whose corners may be cut out, for a round button or for a neighbour that grips into it.
 * Every turn is round, inwards as well as outwards. `cuts` are `{ ts, te, be, bs: [wide, high] }`, start and end as the page is read.
 */
export function pointsOf(w, h, cuts = {}) {
    const { ts, te, be, bs } = cuts;

    return [
        ...(ts ? [[0, ts[1]], [ts[0], ts[1]], [ts[0], 0]] : [[0, 0]]),
        ...(te ? [[w - te[0], 0], [w - te[0], te[1]], [w, te[1]]] : [[w, 0]]),
        ...(be ? [[w, h - be[1]], [w - be[0], h - be[1]], [w - be[0], h]] : [[w, h]]),
        ...(bs ? [[bs[0], h], [bs[0], h - bs[1]], [0, h - bs[1]]] : [[0, h]]),
    ];
}

export function outlineOf(points, radius) {
    const count = points.length;
    const far = ([a, b], [c, d]) => Math.hypot(c - a, d - b);
    const on = ([a, b], [c, d], by) => { const l = far([a, b], [c, d]) || 1; return [a + ((c - a) * by) / l, b + ((d - b) * by) / l]; };
    const n = (v) => Math.round(v * 100) / 100;

    return `${points.map((at, i) => {
        const before = points[(i + count - 1) % count];
        const after = points[(i + 1) % count];
        const r = Math.min(radius, far(before, at) / 2, far(at, after) / 2);
        const [x1, y1] = on(at, before, r);
        const [x2, y2] = on(at, after, r);
        const turn = (at[0] - before[0]) * (after[1] - at[1]) - (at[1] - before[1]) * (after[0] - at[0]);

        return `${i === 0 ? 'M' : 'L'}${n(x1)} ${n(y1)}A${n(r)} ${n(r)} 0 0 ${turn > 0 ? 1 : 0} ${n(x2)} ${n(y2)}`;
    }).join('')}Z`;
}

/**
 * A cut as it is on a piece of this size. A measure under nought is counted from the other side (`[176, -82]`: all but the 82 at the
 * top), and a function is asked with the whole of its side.
 */
export function cutOf([wide, high], w, h) {
    const of = (one, all) => (typeof one === 'function' ? one(all) : one < 0 ? all + one : one);

    return [of(wide, w), of(high, h)];
}

export function pieceOf(w, h, radius, cuts, mirrored) {
    const points = pointsOf(w, h, Object.fromEntries(Object.entries(cuts).map(([corner, cut]) => [corner, cutOf(cut, w, h)])));

    return outlineOf(mirrored ? points.map(([x, y]) => [w - x, y]) : points, radius);
}

/** A bar whose four corners are round, each by its own. */
export function barOf(x, y, w, h, top, bottom = top) {
    const a = Math.max(0, Math.min(top, w / 2, h)), b = Math.max(0, Math.min(bottom, w / 2, h - a));

    return `M${x} ${y + a}a${a} ${a} 0 0 1 ${a} ${-a}h${w - 2 * a}a${a} ${a} 0 0 1 ${a} ${a}v${h - a - b}a${b} ${b} 0 0 1 ${-b} ${b}h${-(w - 2 * b)}a${b} ${b} 0 0 1 ${-b} ${-b}Z`;
}

/** One part of a ring with round corners, from one turn to another (0 is the top, 1 the whole way round). */
export function ringPart(cx, cy, outer, inner, from, to, r = 7, gap = 3) {
    const at = (radius, turn) => { const a = (turn - 0.25) * 2 * Math.PI; return [cx + radius * Math.cos(a), cy + radius * Math.sin(a)]; };
    const thick = outer - inner;
    const span = (to - from) * 2 * Math.PI;
    const go = gap / 2 / outer, gi = gap / 2 / inner;
    const c = Math.max(0, Math.min(r, thick / 2, ((span - 2 * gi) * inner) / 2.05));
    const T = 2 * Math.PI;
    const ao = from + go / T, bo = to - go / T, ai = from + gi / T, bi = to - gi / T;
    const co = c / outer / T, ci = c / inner / T;
    const p = (v) => v.map((one) => Math.round(one * 100) / 100).join(' ');
    const big = (a, b) => (b - a > 0.5 ? 1 : 0);

    return `M${p(at(outer, ao + co))}A${outer} ${outer} 0 ${big(ao + co, bo - co)} 1 ${p(at(outer, bo - co))}Q${p(at(outer, bo))} ${p(at(outer - c, bo))}L${p(at(inner + c, bi))}Q${p(at(inner, bi))} ${p(at(inner, bi - ci))}A${inner} ${inner} 0 ${big(ai + ci, bi - ci)} 0 ${p(at(inner, ai + ci))}Q${p(at(inner, ai))} ${p(at(inner + c, ai))}L${p(at(outer - c, ao))}Q${p(at(outer, ao))} ${p(at(outer, ao + co))}Z`;
}

/** A course through points that never leaves the span between two neighbours (monotone, Fritsch and Carlson). */
export function courseOf(points) {
    const n = points.length;
    if (n < 2) return n === 1 ? `M${points[0][0]} ${points[0][1]}` : '';
    const d = [], m = [];
    for (let i = 0; i < n - 1; i += 1) d.push((points[i + 1][1] - points[i][1]) / (points[i + 1][0] - points[i][0] || 1));
    m.push(d[0]);
    for (let i = 1; i < n - 1; i += 1) m.push(d[i - 1] * d[i] <= 0 ? 0 : (d[i - 1] + d[i]) / 2);
    m.push(d[n - 2]);
    for (let i = 0; i < n - 1; i += 1) {
        if (d[i] === 0) { m[i] = 0; m[i + 1] = 0; continue; }
        const a = m[i] / d[i], b = m[i + 1] / d[i], s = a * a + b * b;
        if (s > 9) { const k = 3 / Math.sqrt(s); m[i] = k * a * d[i]; m[i + 1] = k * b * d[i]; }
    }
    const f = (v) => Math.round(v * 100) / 100;

    return points.slice(1).reduce((path, [x, y], i) => {
        const [px, py] = points[i], h = (x - px) / 3;

        return `${path}C${f(px + h)} ${f(py + m[i] * h)} ${f(x - h)} ${f(y - m[i + 1] * h)} ${f(x)} ${f(y)}`;
    }, `M${f(points[0][0])} ${f(points[0][1])}`);
}

/** Round steps of an axis over nought. */
export function stepsOf(low, high, wanted = 3) {
    const span = high - low || 1, raw = span / wanted, power = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((one) => one * power).find((one) => one >= raw);
    const all = [];
    for (let v = Math.ceil(low / step) * step; v <= high + step * 1e-6; v += step) all.push(Math.abs(v) < step / 1e6 ? 0 : v);

    return all;
}
