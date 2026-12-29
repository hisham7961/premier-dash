/*
 * A floor as it stands on a table, seen from before it and a little from its side: what the flat plan becomes when it is laid
 * down, with everything on it as high as it is, and the walls cut low, so that one looks into every room. No graphics card and
 * no model: polygons out of the same reading of the layout (`plan.js`), in metres, in the order in which they are painted.
 *
 * The drawing itself stays a plan; `LAID` lays it down (a CSS matrix), and `UPRIGHT` puts up again what stands on it.
 */
const [LEAN, DEEP] = [-0.27, 0.53];
const HIGH = Math.sqrt(1 - DEEP * DEEP);
const f = (n) => Math.round(n * 1000) / 1000;

/** The matrix that lays a plan down, the one that undoes it, and how much of its depth goes aside and is left. */
export const LAID = `matrix(1, 0, ${LEAN}, ${DEEP}, 0, 0)`;
export const UPRIGHT = `matrix(1, 0, ${f(-LEAN / DEEP)}, ${f(1 / DEEP)}, 0, 0)`;
export const ASIDE = -LEAN;
export const LEFT = DEEP;

/** Of a plan `wide` and `deep`: the shape it has laid down, and in it the width of the plan and how far it stands aside. */
export function laidShape(wide, deep) {
    const all = wide + ASIDE * deep;

    return { shape: (all / (LEFT * deep)).toFixed(3), wide: `${((wide / all) * 100).toFixed(2)}%`, aside: `${(((ASIDE * deep) / all) * 100).toFixed(2)}%` };
}

/** Where a point goes that is lifted by so many metres, in the measure of the plan. */
export const lifted = (point, by) => [point[0] + (LEAN / DEEP) * HIGH * by, point[1] - (HIGH / DEEP) * by];

/** Around a set of points: the outline of a body between its foot and its top. */
export function around(points) {
    const all = [...points].sort((a, b) => a[0] - b[0] || a[1] - b[1]);
    const turn = (o, a, b) => (a[0] - o[0]) * (b[1] - o[1]) - (a[1] - o[1]) * (b[0] - o[0]);
    const half = (list) => {
        const out = [];
        for (const p of list) { while (out.length > 1 && turn(out.at(-2), out.at(-1), p) <= 0) out.pop(); out.push(p); }

        return out.slice(0, -1);
    };

    return [...half(all), ...half(all.reverse())];
}

/**
 * Whoever sits so near to somebody that their faces would cover one another moves aside a little, along the desk before anything else, until
 * each face stands alone with its sign.
 *
 * @template {{x: number, z: number}} T
 * @param {T[]} people  where each sits, in metres
 * @param {(one: T) => {w: number, h: number}} sizeOf  how large each is drawn, in metres of the picture
 * @param {{laid?: boolean, width?: number, depth?: number}} [how]  `laid`: the plan is laid down; the floor nobody leaves
 * @returns {T[]}  the same people, with the places they are drawn at
 */
export function standApart(people, sizeOf, { laid = true, width = Infinity, depth = Infinity } = {}) {
    const [lean, deep] = laid ? [LEAN, DEEP] : [0, 1];
    const at = people.map((one) => { const { w, h } = sizeOf(one); return { x: one.x + lean * one.z, y: deep * one.z, w, h }; });
    for (let round = 0; round < 120; round += 1) {
        let moved = false;
        for (let i = 0; i < at.length; i += 1) for (let j = i + 1; j < at.length; j += 1) {
            const [a, b] = [at[i], at[j]];
            const [dx, dy] = [b.x - a.x, b.y - a.y];
            const [into, onto] = [(a.w + b.w) / 2 - Math.abs(dx), (a.h + b.h) / 2 - Math.abs(dy)];
            if (into <= 0.001 || onto <= 0.001) continue;
            moved = true;
            if (into <= onto * 1.6) { const by = (into / 2 + 0.002) * (dx < 0 ? -1 : 1); a.x -= by; b.x += by; } else { const by = (onto / 2 + 0.002) * (dy < 0 ? -1 : 1); a.y -= by; b.y += by; }
        }
        for (const one of at) {
            one.y = Math.min(deep * depth, Math.max(0, one.y));
            const aside = lean * (one.y / deep);
            one.x = Math.min(width + aside, Math.max(aside, one.x));
        }
        if (!moved) break;
    }

    return people.map((one, n) => { const z = at[n].y / deep; return { ...one, z, x: at[n].x - lean * z }; });
}

