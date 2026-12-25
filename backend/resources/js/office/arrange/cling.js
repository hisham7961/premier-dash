/**
 * Where a piece goes when a hand moves it: in steps of ten centimetres, and exactly to a wall, beside a neighbour, in line with
 * one or in the middle of the room when it is as near as a hand is wide. What hangs keeps to the walls and turns with them; what has a back turns it
 * to the wall it comes to. Plain numbers, so it is tested without graphics.
 */
import { FURNITURE, footprint, wallOf } from '../plan.js';
import { grid, quarter } from './change.js';

const NEAR = 0.13; // so near it clings
const BEHIND = 0.03; // between a back and the middle of its wall
const HANGS = 0.06; // from the middle of a wall to its face
const TURNS_AT = 0.45; // so near to a wall what has a back turns it there
const REACH = 3.2; // neighbours further away have nothing to say
/** What stands with its back to a wall. */
export const BACKED = new Set(['bookshelf', 'law_shelf', 'binder_shelf', 'product_shelf', 'ledger_shelf', 'cabinet', 'credenza', 'coffee_bar', 'printer', 'review_wall', 'display', 'sofa']);
export const INWARD = { n: 0, w: 90, s: 180, e: 270 }; // how something is turned whose back is at this side

const cm = (n) => Math.round(n * 100) / 100;
const square = (turn) => quarter(turn) % 90 === 0;

/** The walls of a room one can put something at: `{side, axis, line, from, to}`; of an open side there is none. */
export function wallsFor(room) {
    return ['n', 'w', 's', 'e'].filter((side) => wallOf(room, side) !== 'open').map((side) => {
        const along = side === 'n' || side === 's';
        return { side, axis: along ? 'x' : 'z', line: { n: room.z, s: room.z + room.d, w: room.x, e: room.x + room.w }[side], from: along ? room.x : room.z, to: along ? room.x + room.w : room.z + room.d };
    });
}

/**
 * @param {object} floor  of `readPlan`
 * @param {{kind: string, x: number, z: number, turn?: number}} piece  where the hand has it
 * @param {{snap?: boolean, mayTurn?: boolean, except?: Set<string>, pass?: boolean}} how   `snap: false`: only the steps; `mayTurn`: nobody has turned it by hand; `except`: what is moved with it
 * @returns {{x: number, z: number, turn: number, guides: {x1: number, z1: number, x2: number, z2: number}[], wall: string|null}} `guides`: the lines it clings to, to be drawn
 */
