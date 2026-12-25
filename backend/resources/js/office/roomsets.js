/**
 * One room by its set (`resources/office/roomsets.json`): the walls and the furniture where they stand. The office lays its
 * floors by the same sets on the server (`Office\Blueprint`); here they are for the catalogue of a page and for the invented offices.
 */
import { FURNITURE } from './plan.js';
import roomsets from '../../office/roomsets.json' with { type: 'json' };

export const { house, trades, sets } = roomsets;
export const cm = (n) => Math.round(n * 100) / 100;
export const set = (name) => (sets[name].like ? { ...sets[sets[name].like], ...sets[name] } : sets[name]);

/** One room by its set: `mirrored` where it stands on the right, so that its door is towards the middle; `at` as it lies on the floor. */
/** What hangs on the back wall takes the nearest free stretch of it: not behind a shelf, not over another thing. A lamp that finds none is left out. */
function hung(pieces, at, floor) {
    const taken = pieces.filter((p) => { const f = FURNITURE[p.kind]; return !f.wall && !f.crown && f.h > 1.2 && p.z - at.z - f.d / 2 < 0.35; }).map((p) => [p.x - FURNITURE[p.kind].w / 2, p.x + FURNITURE[p.kind].w / 2]);
    const cut = at.z < 0.1 ? floor.cut : 0;
    const from = Math.max(at.x + 0.12, cut + 0.1);
    const to = Math.min(at.x + at.w - 0.12, floor.width - cut - 0.1);
    const out = new Map();
    for (const p of pieces.filter((q) => FURNITURE[q.kind].wall).sort((a, b) => FURNITURE[b.kind].w - FURNITURE[a.kind].w)) {
        const half = FURNITURE[p.kind].w / 2;
        const free = (x) => x - half >= from && x + half <= to && taken.every(([a, b]) => x + half + 0.12 <= a || x - half - 0.12 >= b);
        if (p.kind === 'wall_lamp' && [...out.values()].some((o) => o.kind === 'wall_lamp') && at.w < 5) continue; // one is enough on a short wall
        const apart = (x) => [...out.values()].every((o) => o.kind !== 'wall_lamp' || p.kind !== 'wall_lamp' || Math.abs(o.x - x) > 1.6);
        const spots = Array.from({ length: 160 }, (_, n) => (n % 2 ? 1 : -1) * Math.ceil(n / 2) * 0.05).filter((n) => free(p.x + n) && apart(p.x + n));
        if (!spots.length) continue;
        // in the outer wall of the house a window wants the longest stretch: things hang close together there
        const left = (x) => { const all = [...taken, [x - half, x + half]].sort((a, b) => a[0] - b[0]); let [end, most] = [from, 0]; for (const [a, b] of [...all, [to, to]]) { most = Math.max(most, a - end); end = Math.max(end, b); } return Math.min(most, 2.9); };
        const step = at.z < 0.1 ? spots.reduce((a, b) => (left(p.x + b) - Math.abs(b) * 0.05 > left(p.x + a) - Math.abs(a) * 0.05 ? b : a)) : spots[0];
        const x = cm(p.x + step);
        taken.push([x - half, x + half]);
        out.set(p.id, { ...p, x });
    }
    return pieces.filter((p) => !FURNITURE[p.kind].wall || out.has(p.id)).map((p) => out.get(p.id) ?? p);
}

export function roomOf({ id, label, set: name, trade }, at, { mirrored = false, door = null, floor }) {
    const own = set(name);
    const habits = trades[trade ?? 'direction'];
    const [west, east] = mirrored ? ['e', 'w'] : ['w', 'e'];
    const list = [...own.pieces, ...(own.kind === 'open' && at.d >= own.d + 0.9 ? house.deep : [])];
    const pieces = hung(list.map((p) => {
        const kind = p.kind.startsWith('@') ? habits[p.kind.slice(1)] : p.kind;
        const side = mirrored ? -1 : 1;
        const x = p.c !== undefined ? at.w / 2 + p.c * side : p[west] !== undefined ? p[west] : at.w - p[east];
        const turn = (((p.turn ?? 0) * side) % 360 + 360) % 360;
        const piece = { id: `${id}.${p.key}`, kind, x: at.x + x, z: at.z + (FURNITURE[kind].wall ? 0.06 + FURNITURE[kind].d / 2 : p.n ?? at.d - p.s) };
        // what hangs or stands at the back goes along the wall until it is clear of the cut corner of the house
        const { w, d } = FURNITURE[kind];
        const [half, deep] = turn % 180 === 90 ? [d / 2, w / 2] : [w / 2, d / 2];
        for (const end of [-1, 1]) for (const back of [-1, 1]) {
            const [ex, ez] = [end < 0 ? piece.x - half : floor.width - piece.x - half, back < 0 ? piece.z - deep : floor.depth - piece.z - deep];
            const over = floor.cut + 0.05 - ex - ez;
            if (over > 0) piece.x -= end * over;
        }
        return { ...piece, x: cm(piece.x), z: cm(piece.z), ...(turn ? { turn } : {}) };
    }), at, floor);
    return {
        id, label, kind: own.kind, ...at, ...(own.cut ? { cut: own.cut } : {}), ...(trade ? { trade } : {}), walls: mirrored ? { ...own.walls, w: own.walls.e, e: own.walls.w } : own.walls,
        doors: door ? [door] : [], pieces, finish: own.finish ?? 'oak', tint: own.tint ?? habits.tint,
    };
}

/** The sets a page offers, in the order one furnishes a house. The others are these again with another kind. */
export const ROOM_SETS = Object.keys(sets).filter((name) => !sets[name].like);

/** A set as `addRoom` and `hold` of `arrange/` take it: told from its corner, its door in the wall that has one. */
export function asRoomSet(name, trade = null) {
    const own = set(name);
    const off = 5; // clear of the outline of a house, which sets take care of
    const at = { x: off, z: off, w: own.w, d: own.d };
    const side = own.door ?? (own.walls?.s && own.walls.s !== 'open' ? 's' : null);
    const door = side && own.walls?.[side] !== 'open' ? { side, at: cm(side === 's' ? own.w / 2 : own.d - 0.75), width: 1 } : null;
    const { id: _, label: __, ...room } = roomOf({ id: name, label: '', set: name, ...(trade ? { trade } : {}) }, at, { door, floor: { width: own.w + 2 * off, depth: own.d + 2 * off, cut: 0 } });

    return { ...room, x: 0, z: 0, key: name, pieces: room.pieces.map(({ id, ...piece }) => ({ ...piece, x: cm(piece.x - off), z: cm(piece.z - off), key: id.slice(name.length + 1) })) };
}
