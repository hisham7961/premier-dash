/**
 * What the walls of a floor are made of, as plain boxes: plaster with windows, slats, glass between slim posts, and the
 * glazing around what stands open to the outside. No graphics here, so it can be tested.
 *
 * A wall that hides something from the one who looks sinks to LOW. How far depends on the direction of the look alone,
 * so that it moves with the turning camera and never flickers. `standing` is the same sum as in the shader (surfaces.js).
 */
import { roomAt, WALL } from '../plan.js';

export const HIGH = WALL.solid.high;
export const LOW = 0.86; // just the sill of a window: a wall cut there is whole
const SILL = 0.86;
const HEAD = 2.22;
const LINTEL = 2.12;

const clamp = (n, a, b) => Math.min(b, Math.max(a, n));
const smooth = (a, b, n) => { const t = clamp((n - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };

/** The height a wall is drawn at. `wall`: [1 across x or 0 across z, floor behind it, floor before it]; `eye`: from what is looked at towards the camera, flat, of length 1. */
export function standing(wall, eye) {
    const across = wall[0] ? eye.x : eye.z;
    return HIGH + (LOW - HIGH) * smooth(0.08, 0.42, Math.max(across, 0) * wall[1] + Math.max(-across, 0) * wall[2]);
}

export const PAINT = { plaster: '#ece6db', skirting: '#f4f0e8', cut: '#5b6472', post: '#6a6056', pane: '#d6e4e6', frost: '#f4f7f6', joint: '#aeb4b4', lining: '#4a3b30' };
export const ACCENT = { navy: '#5d6d86', teal: '#6f9490', sand: '#d5c5a9', stone: '#bab5ac', walnut: '#a28269', green: '#8f9d86' };

/** Parts of a line that are not taken: `taken` as [from, to]. */
export function gaps(from, to, taken) {
    const free = [];
    let at = from;
    for (const [a, b] of taken.filter(([a, b]) => b > from && a < to).sort((p, q) => p[0] - q[0])) {
        if (a > at) free.push([at, a]);
        at = Math.max(at, b);
    }
    if (at < to) free.push([at, to]);
    return free;
}

/** Boxes of a wall in its own measure: along it, upright, and across it from its middle. */
function drawing(wall, boxes, sinks) {
    const alongX = wall.axis === 'x';
    const start = alongX ? wall.x1 : wall.z1;
    const middle = alongX ? wall.z1 : wall.x1;
    const across = alongX ? 'z' : 'x';
    const put = (from, to, foot, top, near, far, how = {}) => {
        const { minus, plus, ...rest } = how;
        const a = alongX ? { x: start + from, y: foot, z: middle + near } : { x: middle + near, y: foot, z: start + from };
        const b = alongX ? { x: start + to, y: top, z: middle + far } : { x: middle + far, y: top, z: start + to };
        const tones = { 'y+': PAINT.cut, ...(minus ? { [`${across}-`]: minus } : {}), ...(plus ? { [`${across}+`]: plus } : {}), ...rest.tones };
        boxes.push({ mat: 'wall', rough: 0.85, grain: 'y', ...rest, a, b, tones, wall: sinks });
    };
    put.axis = wall.axis;
    return put;
}

const lengthOf = (w) => (w.axis === 'x' ? w.x2 - w.x1 : w.z2 - w.z1);

/** The rooms on both sides of a wall, and whether there is any floor there. */
function sidesOf(floor, w) {
    const x = (w.x1 + w.x2) / 2;
    const z = (w.z1 + w.z2) / 2;
    const at = (d) => {
        const [px, pz] = w.axis === 'x' ? [x, z + d] : [x + d, z];
        const inside = px > 0 && pz > 0 && px < floor.width && pz < floor.depth;
        return { inside, room: inside ? roomAt(floor, px, pz) : null };
    };
    return { minus: at(-0.35), plus: at(0.35) };
}

/** The wall of a room that carries its colour: an outer one that is seen from the usual side, if there is one. */
export function accentSide(floor, room) {
    const lines = { n: ['x', room.z], w: ['z', room.x], e: ['z', room.x + room.w], s: ['x', room.z + room.d] };
    const solid = Object.keys(lines).filter((side) => {
        const [axis, at] = lines[side];
        return floor.walls.some((w) => w.kind === 'solid' && w.axis === axis && Math.abs((axis === 'x' ? w.z1 : w.x1) - at) < 0.02 && w.rooms.includes(room.id));
    });
    const outer = (side) => ({ n: room.z < 0.05, w: room.x < 0.05, e: room.x + room.w > floor.width - 0.05, s: room.z + room.d > floor.depth - 0.05 }[side]);
    return solid.find((s) => outer(s) && s !== 's') ?? solid[0] ?? null;
}

/** Where windows go in an outer wall: not behind what is taller than a sill, not in a corner. */
export function windowsOf(floor, w, inner) {
    const alongX = w.axis === 'x';
    const start = alongX ? w.x1 : w.z1;
    const line = alongX ? w.z1 : w.x1;
    const long = lengthOf(w);
    const taken = floor.pieces.filter((p) => p.h > SILL - 0.05).map((p) => {
        const square = Math.round(p.turn / 90) % 2 === 0;
        const [half, deep] = square === alongX ? [p.w / 2, p.d / 2] : [p.d / 2, p.w / 2];
        const across = Math.abs((alongX ? p.z : p.x) - line) - deep;
        const slim = p.w < 0.7; // a plant may stand before a window
        return across < 0.9 && !slim ? [(alongX ? p.x : p.z) - start - half - 0.12, (alongX ? p.x : p.z) - start + half + 0.12] : null;
    }).filter(Boolean);
    const out = [];
    for (const [a, b] of gaps(0.45, long - 0.45, taken)) {
        const n = Math.max(1, Math.round((b - a) / 2.9));
        const each = (b - a) / n;
        if (each < 1.1) continue;
        const wide = Math.min(2.4, each - (n > 1 ? 0.4 : 0));
        for (let k = 0; k < n; k++) out.push([a + each * (k + 0.5) - wide / 2, a + each * (k + 0.5) + wide / 2]);
    }
    return inner ? out : [];
}

/**
 * @param {object} floor a floor of `readPlan`
 * @returns {{boxes: import('./solid.js').Box[], windows: {axis: 'x'|'z', at: number, from: number, to: number, inward: 1|-1}[], doors: object[]}}
 */
export function wallBoxes(floor) {
    const boxes = [];
    const windows = [];
    const touches = (w, end) => {
        const [x, z] = end ? [w.x2, w.z2] : [w.x1, w.z1];
        return floor.walls.some((o) => o.axis !== w.axis && o.kind !== 'glass' && x >= o.x1 - 0.02 && x <= o.x2 + 0.02 && z >= o.z1 - 0.02 && z <= o.z2 + 0.02);
    };
    const accents = new Map(floor.rooms.map((r) => [r.id, accentSide(floor, r)]));
    /** How a side of a wall looks: the colour of its room, or slats. */
    const face = (w, side, sign) => {
        const r = side.room;
        if (!r) return { tone: PAINT.plaster };
        const mine = w.axis === 'x' ? (sign > 0 ? 'n' : 's') : (sign > 0 ? 'w' : 'e');
        if (accents.get(r.id) !== mine) return { tone: PAINT.plaster };
        if (r.kind === 'executive' || r.kind === 'board') return { tone: PAINT.lining, slats: 'wall_walnut' };
        if (r.kind === 'reception') return { tone: PAINT.lining, slats: 'wall_oak' };
        return { tone: ACCENT[r.tint] ?? PAINT.plaster };
    };

    for (const w of floor.walls) {
        const { minus, plus } = sidesOf(floor, w);
        const sinks = [w.axis === 'z' ? 1 : 0, +minus.inside, +plus.inside];
        const long = lengthOf(w);
        const t = w.thick / 2;
        if (w.kind === 'glass') { glassWall(drawing(w, boxes, minus.inside !== plus.inside ? sinks : [0, 0, 0]), long, w.high, 1.5); continue; }
        const put = drawing(w, boxes, sinks);
        const [from, to] = [touches(w, 0) ? -t : 0, long + (touches(w, 1) ? t : 0)];
        if (w.kind === 'half') {
            put(from, to, 0, w.high - 0.03, -t, t, { tone: PAINT.plaster, low: 0.75 });
            put(from - 0.01, to + 0.01, w.high - 0.03, w.high, -t - 0.02, t + 0.02, { mat: 'wall_oak', tone: '#ffffff', tones: { 'y+': '#ffffff' }, rough: 0.5, unit: 1.83, grain: w.axis });
            continue;
        }
        const looks = [face(w, minus, -1), face(w, plus, 1)];
        const how = { minus: looks[0].tone, plus: looks[1].tone, tone: PAINT.plaster, low: 0.72 };
        const outer = minus.inside !== plus.inside;
        const holes = windowsOf(floor, w, outer);
        const inward = plus.inside ? 1 : -1;
        for (const [a, b] of gaps(from, to, holes)) put(a, b, 0, HIGH, -t, t, how);
        for (const [a, b] of holes) {
            put(a, b, 0, SILL, -t, t, { ...how, tones: { 'y+': PAINT.cut } });
            put(a, b, HEAD, HIGH, -t, t, how);
            const frame = { tone: PAINT.post, metal: 0.4, rough: 0.5, tones: { 'y+': PAINT.post } };
            const count = Math.max(1, Math.round((b - a) / 1.1));
            for (let k = 0; k <= count; k++) { const x = a + ((b - a) * k) / count; put(Math.max(a, x - 0.02), Math.min(b, x + 0.02), SILL + 0.001, HEAD, -0.03, 0.03, frame); }
            put(a, b, SILL + 0.001, SILL + 0.035, -0.03, 0.03, frame);
            put(a, b, HEAD - 0.035, HEAD, -0.03, 0.03, frame);
            put(a, b, SILL + 0.035, HEAD - 0.035, 0, 0, { ...pane(w.axis), shade: 0.16 });
            put(a - 0.03, b + 0.03, SILL, SILL + 0.028, ...(inward > 0 ? [t, t + 0.07] : [-t - 0.07, -t]), { tone: PAINT.skirting, tones: { 'y+': PAINT.skirting }, rough: 0.5 });
            windows.push({ axis: w.axis, at: w.axis === 'x' ? w.z1 : w.x1, from: (w.axis === 'x' ? w.x1 : w.z1) + a, to: (w.axis === 'x' ? w.x1 : w.z1) + b, inward });
        }
        for (const [k, side] of [minus, plus].entries()) {
            if (!side.inside) continue;
            const sign = k ? 1 : -1;
            const cover = (d1, d2) => (sign > 0 ? [t + d1, t + d2] : [-t - d2, -t - d1]);
            put(0, long, 0, 0.09, ...cover(0, 0.014), { tone: looks[k].slats ? PAINT.post : PAINT.skirting, tones: { 'y+': looks[k].slats ? PAINT.post : PAINT.skirting }, low: 0.8 });
            if (!looks[k].slats) continue;
            const n = Math.floor((long - 0.08) / 0.085);
            for (let s = 0; s < n; s++) {
                const x = 0.04 + ((long - 0.08) * (s + 0.5)) / n;
                const before = holes.some(([p, q]) => x > p - 0.04 && x < q + 0.04);
                for (const [foot, top] of before ? [[0.09, SILL], [HEAD, HIGH - 0.02]] : [[0.09, HIGH - 0.02]]) {
                    put(x - 0.026, x + 0.026, foot, top, ...cover(0, 0.03), { mat: looks[k].slats, tone: '#ffffff', tones: { 'y+': PAINT.cut }, rough: 0.5, unit: 1.8, shade: 0.97 });
                }
            }
        }
    }
    const doors = floor.doors.map((door) => {
        const beside = floor.walls.filter((w) => w.axis === door.axis && Math.abs((door.axis === 'x' ? w.z1 - door.z : w.x1 - door.x)) < 0.02
            && [w.axis === 'x' ? w.x1 : w.z1, w.axis === 'x' ? w.x2 : w.z2].some((end) => Math.abs(Math.abs(end - (door.axis === 'x' ? door.x : door.z)) - door.width / 2) < 0.03));
        const kind = beside.some((w) => w.kind === 'solid') ? 'solid' : beside.some((w) => w.kind === 'glass') ? 'glass' : 'none';
        const half = door.width / 2;
        const line = door.axis === 'x' ? { axis: 'x', x1: door.x - half, x2: door.x + half, z1: door.z, z2: door.z } : { axis: 'z', z1: door.z - half, z2: door.z + half, x1: door.x, x2: door.x };
        const { minus, plus } = sidesOf(floor, line);
        const sinks = kind === 'glass' ? [0, 0, 0] : [door.axis === 'z' ? 1 : 0, +minus.inside, +plus.inside];
        if (kind === 'solid') {
            const put = drawing(line, boxes, sinks);
            const wood = { mat: 'wall_walnut', tone: '#ffffff', tones: { 'y+': PAINT.cut }, rough: 0.5, unit: 1.8 };
            put(0, door.width, LINTEL, HIGH, -0.06, 0.06, { tone: PAINT.plaster });
            put(0, 0.035, 0, LINTEL, -0.075, 0.075, wood);
            put(door.width - 0.035, door.width, 0, LINTEL, -0.075, 0.075, wood);
            put(0.035, door.width - 0.035, LINTEL - 0.035, LINTEL, -0.075, 0.075, wood);
        } else if (kind === 'glass') {
            const put = drawing(line, boxes, sinks);
            put(0, door.width, LINTEL + 0.05, WALL.glass.high - 0.05, 0, 0, { ...pane(door.axis), shade: 0.1 });
            for (const y of [LINTEL, WALL.glass.high - 0.05]) put(0, door.width, y, y + 0.05, -0.025, 0.025, post);
        }
        return { ...door, kind, sinks, leaf: door.leaf && kind !== 'none', high: LINTEL - (kind === 'solid' ? 0.04 : 0.005) };
    });
    for (const line of openEdges(floor)) glassWall(drawing(line, boxes, line.sinks), lengthOf(line), HIGH, 1.6);
    return { boxes, windows, doors };
}

const post = { tone: PAINT.post, metal: 0.45, rough: 0.45, tones: { 'y+': PAINT.post } };
/** One sheet, seen from both sides; its shade is how much it veils. */
const pane = (axis) => ({ mat: 'pane', tone: PAINT.pane, rough: 0.06, bare: ['y+', 'y-', ...(axis === 'x' ? ['x+', 'x-', 'z-'] : ['z+', 'z-', 'x-'])] });

function glassWall(put, long, high, each) {
    const axis = put.axis;
    const n = Math.max(1, Math.round(long / each));
    put(0, long, 0, 0.07, -0.025, 0.025, { ...post, low: 0.7 });
    put(0, long, high - 0.04, high, -0.022, 0.022, post);
    // posts at the ends alone; between the sheets nothing but the joint
    for (let k = 0; k <= n; k++) {
        const half = k % n ? 0.005 : 0.016;
        const x = Math.min(long - half, Math.max(half, (long * k) / n));
        put(x - half, x + half, 0.07, high - 0.04, k % n ? -0.006 : -0.02, k % n ? 0.006 : 0.02, k % n ? { ...post, tone: PAINT.joint, metal: 0, tones: { 'y+': PAINT.joint } } : post);
    }
    put(0, long, 0.07, high - 0.05, 0, 0, { ...pane(axis), shade: 0.1 });
    put(0, long, 0.92, 1.16, 0.002, 0.002, { ...pane(axis), tone: PAINT.frost, shade: 0.3, rough: 0.6 });
}

/** The edge of the floor where no wall stands and nobody comes in: glazed. */
export function openEdges(floor) {
    const out = [];
    for (const [axis, at, long, sinks] of [['x', 0, floor.width, [0, 0, 1]], ['x', floor.depth, floor.width, [0, 1, 0]], ['z', 0, floor.depth, [1, 0, 1]], ['z', floor.width, floor.depth, [1, 1, 0]]]) {
        const taken = floor.walls.filter((w) => w.axis === axis && Math.abs((axis === 'x' ? w.z1 : w.x1) - at) < 0.05).map((w) => (axis === 'x' ? [w.x1, w.x2] : [w.z1, w.z2]));
        for (const p of floor.pieces) {
            const near = Math.abs((axis === 'x' ? p.z : p.x) - at);
            if (p.kind === 'entrance' && near < 0.6) taken.push([(axis === 'x' ? p.x : p.z) - p.w / 2, (axis === 'x' ? p.x : p.z) + p.w / 2]);
            if (p.kind === 'lift' && near < 1.2) taken.push([(axis === 'x' ? p.x : p.z) - p.w / 2, (axis === 'x' ? p.x : p.z) + p.w / 2]);
        }
        for (const [from, to] of gaps(0, long, taken)) {
            if (to - from < 0.3) continue;
            out.push({ axis, sinks, ...(axis === 'x' ? { x1: from, x2: to, z1: at, z2: at } : { z1: from, z2: to, x1: at, x2: at }) });
        }
    }
    return out;
}
