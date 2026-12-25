/*
 * Where the words over the picture of an office stand. The engine says where a floor, a room or somebody is
 * on the canvas (`onSpots`); here the plates are laid so that none covers another. All in pixels of the canvas,
 * from its left edge in every language: the picture itself is not mirrored.
 */
const GAP = 8;
const clamp = (value, least, most) => Math.max(least, Math.min(most, value));
const meet = (a, b) => a.x < b.x + b.width + GAP && b.x < a.x + a.width + GAP && a.y < b.y + b.height + GAP && b.y < a.y + a.height + GAP;

/**
 * The names of the floors, each with the line that leads to it. Beside the building where there is room for them,
 * from the roof down; else over its roof in one row, the line of a lower floor running outside those above it.
 * Where there is neither, they stand at the edge of the picture over the house and need no line.
 *
 * @param {{id: string, x: number, y: number, seen: boolean}[]} spots
 * @param {(id: string) => {width: number, height: number}} sizeOf
 * @returns {{id: string, x: number, y: number, line: number[][]|null}[]}  `line` from the floor to its plate
 */
export function besideTheHouse(spots, sizeOf, box, reach = 46) {
    const seen = spots.filter((one) => one.seen).sort((a, b) => a.y - b.y).map((one) => ({ ...one, ...sizeOf(one.id) }));
    if (seen.length === 0) return [];
    const [widest, across] = [Math.max(...seen.map(({ width }) => width)), seen.reduce((sum, { width }) => sum + width + GAP * 2, 0)];
    const edge = Math.max(...seen.map(({ x }) => x));
    if (edge + reach + widest + GAP <= box.width) return inAColumn(seen, box, reach);

    return seen[0].y - seen[0].height - OVER_THE_ROOF > GAP && across < box.width * 0.8 ? overTheRoof(seen, box) : inAColumn(seen, box, reach);
}

/** How far over the highest floor a plate stands at least, and where there is sky enough: clear of what stands on the roof. */
const OVER_THE_ROOF = 74;
const CLEAR = 132;
const LANE = 9;

function overTheRoof(seen, box) {
    const y = Math.max(GAP, seen[0].y - seen[0].height - CLEAR);
    let right = box.width - GAP;

    // Each floor has a lane of its own, outside that of the floor above it, and the plate of the lowest stands at the edge.
    const lanes = [];
    for (const one of seen) lanes.push(Math.min(box.width - 4, Math.max(one.x, (lanes.at(-1) ?? 0) + LANE)));
    return [...seen].reverse().map((one, index) => {
        const lane = lanes[seen.length - 1 - index];
        const x = right - one.width;
        right = x - GAP * 2;
        const down = clamp(lane, x + 12, x + one.width - 12);
        const middle = y + one.height + 16 + index * 8;

        return { id: one.id, x: Math.round(x), y: Math.round(y), line: [[one.x, one.y], [lane, one.y], ...(down === lane ? [] : [[lane, middle], [down, middle]]), [down, y + one.height]].map((at) => at.map(Math.round)) };
    }).reverse();
}

function inAColumn(seen, box, reach) {
    const tall = seen.reduce((sum, { height }) => sum + height + GAP, 0);
    // From the lowest up, so that the last never falls out of the picture.
    let below = Math.max(tall, box.height - GAP);
    let above = GAP;
    const laid = seen.map((one) => {
        const y = Math.max(above, one.y - reach / 2 - one.height / 2);
        above = y + one.height + GAP;

        return { ...one, at: one.y, y };
    });
    for (const one of [...laid].reverse()) {
        one.y = Math.min(one.y, below - one.height);
        below = one.y - GAP;
    }

    return laid.map(({ id, x: from, at, y, width, height }) => {
        const [x, level] = [clamp(from + reach, GAP, Math.max(GAP, box.width - width - GAP)), y + height / 2];
        const slant = Math.min(Math.abs(level - at), Math.max(0, x - from - 8));

        return { id, x: Math.round(x), y: Math.round(y), line: x - from > 14 ? [[from, at], [from + slant, level], [x, level]].map((point) => point.map(Math.round)) : null };
    });
}

/**
 * Plates over rooms or people: the first in the list are laid first, a plate that would cover one of them gives
 * way a little downwards or up, and is left out where that is not enough.
 *
 * @param {{id: string, x: number, y: number, seen: boolean}[]} spots  where the middle of the lower edge of each belongs
 */
export function withoutCovering(spots, sizeOf, box, taken = [], give = 44) {
    const laid = [...taken];
    const shown = [];
    for (const one of spots) {
        if (!one.seen) continue;
        const { width, height } = sizeOf(one.id);
        const x = clamp(one.x - width / 2, GAP, Math.max(GAP, box.width - width - GAP));
        if (Math.abs(x + width / 2 - one.x) > width) continue;
        const free = [0, 0.5, -0.5, 1, -1].map((part) => ({ x, y: clamp(one.y - height + part * give, GAP, box.height - height - GAP), width, height })).find((place) => !laid.some((other) => meet(place, other)));
        if (!free) continue;
        laid.push(free);
        shown.push({ id: one.id, x: Math.round(free.x), y: Math.round(free.y), width, height });
    }

    return shown;
}
