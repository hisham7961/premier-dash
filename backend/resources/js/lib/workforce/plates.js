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

/** Somebody's sign, and beneath it the head it stands over: what a plate should leave free. */
export const signs = (figures) => figures.filter(({ seen }) => seen).map(({ x, y }) => ({ x: x - 13, y: y - 13, width: 26, height: 50 }));
const over = (a, b) => Math.max(0, Math.min(a.x + a.width, b.x + b.width) - Math.max(a.x, b.x)) * Math.max(0, Math.min(a.y + a.height, b.y + b.height) - Math.max(a.y, b.y));

/** Down, up and along, in parts of what a plate may give way: the nearest first. */
const STEPS = [[0, 0], [0, 0.5], [0, -0.5], [0.5, 0], [-0.5, 0], [0, 1], [0, -1], [0.5, 0.5], [-0.5, 0.5], [0.5, 1], [-0.5, 1], [0.5, -1], [-0.5, -1], [0, 1.6], [0, -1.6], [0.5, 1.6], [-0.5, 1.6], [0.5, -1.6], [-0.5, -1.6], [0.9, 0], [-0.9, 0]];

/**
 * Plates over rooms or people: the first in the list are laid first, a plate that would cover one of them gives
 * way a little downwards or up, and is left out where that is not enough.
 *
 * With `free`, plates give way to what stands in the picture too, and along their wall as well: each is laid where
 * it covers none of it, or else the least. Where it stood before (`last`, by its name) it stays as long as that is
 * free, so that nothing jumps while somebody walks by.
 *
 * @param {{id: string, x: number, y: number, seen: boolean}[]} spots  where the middle of the lower edge of each belongs
 * @param {{free?: {x: number, y: number, width: number, height: number}[], last?: Map<string, number[]>}} [more]
 */
export function withoutCovering(spots, sizeOf, box, taken = [], give = 44, { free = [], last = new Map() } = {}) {
    const laid = [...taken];
    const shown = [];
    for (const one of spots) {
        if (!one.seen) continue;
        const { width, height } = sizeOf(one.id);
        if (Math.abs(clamp(one.x - width / 2, GAP, Math.max(GAP, box.width - width - GAP)) + width / 2 - one.x) > width) continue;
        const steps = (free.length > 0 ? [last.get(one.id), ...STEPS] : STEPS.filter(([along]) => along === 0)).filter(Boolean);
        const places = steps.map((step) => ({
            step, x: clamp(one.x - width / 2 + step[0] * width, GAP, Math.max(GAP, box.width - width - GAP)), y: clamp(one.y - height + step[1] * give, GAP, box.height - height - GAP), width, height,
        })).filter((place) => !laid.some((other) => meet(place, other))).map((place) => ({ ...place, covers: free.reduce((sum, other) => sum + over(place, other), 0) }));
        if (places.length === 0) continue;
        const best = places.reduce((least, place) => (place.covers < least.covers ? place : least));
        last.set(one.id, best.step);
        laid.push(best);
        shown.push({ id: one.id, x: Math.round(best.x), y: Math.round(best.y), width, height });
    }

    return shown;
}

const wayTo = (step, height) => Math.hypot(step[0], step[1]) + (step[1] > 0 ? height : 0);
/** Where a name may go, from the sign it belongs to: over it, beside it, and further up and aside. In pixels. */
const AROUND = [0, 16, 32, 50, 70, 92, 116, 142].flatMap((up) => [0, 0.55, -0.55, 1.1, -1.1, 1.7, -1.7].map((aside) => [aside, up]));

/**
 * The names of people over their signs. Everybody in the list gets theirs: where there is no room at the head it goes further up or
 * aside, and a short line leads back to whose it is. None covers another, and none covers a sign while there is any place left.
 *
 * @param {{id: string, x: number, y: number, seen: boolean}[]} people  the middle of the sign of each
 * @param {{x: number, y: number, width: number, height: number}[]} [taken]  plates that stand already
 * @param {{x: number, y: number, width: number, height: number}[]} [free]  what is to be left free, the signs above all
 * @param {Map<string, number[]>} [last]  where each stood before
 * @returns {{id: string, x: number, y: number, width: number, height: number, line: number[][]|null}[]}
 */