export function cling(floor, piece, { snap = true, mayTurn = true, except = new Set() } = {}) {
    const kind = FURNITURE[piece.kind];
    let turn = quarter(piece.turn ?? 0);
    const room = nearestRoom(floor, piece.x, piece.z);
    if (kind.wall) return onWall(floor, room, piece, kind, turn, snap, except);
    if (piece.kind === 'entrance') { // only along the front of the house
        const x = Math.min(floor.width - kind.w / 2 - 1.2, Math.max(kind.w / 2 + 1.2, grid(piece.x)));
        const middle = cm(floor.width / 2);
        const at = snap && Math.abs(x - middle) < NEAR ? middle : x;
        return { x: at, z: cm(floor.depth - 0.1), turn: 180, guides: at === middle ? [{ x1: middle, z1: 0, x2: middle, z2: floor.depth }] : [], wall: 's' };
    }
    let wall = null;
    let held = null; // the wall it stands at with its back
    if (room && snap) {
        const reach = (w) => Math.abs((w.axis === 'x' ? piece.z : piece.x) - w.line);
        const beside = wallsFor(room).filter((w) => { const p = w.axis === 'x' ? piece.x : piece.z; return p > w.from - 0.2 && p < w.to + 0.2; });
        const at = beside.length ? beside.reduce((a, b) => (reach(b) < reach(a) ? b : a)) : null;
        if (at && mayTurn && BACKED.has(piece.kind) && reach(at) < kind.d / 2 + TURNS_AT) { turn = INWARD[at.side]; held = at; }
        const deep = turn % 180 === 0 === (at?.axis === 'x') ? kind.d / 2 : kind.w / 2;
        if (at && square(turn) && reach(at) < deep + BEHIND + NEAR) wall = at.side;
    }
    const plain = { x: grid(piece.x), z: grid(piece.z), turn, guides: [], wall };
    if (!snap || !square(turn) || kind.way) return plain;

    const own = footprint({ x: 0, z: 0, turn }, kind);
    const around = floor.pieces.filter((p) => p.id !== piece.id && !except.has(p.id) && p.room === (room?.id ?? null) && !FURNITURE[p.kind].wall && square(p.turn) && Math.hypot(p.x - piece.x, p.z - piece.z) < REACH + (p.w + kind.w) / 2).map((p) => ({ ...footprint(p, FURNITURE[p.kind]), solid: FURNITURE[p.kind].solid }));
    const [x, xLine] = along(piece.x, own.x1, own.x2, room, around, 'x', piece.z + own.z1, piece.z + own.z2, kind.solid);
    const [z, zLine] = along(piece.z, own.z1, own.z2, room, around, 'z', x + own.x1, x + own.x2, kind.solid);
    if (held) { // all the way: nobody wants a hand of dust behind a shelf
        const inward = held.side === 'n' || held.side === 'w' ? 1 : -1;
        const to = cm(held.line + inward * (kind.d / 2 + BEHIND));
        return held.axis === 'x' ? { x, z: to, turn, wall: held.side, guides: xLine ? [{ x1: xLine.at, x2: xLine.at, z1: Math.min(xLine.from, to), z2: Math.max(xLine.to, to) }] : [] } : { x: to, z, turn, wall: held.side, guides: zLine ? [{ z1: zLine.at, z2: zLine.at, x1: Math.min(zLine.from, to), x2: Math.max(zLine.to, to) }] : [] };
    }
    const guides = [];
    if (xLine) guides.push({ x1: xLine.at, x2: xLine.at, z1: Math.min(xLine.from, z + own.z1), z2: Math.max(xLine.to, z + own.z2) });
    if (zLine) guides.push({ z1: zLine.at, z2: zLine.at, x1: Math.min(zLine.from, x + own.x1), x2: Math.max(zLine.to, x + own.x2) });
    return { x, z, turn, guides, wall };
}

/** One of the two directions: the nearest of all it could cling to, else the grid. `lo`, `hi`: its edges from its middle. */
function along(at, lo, hi, room, around, axis, from, to, solid) {
    const found = [];
    const say = (edge, line, weight, span) => { const off = line - edge - at; if (Math.abs(off) < NEAR) found.push({ to: at + off, far: Math.abs(off) + weight, line: span && { at: line, from: span[0], to: span[1] } }); };
    if (room) {
        const [a, b] = axis === 'x' ? [room.x, room.x + room.w] : [room.z, room.z + room.d];
        const sides = axis === 'x' ? ['w', 'e'] : ['n', 's'];
        if (wallOf(room, sides[0]) !== 'open') say(lo, a + BEHIND, -0.05);
        if (wallOf(room, sides[1]) !== 'open') say(hi, b - BEHIND, -0.05);
        const span = axis === 'x' ? [room.z, room.z + room.d] : [room.x, room.x + room.w];
        say(0, (a + b) / 2, 0.02, span);
    }
    const [near, far] = axis === 'x' ? ['x1', 'x2'] : ['z1', 'z2'];
    const [c1, c2] = axis === 'x' ? ['z1', 'z2'] : ['x1', 'x2'];
    for (const o of around) {
        const beside = Math.min(o[c2], to) - Math.max(o[c1], from) > -0.02; // side by side: edge at edge
        const span = [o[c1], o[c2]];
        if (beside && solid && o.solid) { say(lo, o[far], 0); say(hi, o[near], 0); }
        say(lo, o[near], 0.01, span);
        say(hi, o[far], 0.01, span);
        say(0, (o[near] + o[far]) / 2, 0.005, span);
    }
    if (!found.length) return [grid(at), null];
    const best = found.reduce((a, b) => (b.far < a.far - 1e-9 ? b : a));
    return [cm(best.to), best.line ?? null];
}

