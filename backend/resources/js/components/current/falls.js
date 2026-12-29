/*
 * The same water seen from the side: it runs along the top, and at each gate what is spent falls out of its foot into a well of its own,
 * the first to fall lowest. Everything on one scale. In pixels from the start of the page.
 */
import { known } from '../charts/scale.js';

const r = (value) => Number(value.toFixed(1));

export function fallsOf({ sources, drops, total }, { width, height, start = 150, end = 150, foot = 46, head = 0, most = 170, step = 9, sunk = 0 }) {
    const whole = known(total);
    if (!(whole > 0)) return null;
    const amount = (one) => Math.max(0, known(one.value) ?? 0);
    const k = most / whole;
    const x0 = start;
    const xEnd = width - end;
    const yFoot = height - foot;
    let port = whole * k;
    const bend = 24;
    const xNet = xEnd - bend - amountLeft(drops, whole, k, amount);
    // As much room between any two of them, whatever each carries: a wide fall does not run over the next.
    const wides = drops.map((one) => (amount(one) > 0 ? Math.max(amount(one) * k, 2.5) : 0));
    const first = x0 + (xNet - x0) * 0.16;
    const between = Math.max(4, (xNet - first - wides.reduce((sum, one) => sum + one, 0)) / Math.max(1, drops.length));
    let next = first;
    const lanes = drops.map((one, n) => {
        const thick = amount(one) * k;
        port -= thick;
        const w = wides[n];
        const x = next;
        next += w + between;
        const [y1, y2] = [head + port, head + port + thick];

        return { ...one, n, thick: w, x, port, mid: x + bend + w / 2, d: bow(Math.max(x0, x - 60), x, y1, y2, w, bend, yFoot), y1, y2 };
    });
    const left = Math.max(1, port);
    // The trunk, whose foot steps up behind every fall, and which falls itself at the end: that is what is left.
    const outer = bend + left;
    let line = `M${r(x0)} ${r(head)}H${r(xNet)}A${r(outer)} ${r(outer)} 0 0 1 ${r(xNet + outer)} ${r(head + outer)}V${r(yFoot - sunk)}H${r(xNet + bend)}V${r(head + left + bend)}A${bend} ${bend} 0 0 0 ${r(xNet)} ${r(head + left)}`;
    [...lanes].reverse().forEach((lane) => { line += `H${r(lane.x)}V${r(lane.y2)}`; });
    line += `H${r(x0)}Z`;
    let at = 0;
    const inlets = sources.map((one) => { const thick = amount(one) * k; const inlet = { ...one, y: head + at, thick }; at += thick; return inlet; });
    const streams = [];
    const run = (y, x, y2, to, key) => { const q = bend + y2 - y; return { key, to, d: `M${r(x0)} ${r(y)}H${r(x)}A${r(q)} ${r(q)} 0 0 1 ${r(x + q)} ${r(y + q)}V${r(to === 'left' ? yFoot - 30 : yFoot)}` }; };
    for (let d = step / 2; d < whole * k; d += step) {
        const lane = lanes.find((one) => d >= one.port && d <= one.port + amount(one) * k);
        streams.push(lane ? run(head + d, lane.x, lane.y2, lane.key, d) : run(head + d, xNet, head + left, 'left', d));
    }

    return { k, x0, xEnd, xNet, yFoot, head, whole: whole * k, left, line, lanes, inlets, streams, goal: { mid: xNet + bend + left / 2, thick: left }, edgeAt: (down) => xNet + Math.sqrt(Math.max(0, outer ** 2 - Math.max(0, outer - down) ** 2)) };
}

const amountLeft = (drops, whole, k, amount) => Math.max(1, whole * k - drops.reduce((sum, one) => sum + amount(one) * k, 0));
/** Out of the foot of the trunk, a quarter round, and straight down. */
const bow = (from, x, y1, y2, w, bend, foot) => `M${r(from)} ${r(y1)}H${r(x)}A${r(bend + w)} ${r(bend + w)} 0 0 1 ${r(x + bend + w)} ${r(y1 + bend + w)}V${r(foot)}H${r(x + bend)}V${r(y2 + bend)}A${bend} ${bend} 0 0 0 ${r(x)} ${r(y2)}H${r(from)}Z`;
