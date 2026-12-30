/*
 * Where a river runs. Its sources stand in a stack at the start, join into one trunk, and what the trunk loses leaves it at the gates,
 * the first to leave lowest, so that no two waters cross. Everything on one scale: as thick as what it carries.
 *
 * Worked out in pixels, from the start of the page to its end; whoever draws it turns it round for a page read from the right.
 */
import { known } from '../charts/scale.js';

const GAP = 9;

export function riverOf({ sources, branches, goal, total }, { width, height, start = 128, end = 150, pitch = 34, step = 10, mouth = 0 }) {
    const whole = known(total);
    if (!(whole > 0)) return null;
    const amountOf = (one) => Math.max(0, known(one.value) ?? 0);
    const firsts = sources.map((one) => ({ ...one, amount: amountOf(one) }));
    // From the top: what is left, and then the branches, the last to leave nearest to it.
    const lasts = [{ ...goal, amount: amountOf(goal), isGoal: true }, ...[...branches].reverse().map((one) => ({ ...one, amount: one.value === null ? 0 : amountOf(one) }))];
    const stack = (rows, k) => rows.reduce((sum, { amount, ...one }) => sum + Math.max(amount * k + GAP, one.pitch ?? pitch), -GAP);
    let [low, high] = [0, height / whole];
    for (let n = 0; n < 40; n += 1) { const k = (low + high) / 2; if (Math.max(stack(firsts, k), stack(lasts, k)) > height) high = k; else low = k; }
    const k = low;
    const thickOf = (amount) => (amount > 0 ? Math.max(amount * k, 1.5) : 0);
    const lay = (rows, top) => { let y = top; return rows.map((row) => { const thick = thickOf(row.amount); const least = row.pitch ?? pitch; const room = Math.max(thick + GAP, least); const at = { ...row, thick, y: thick + GAP < least ? y + (least - GAP - thick) / 2 : y, room }; y += room; return at; }); };
    const left = lay(firsts, (height - stack(firsts, k)) / 2);
    const right = lay(lasts, 0);

    const x0 = start + 14;
    const xT = x0 + (width - start - end) * 0.27;
    const xEnd = width - end - 14;
    const gates = branches.length;
    const trunk = whole * k;
    const top = Math.min(height - trunk, Math.max(0, (height - trunk) * 0.3));
    /** What leaves lets go of the trunk over this length, half of it before its gate and half after. */
    const first = (xEnd - xT) * 0.16;
    /** The last gate leaves what remains the room to swing into its block, however wide that block is. */
    const last = Math.max(first, Math.min((xEnd - xT) * 0.6, (xEnd - mouth - xT) * 0.76));
    const ease = Math.min(34, (gates > 1 ? (last - first) / (gates - 1) : first) * 0.42);
    const xG = (n) => xT + first + ((last - first) * n) / Math.max(1, gates - 1);

    let port = 0;
    const inflows = left.map((row) => { const at = { ...row, port, x0, x1: xT }; port += row.amount * k; return at; });
    let foot = trunk;
    const out = right.filter((one) => !one.isGoal).reverse().map((row, n) => { const amount = row.amount * k; foot -= amount; return { ...row, port: foot, x0: xG(n), x1: xEnd }; });
    // What is left runs into its own block, which stands at the end with its figure in it.
    const aim = { ...right[0], port: 0, x0: xG(Math.max(0, gates - 1)) + (gates ? ease : 0), x1: xEnd - mouth };

    const bend = (xa, ya, xb, yb) => { const m = (xb - xa) * 0.5; return `C${r(xa + m)} ${r(ya)} ${r(xb - m)} ${r(yb)} ${r(xb)} ${r(yb)}`; };
    const ribbon = (xa, ya, ta, xb, yb, tb) => `M${r(xa)} ${r(ya)}${bend(xa, ya, xb, yb)}V${r(yb + tb)}${bend(xb, yb + tb, xa, ya + ta)}Z`;

    /** The same, with a level stretch before it, which lies under the trunk where it lets go. */
    const leaving = (xs, xa, ya, ta, xb, yb, tb) => `M${r(xs)} ${r(ya)}H${r(xa)}${bend(xa, ya, xb, yb)}V${r(yb + tb)}${bend(xb, yb + tb, xa, ya + ta)}H${r(xs)}Z`;

    // The trunk in one piece: its head is level, and its foot swings up wherever something leaves, over the water that goes.
    let line = `M${r(xT)} ${r(top)}H${r(aim.x0)}${bend(aim.x0, top, aim.x1, aim.y)}V${r(aim.y + aim.thick)}${bend(aim.x1, aim.y + aim.thick, aim.x0, top + aim.thick)}`;
    [...out].reverse().forEach((one) => { line += `H${r(one.x0 + ease)}${bend(one.x0 + ease, top + one.port, one.x0 - ease, top + one.port + one.amount * k)}`; });
    line += `H${r(xT)}`;
    line += 'Z';

    /* The lines of the current: each from its source to where it ends, at its own distance from the head of the trunk. */
    const streams = [];
    for (let d = step / 2; d < trunk; d += step) {
        const from = inflows.find((one) => d >= one.port && d <= one.port + one.amount * k);
        const to = d < aim.thick ? aim : out.find((one) => d >= one.port && d <= one.port + one.amount * k);
        if (!from || !to) continue;
        const [ya, yb] = [from.y + d - from.port, to.y + d - to.port];
        streams.push({ key: d, from: from.key, to: to.key, d: `M${r(x0)} ${r(ya)}${bend(x0, ya, xT, top + d)}H${r(to.x0)}${bend(to.x0, top + d, to.x1, yb)}` });
    }

    return {
        k, top, trunk, x0, xT, xEnd, line, streams, goal: aim,
        inflows: inflows.map((one) => ({ ...one, d: ribbon(x0, one.y, one.thick, xT + 0.8, top + one.port, Math.max(one.amount * k, 1)) })),
        out: out.map((one) => ({ ...one, d: leaving(one.x0 - ease, one.x0, top + one.port, Math.max(one.amount * k, 1), xEnd, one.y, one.thick) })),
        gates: [xT, ...out.map((one) => one.x0)].map((x, n) => ({ x, y: top, thick: n === 0 ? trunk : out[n - 1].port })),
    };
}

const r = (value) => Number(value.toFixed(1));

/** A line through its points that never leaves the span between two neighbours (Fritsch and Carlson). */
export function softLine(points) {
    if (points.length < 3) return points.map(([x, y], n) => `${n ? 'L' : 'M'}${r(x)} ${r(y)}`).join('');
    const slope = points.slice(1).map(([x, y], n) => (y - points[n][1]) / (x - points[n][0]));
    const at = points.map((_, n) => (n === 0 ? slope[0] : n === slope.length ? slope[n - 1] : slope[n - 1] * slope[n] <= 0 ? 0 : (2 * slope[n - 1] * slope[n]) / (slope[n - 1] + slope[n])));

    return points.slice(1).reduce((path, [x, y], n) => {
        const [px, py] = points[n]; const h = (x - px) / 3;

        return `${path}C${r(px + h)} ${r(py + at[n] * h)} ${r(x - h)} ${r(y - at[n + 1] * h)} ${r(x)} ${r(y)}`;
    }, `M${r(points[0][0])} ${r(points[0][1])}`);
}