export function namesOver(people, sizeOf, box, taken = [], free = [], last = new Map()) {
    const laid = [...taken];

    return people.filter(({ seen }) => seen).sort((a, b) => a.y - b.y || a.x - b.x).map((one) => {
        const { width, height } = sizeOf(one.id);
        const placed = (step) => {
            const place = { step, x: clamp(one.x - width / 2 + step[0] * width, GAP, Math.max(GAP, box.width - width - GAP)), y: clamp(one.y - 14 - height - step[1], GAP, Math.max(GAP, box.height - height - GAP)), width, height };

            return { ...place, cost: laid.reduce((sum, other) => sum + over(place, other) * 40, 0) + free.reduce((sum, other) => sum + over(place, other) * 6, 0) + wayTo([step[0] * width, step[1]], 0) * 0.5 };
        };
        const before = last.has(one.id) ? placed(last.get(one.id)) : null;
        const best = AROUND.map(placed).reduce((least, place) => (place.cost < least.cost ? place : least));
        const place = before && before.cost <= best.cost * 1.4 + 6 ? before : best;
        last.set(one.id, place.step);
        laid.push(place);
        const foot = [clamp(one.x, place.x + 8, place.x + width - 8), place.y + height];
        const isAway = Math.hypot(foot[0] - one.x, foot[1] - (one.y - 11)) > 12;

        return { id: one.id, x: Math.round(place.x), y: Math.round(place.y), width, height, line: isAway ? [foot, [one.x, one.y - 9]].map((at) => at.map(Math.round)) : null };
    });
}

/**
 * The plates of the rooms of a plan, each inside its own room or on its wall, where it covers nobody: along the back wall first,
 * then before the front one, then between, and on the front wall, where another room begins, at the very last.
 *
 * @param {{id: string, x: number, y: number, w: number, h: number}[]} rooms  in pixels of the plan
 * @param {{x: number, y: number, width: number, height: number}[]} people  whoever is drawn, with their sign and name
 * @returns {Map<string, {x: number, y: number}>}  the first corner of each plate
 */
export function inTheirRoom(rooms, sizeOf, people, box) {
    const laid = [];
    const out = new Map();
    for (const room of [...rooms].sort((a, b) => a.w * a.h - b.w * b.h)) {
        const { width, height } = sizeOf(room.id);
        const downs = [-0.58 * height, 3, room.h - height - 3, ...[0.7, 0.5, 0.3].map((part) => room.h * part - height / 2), room.h - height * 0.42];
        const alongs = [0.5, 0.25, 0.75, 0, 1].map((part) => (room.w - width) * part);
        const best = downs.flatMap((down, n) => alongs.map((along, m) => {
            const place = { x: clamp(room.x + along, 2, Math.max(2, box.width - width - 2)), y: clamp(room.y + down, -0.6 * height, Math.max(0, box.height - height * 0.6)), width, height };

            return { ...place, cost: people.reduce((sum, one) => sum + over(place, one), 0) * 10 + laid.reduce((sum, one) => sum + over(place, one), 0) * 20 + n * 9 + m * 5 };
        })).reduce((least, place) => (place.cost < least.cost ? place : least));
        laid.push(best);
        out.set(room.id, { x: Math.round(best.x), y: Math.round(best.y) });
    }

    return out;
}

/**
 * The plates of the houses of the table: each stands on its own board, before its house, and none covers another or lies on the board
 * behind or before it. `x`, `y` is the middle of the front edge of a board. What has no room gives way along that edge.
 *
 * @param {{id: string, x: number, y: number, seen: boolean}[]} spots
 * @returns {{id: string, x: number, y: number, width: number, height: number}[]}
 */
export function onTheirBoards(spots, sizeOf, box) {
    const laid = [];
    for (const one of [...spots].filter(({ seen }) => seen).sort((a, b) => b.y - a.y || a.x - b.x)) {
        const { width, height } = sizeOf(one.id);
        const placed = [0, 0.2, -0.2, 0.4, -0.4, 0.7, -0.7].flatMap((aside) => [0, 0.35, 0.8].map((down) => {
            const place = { id: one.id, x: Math.round(clamp(one.x - width / 2 + aside * width, GAP, Math.max(GAP, box.width - width - GAP))), y: Math.round(clamp(one.y - height * 0.8 + down * height, GAP, Math.max(GAP, box.height - height - GAP))), width, height };

            return { place, cost: laid.reduce((sum, other) => sum + over(place, other), 0) * 10 + Math.abs(aside) * width + down * height };
        }));
        laid.push(placed.reduce((least, next) => (next.cost < least.cost ? next : least)).place);
    }

    return laid;
}
