/**
 * The places of an office as a body takes them: from which side one comes to a chair, how far it is rolled back, where one
 * stands before sitting down, where one waits, where somebody without a chair stands. Worked out once for a layout.
 */
import { BODY, FURNITURE, turned } from '../plan.js';

export const STEP = 0.45; // from the middle of a chair to where one stands who sits down on it without a step (`sit_down` of the cast)
const SITS = new Set(['work', 'meet', 'visit', 'rest']);
const SOFT = new Set(['rest']);

const add = (p, x, z, turn) => { const d = turned(x, z, turn); return { x: p.x + d.x, z: p.z + d.z }; };

export const isChair = (seat) => SITS.has(seat.kind);

/**
 * The ways into a chair. Each: `x, z` where the way over the floor ends, `then` the last steps, `chair` where the chair
 * stands while one sits down (null: it does not move), `stand` where one stands before it, `turn` how one faces there.
 */
export function entriesOf(seat, piece, ground, seats) {
    const kind = FURNITURE[piece.kind];
    const others = seats.filter((s) => s.id !== seat.id && s.floor === seat.floor && isChair(s) && Math.hypot(s.x - seat.x, s.z - seat.z) < 2);
    const crowded = (p) => others.reduce((sum, o) => sum + Math.max(0, 0.8 - Math.hypot(o.x - p.x, o.z - p.z)) * 5, 0);
    const found = [];
    if (SOFT.has(seat.kind)) {
        const own = kind.seats.find((s) => `${piece.id}:${s.key}` === seat.id);
        const stand = add(seat, 0, kind.d / 2 - (own?.z ?? 0) + 0.27, seat.turn);
        const free = ground.clearance(stand.x, stand.z) > BODY - 0.03;
        for (const [n, a] of seat.approach.entries()) {
            const at = free ? stand : a;
            found.push({ x: a.x, z: a.z, extra: n * 0.15 + crowded(a), then: free ? [stand] : [], chair: null, stand: at, turn: seat.turn });
        }
        return found;
    }
    for (const [n, a] of seat.approach.entries()) {
        const here = turned(a.x - seat.x, a.z - seat.z, -seat.turn);
        for (const side of Math.abs(here.x) < 0.2 ? [1, -1] : [Math.sign(here.x)]) {
            const back = [0.4, 0.3, 0.2].find((b) => { const c = add(seat, 0, -b, seat.turn); return ground.clearance(c.x, c.z) > 0.27 && !others.some((o) => Math.hypot(o.x - c.x, o.z - c.z) < 0.62); }) ?? 0.08;
            const open = back >= 0.3 ? 28 : back >= 0.2 ? 60 : 78; // where there is no room behind, the chair turns to the side instead
            const chair = { ...add(seat, 0, -back, seat.turn), turn: seat.turn + side * open };
            const stand = add(chair, 0, STEP, chair.turn);
            if (ground.clearance(stand.x, stand.z) < 0.225) continue;
            let at = a;
            if (here.z < -0.4 && Math.abs(here.x) < 0.45) { // from behind: around the chair, not over it
                const beside = add(seat, side * 0.62, -0.42, seat.turn);
                if (ground.clearance(beside.x, beside.z) < BODY || !ground.straight(a.x, a.z, beside.x, beside.z)) continue;
                at = beside;
            }
            found.push({ x: at.x, z: at.z, extra: n * 0.12 + crowded(at) + crowded(stand), then: [stand], chair, stand, turn: chair.turn, side });
        }
    }
    if (!found.length) for (const a of seat.approach) found.push({ x: a.x, z: a.z, extra: 0, then: [], chair: null, stand: { x: a.x, z: a.z }, turn: seat.turn });
    return found;
}

/** Where somebody stands whose work is held: beside the chair, half turned to the desk. */
export function besideOf(seat, ground, seats) {
    const near = seats.filter((s) => s.id !== seat.id && s.floor === seat.floor && Math.hypot(s.x - seat.x, s.z - seat.z) < 3);
    let best = null;
    for (const [side, back] of [[0.72, -0.1], [-0.72, -0.1], [0.72, -0.4], [-0.72, -0.4], [0, -0.95], [0.62, -0.05], [-0.62, -0.05], [0, -0.7]]) {
        const at = add(seat, side, back, seat.turn);
        const clear = ground.clearance(at.x, at.z);
        if (clear < BODY || near.some((s) => s.beside && Math.hypot(s.beside.x - at.x, s.beside.z - at.z) < 0.6)) continue; // between two desks close together only one has room to stand
        const near2 = Math.min(1.2, ...near.flatMap((s) => [Math.hypot(s.x - at.x, s.z - at.z)]));
        const good = near2 + Math.min(clear, 0.5) - (side ? 0 : 0.3);
        if (!best || good > best.good + 0.01) best = { ...at, good, turn: seat.turn - Math.sign(side) * 38 };
    }
    const at = best ?? { ...(seat.approach[0] ?? seat), turn: seat.turn };
    return { x: at.x, z: at.z, turn: at.turn };
}