/** Hung: at the face of the nearest wall, turned into the room, beside or in line with what hangs there and in the middle of the wall. */
function onWall(floor, room, piece, kind, turn, snap, except) {
    const walls = room ? wallsFor(room) : [];
    const off = (w) => { const [across, p] = w.axis === 'x' ? [piece.z, piece.x] : [piece.x, piece.z]; return Math.abs(across - w.line) + Math.max(0, w.from - p, p - w.to); };
    const hard = walls.filter((w) => wallOf(room, w.side) === 'solid');
    const on = (hard.length ? hard : walls).reduce((a, b) => (!a || off(b) < off(a) ? b : a), null);
    if (!on) return { x: grid(piece.x), z: grid(piece.z), turn, guides: [], wall: null };
    const half = kind.w / 2;
    const p = on.axis === 'x' ? piece.x : piece.z;
    const others = floor.pieces.filter((o) => o.id !== piece.id && !except.has(o.id) && o.room === room.id && FURNITURE[o.kind].wall && quarter(o.turn) === INWARD[on.side]).map((o) => ({ at: on.axis === 'x' ? o.x : o.z, half: o.w / 2 }));
    const stands = floor.pieces.filter((o) => o.id !== piece.id && !except.has(o.id) && o.room === room.id && FURNITURE[o.kind].solid && Math.abs((on.axis === 'x' ? o.z : o.x) - on.line) < 0.9).map((o) => ({ at: on.axis === 'x' ? o.x : o.z }));
    const spots = snap ? [
        { to: (on.from + on.to) / 2, line: (on.from + on.to) / 2 }, ...stands.map((o) => ({ to: o.at, line: o.at })),
        ...others.flatMap((o) => [{ to: o.at + o.half + half + 0.12 }, { to: o.at - o.half - half - 0.12 }]), // a hand between two
    ].filter((s) => Math.abs(s.to - p) < NEAR) : [];
    const best = spots.reduce((a, b) => (!a || Math.abs(b.to - p) < Math.abs(a.to - p) ? b : a), null);
    const at = Math.min(on.to - half - 0.06, Math.max(on.from + half + 0.06, best ? best.to : grid(p)));
    const inward = on.side === 'n' || on.side === 'w' ? 1 : -1;
    const across = on.line + inward * (HANGS + kind.d / 2);
    const guide = best?.line !== undefined && Math.abs(best.line - at) < 0.001 ? [on.axis === 'x' ? { x1: at, x2: at, z1: on.line, z2: on.line + inward * 1.2 } : { z1: at, z2: at, x1: on.line, x2: on.line + inward * 1.2 }] : [];
    return { x: cm(on.axis === 'x' ? at : across), z: cm(on.axis === 'x' ? across : at), turn: INWARD[on.side], guides: guide, wall: on.side };
}

/** The room a point is in, or of a point a little outside the one beside it. */
function nearestRoom(floor, x, z) {
    let best = null;
    for (const r of floor.rooms) {
        const far = Math.max(r.x - x, x - r.x - r.w, 0) + Math.max(r.z - z, z - r.z - r.d, 0);
        if (far < 0.35 && (!best || far < best.far)) best = { r, far };
    }
    return best?.r ?? null;
}

/** A line in steps of ten centimetres, or where another wall already runs. `lines`: what it may cling to. */
export function clingLine(at, lines, snap = true) {
    if (snap) { const best = lines.reduce((a, b) => (Math.abs(b - at) < Math.abs(a - at) ? b : a), Infinity); if (Math.abs(best - at) < NEAR) return cm(best); }
    return grid(at);
}