const boxOf = ({ x, z, w, d, turn = 0 }) => {
    const [c, s] = [Math.cos((turn * Math.PI) / 180), Math.sin((turn * Math.PI) / 180)];

    return [[-w / 2, -d / 2], [w / 2, -d / 2], [w / 2, d / 2], [-w / 2, d / 2]].map(([a, b]) => [x + a * c + b * s, z + b * c - a * s]);
};
const ovalOf = ({ x, z, w, d, turn = 0 }, steps = 18) => {
    const [c, s] = [Math.cos((turn * Math.PI) / 180), Math.sin((turn * Math.PI) / 180)];

    return Array.from({ length: steps }, (_, n) => { const [a, b] = [(Math.cos((n / steps) * 2 * Math.PI) * w) / 2, (Math.sin((n / steps) * 2 * Math.PI) * d) / 2]; return [x + a * c + b * s, z + b * c - a * s]; });
};

const SOFT = new Set(['sofa', 'armchair']);
const HANGS = new Set(['picture', 'relief', 'swatches', 'plan_board', 'dark_screens', 'wall_screen', 'wall_lamp', 'curtain', 'display', 'review_wall', 'entrance']);
/** So high the walls are left, and nothing on the floor is drawn higher but what grows or gives light. */
export const CUT = 0.95;
const SEAT = 0.46;

/**
 * Everything that stands on a floor, from the back to the front.
 *
 * @param {object} floor of `readPlan`
 * @param {object[]} seats the chairs of this floor
 * @returns {{key: string, look: string, side: number[][]|null, top: number[][], at: number, piece?: string}[]}
 */
export function standingOn(floor, seats = []) {
    const out = [];
    const body = (key, look, foot, high, more = {}, from = 0) => {
        const [low, top] = [foot.map((p) => lifted(p, from)), foot.map((p) => lifted(p, high))];
        out.push({ key, look, side: around([...low, ...top]), top, at: Math.max(...foot.map(([, z]) => z)), ...more });
    };
    for (const wall of [...floor.walls, ...floor.slants]) {
        const long = Math.hypot(wall.x2 - wall.x1, wall.z2 - wall.z1);
        const parts = wall.axis === 'x' ? 1 : Math.max(1, Math.round(long / 1.2)); // what runs away from the eye is painted piece by piece
        const [nx, nz] = [(-(wall.z2 - wall.z1) / long) * (wall.thick ?? 0.1) * 0.5, ((wall.x2 - wall.x1) / long) * (wall.thick ?? 0.1) * 0.5];
        for (let n = 0; n < parts; n += 1) {
            const at = (part) => [wall.x1 + (wall.x2 - wall.x1) * part, wall.z1 + (wall.z2 - wall.z1) * part];
            const [a, b] = [at(n / parts), at((n + 1) / parts)];
            body(`${wall.id}/${n}`, wall.kind === 'glass' ? 'pane' : 'wall', [[a[0] + nx, a[1] + nz], [b[0] + nx, b[1] + nz], [b[0] - nx, b[1] - nz], [a[0] - nx, a[1] - nz]], wall.kind === 'half' ? CUT * 0.7 : CUT);
        }
    }
    for (const seat of seats) body(seat.id, 'chair', boxOf({ x: seat.x, z: seat.z, w: 0.5, d: 0.48, turn: seat.turn }), SEAT);
    for (const piece of floor.pieces) {
        const { id, kind } = piece;
        if (HANGS.has(kind) || kind.startsWith('rug')) continue;
        if (kind.startsWith('plant_')) out.push({ key: id, look: 'plant', side: null, top: [[piece.x, piece.z], ...[0.45, 0.85, 1.2].map((by) => lifted([piece.x, piece.z], by))], size: piece.w * 0.55, at: piece.z + piece.d / 2 });
        else if (kind === 'floor_lamp') out.push({ key: id, look: 'lamp', side: null, top: [[piece.x, piece.z], lifted([piece.x, piece.z], 1.5)], at: piece.z + 0.2 });
        else if (kind === 'lift') body(id, 'lift', boxOf(piece), 1.15);
        else if (piece.round || kind.includes('round') || kind.includes('oval')) body(id, 'wood', ovalOf(piece), Math.min(piece.h ?? 0.74, CUT), {}, 0.5 * Math.min(piece.h ?? 0.74, CUT));
        else if (SOFT.has(kind)) body(id, 'soft', boxOf(piece), 0.5);
        else if (kind === 'planter' || kind === 'green_wall') body(id, 'green', boxOf(piece), Math.min(piece.h ?? 0.6, 0.75));
        else body(id, kind.includes('desk') ? 'desk' : 'wood', boxOf(piece), Math.min(piece.h ?? 0.74, CUT + 0.1), { piece: id, x: piece.x, z: piece.z, turn: piece.turn, high: Math.min(piece.h ?? 0.74, CUT + 0.1) });
    }

    return out.sort((a, b) => a.at - b.at);
}