/** Where one stands who brings something to somebody: at his side, in reach, turned to him. Null where there is no room. */
export function spotBy(to, ground, others, from) {
    let best = null;
    const sits = to.kind === 'sit';
    for (const [side, front] of sits ? [[0.8, 0.05], [-0.8, 0.05], [0.8, -0.3], [-0.8, -0.3], [0.62, -0.7], [-0.62, -0.7], [0, -0.95]] : [[0.5, 0.85], [-0.5, 0.85], [0, 1], [0.95, 0.2], [-0.95, 0.2], [0.8, -0.6], [-0.8, -0.6]]) {
        const at = add(to, side, front, to.turn);
        const clear = ground.clearance(at.x, at.z);
        if (clear < BODY || others.some((o) => Math.hypot(o.x - at.x, o.z - at.z) < 0.6)) continue;
        const good = Math.min(clear, 0.45) + (front < -0.5 ? -0.25 : 0) - (from.floor === to.floor ? 0.12 * Math.hypot(from.x - at.x, from.z - at.z) : 0);
        if (!best || good > best.good + 0.01) best = { ...at, good, turn: (Math.atan2(to.x - at.x, to.z - at.z) * 180) / Math.PI + (sits ? Math.sign(side) * 16 : -Math.sign(side) * 20) }; // half turned, as one stands with somebody
    }
    return best && { x: best.x, z: best.z, turn: best.turn };
}

/** Free spots of a room for whoever has no place of his own there, away from chairs, doors and ways in. */
export function spotsOf(room, floor, ground, seats) {
    const found = [];
    const own = seats.filter((s) => s.floor === floor.id);
    const quiet = (x, z, far) => !floor.doors.some((d) => Math.hypot(d.x - x, d.z - z) < 1.1) && !own.some((s) => Math.hypot(s.x - x, s.z - z) < far || s.approach.some((a) => Math.hypot(a.x - x, a.z - z) < 0.6));
    for (const [need, far] of [[0.4, 1], [0.32, 0.8], [BODY, 0.55]]) {
        for (let z = room.z + 0.45; z <= room.z + room.d - 0.4; z += 0.3) for (let x = room.x + 0.45; x <= room.x + room.w - 0.4; x += 0.3) {
            if (ground.clearance(x, z) < need || !quiet(x, z, far)) continue;
            if (!found.some((f) => Math.hypot(f.x - x, f.z - z) < 0.85)) found.push({ x, z, turn: (Math.atan2(room.centre.x - x, room.centre.z - z) * 180) / Math.PI });
        }
        if (found.length >= 6) break;
    }
    if (!found.length) { const n = ground.nearest(room.centre.x, room.centre.z, 4); if (n >= 0) found.push({ x: ground.x(n), z: ground.z(n), turn: 0 }); }
    return found;
}

/** The parts of a lift: its cabin with four places, the way out, and where one waits. */
export function liftOf(way, world, ground) {
    const seat = world.seats.get(way.seat);
    const turn = seat.turn;
    const dir = turned(0, 1, turn);
    const front = seat.approach[0] ?? add(seat, 0, 1.3, turn);
    const slots = [[-0.42, -0.4], [0.42, -0.4], [-0.42, 0.28], [0.42, 0.28]].map(([x, z]) => add(seat, x, z, turn));
    const others = [...world.seats.values()].filter((s) => s.floor === way.floor && s.kind !== 'lift');
    const waits = ground.waits(front, dir, { from: 0.75, to: 4.5, aside: 0.72, behind: -0.5, avoid: others.flatMap((s) => [{ x: s.x, z: s.z, r: 0.8 }, ...s.approach.map((a) => ({ ...a, r: 0.45 }))]) });
    return { floor: way.floor, seat, dir, turn, front: { x: front.x, z: front.z }, slots, waits, open: 0, state: 'shut', since: 0, inside: [null, null, null, null], queue: [], coming: [], moving: null };
}

/** The entrance: a point outside its frame, where who comes in begins to be seen, and the spot inside. */
export function entranceOf(way, world) {
    const seat = world.seats.get(way.seat);
    const piece = world.pieces.get(seat.piece);
    const inside = { x: seat.x, z: seat.z };
    return { floor: way.floor, seat, piece: piece.id, inside, outside: add(seat, 0, -0.75, seat.turn), turn: seat.turn, queue: [] };
}
