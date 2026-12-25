/**
 * What the walls of a floor are made of, as plain boxes: plaster, panels of walnut and slabs of stone under a cap of
 * light stone, tall windows, glass between slim dark posts, and the glazing around the outside between its piers. No
 * graphics here, so it can be tested.
 *
 * The house is cut open towards the one who looks. A wall that hides something sinks: an outer one to the sill, one
 * between two rooms to the height of a shelf, glass to a parapet. How far depends on the direction of the look alone, so
 * that it moves with the turning camera and never flickers; the outer walls at the side go down in a slope besides, as
 * if the cut ran through them. `standing` is the same sum as in the shader (surfaces.js).
 */
import { piersOf, PIER, roomAt, WALL, within } from '../plan.js';

export const HIGH = WALL.solid.high;
export const LOW = 0.86; // an outer wall
export const SHELF = 2.06; // a wall between two rooms: what stands and hangs before it stays whole
export const PARAPET = 1.04; // glass
export const ARRANGED = 0.36; // all of them, while somebody arranges the floor: one sees over every wall
const CAP = 0.075;
const SILL = 0.34;
const HEAD = 2.3;
const LINTEL = 2.12;

const clamp = (n, a, b) => Math.min(b, Math.max(a, n));
export const smooth = (a, b, n) => { const t = clamp((n - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
export const TURNS = [0.3, 0.78]; // from where a wall begins to hide, to where it is all the way down
export const SLOPE = [0.02, 0.82]; // along the depth of the house, as it is seen

/**
 * The height a wall is drawn at. `wall`: [x of the way it looks, floor behind it, floor before it, z of that way, how low it goes];
 * the last two may be left out for a wall along x or z. `eye`: from what is looked at towards the camera, flat, of length 1.
 * `place`: where on the floor, {x, z} from its middle by half its width and depth, for the slope of the outer walls.
 */
export function standing(wall, eye, place = null) {
    const [nx, behind, before, nz = 1 - nx, low = LOW] = wall;
    const across = nx * eye.x + nz * eye.z;
    let part = smooth(...TURNS, Math.max(across, 0) * behind + Math.max(-across, 0) * before);
    if (place && !(behind && before) && (behind || before)) {
        const reach = Math.abs(eye.x) * place.w + Math.abs(eye.z) * place.d;
        part = Math.max(part, smooth(...SLOPE, (place.x * eye.x + place.z * eye.z) / reach));
    }
    return HIGH + (low - HIGH) * part;
}

export const PAINT = {
    plaster: '#c5bab1', skirting: '#5a4232', cap: '#ebe5df', cut: '#ebe5df', post: '#3a3532', rail: '#e6ddd2', pane: '#dbe6e8', stone: '#ccc8c8', facade: '#d6d0cc', lining: '#3a2b22', brass: '#b28a50',
};
export const ACCENT = { navy: '#2b3547', teal: '#465b59', sand: '#b9a48e', stone: '#a89989', walnut: '#8a6c55', green: '#6d7860' };
const FACED = { walnut: 'panels', stone: 'slabs' }; // what the wall of a room is made of, by its tint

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
    if (wall.axis === 'd') {
        const place = { x: wall.x1, z: wall.z1, turn: Math.atan2(wall.z1 - wall.z2, wall.x2 - wall.x1) };
        const straight = { axis: 'x', x1: 0, z1: 0, x2: lengthOf(wall), z2: 0 };
        const own = [];
        const put = drawing(straight, own, sinks);
        return Object.assign((...what) => { put(...what); boxes.push({ ...own.pop(), place }); }, { axis: 'x' });
    }
    const alongX = wall.axis === 'x';
    const start = alongX ? wall.x1 : wall.z1;
    const middle = alongX ? wall.z1 : wall.x1;
    const across = alongX ? 'z' : 'x';
    const put = (from, to, foot, top, near, far, how = {}) => {
        const { minus, plus, ...rest } = how;
        const a = alongX ? { x: start + from, y: foot, z: middle + near } : { x: middle + near, y: foot, z: start + from };
        const b = alongX ? { x: start + to, y: top, z: middle + far } : { x: middle + far, y: top, z: start + to };
        const tones = { ...(minus ? { [`${across}-`]: minus } : {}), ...(plus ? { [`${across}+`]: plus } : {}), ...rest.tones };
        boxes.push({ mat: 'wall', rough: 0.85, grain: 'y', ...rest, a, b, tones, wall: sinks });
    };
    put.axis = wall.axis;
    return put;
}

const lengthOf = (w) => Math.hypot(w.x2 - w.x1, w.z2 - w.z1);

/** The rooms on both sides of a wall, and whether there is any floor there. */
function sidesOf(floor, w) {
    const x = (w.x1 + w.x2) / 2;
    const z = (w.z1 + w.z2) / 2;
    const at = (d) => {
        const [px, pz] = w.axis === 'x' ? [x, z + d] : [x + d, z];
        const inside = within(floor.outline, px, pz);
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
        const slim = p.kind === 'plant_tall' || p.kind === 'plant_low' || p.kind === 'curtain'; // these may stand before a window
        return across < 0.9 && !slim ? [(alongX ? p.x : p.z) - start - half - 0.12, (alongX ? p.x : p.z) - start + half + 0.12] : null;
    }).filter(Boolean);
    const out = [];
    for (const [a, b] of gaps(0.3, long - 0.3, taken)) {
        const n = Math.max(1, Math.round((b - a) / 2.9));
        const each = (b - a) / n;
        if (each < 0.95) continue;
        const wide = Math.min(2.4, each - (each > 1.7 ? 0.5 : 0.1)); // beside it hangs the linen
        for (let k = 0; k < n; k++) out.push([a + each * (k + 0.5) - wide / 2, a + each * (k + 0.5) + wide / 2]);
    }
    return inner ? out : [];
}

const DARK = { tone: PAINT.post, metal: 0.55, rough: 0.38 };
const STONE = { mat: 'wall_stone', tone: PAINT.stone, rough: 0.45, unit: 4 };
const FACADE = { ...STONE, tone: PAINT.facade };
const LID = { mat: 'wall', tone: PAINT.cap, rough: 0.5 };
/** One sheet, seen from both sides; its shade is how much it veils. */
const pane = (axis, tone = PAINT.pane) => ({ mat: 'pane', tone, rough: 0.05, bare: ['y+', 'y-', ...(axis === 'x' ? ['x+', 'x-', 'z-'] : ['z+', 'z-', 'x-'])] });
/** The cap of a wall: it lies on it at any height. */
const cap = (put, from, to, near, far, high = HIGH) => put(from, to, high, high + CAP, near, far, { ...LID, rides: high });

/** Glass between slim dark posts, one at about every metre, with a rail at foot and head. */
function glassWall(put, long, high, { stout = 1, sill = 0 } = {}) {
    const axis = put.axis;
    const n = Math.max(1, Math.round(long / 1.05));
    const t = 0.017 * stout;
    if (sill) { put(0, long, 0, sill, -0.13, 0.05, { ...FACADE, low: 0.8 }); put(0, long, sill, sill + 0.025, -0.15, 0.07, { ...LID }); }
    put(0, long, sill, sill + 0.04, -t, t, { ...DARK, low: 0.8 });
    put(0, long, high - 0.028, high, -t - 0.004, t + 0.004, { ...DARK, tone: PAINT.rail, metal: 0.3, rides: high }); // the edge of the glass catches the light
    for (let k = 0; k <= n; k++) {
        const x = clamp((long * k) / n, 0.018, long - 0.018);
        put(x - 0.0095, x + 0.0095, sill + 0.04, high - 0.028, -t * 0.9, t * 0.9, DARK);
    }
    put(0, long, sill + 0.04, high - 0.028, 0, 0, { ...pane(axis), shade: 0.13 });
}

/** Panels of walnut before a wall, two rows with a rail between. `cover(near, far)`: across the wall, out from its face. */
function panels(put, long, cover, holes) {
    const wood = { mat: 'wall_walnut', tone: '#ffffff', rough: 0.42, unit: 4 };
    const clear = (from, to, foot, top, near, far, how) => {
        for (const [a, b] of gaps(from, to, holes)) if (b - a > 0.02) put(a, b, foot, top, ...cover(near, far), how);
        for (const [a, b] of holes) for (const [y1, y2] of [[foot, Math.min(top, SILL)], [Math.max(foot, HEAD), top]]) if (y2 - y1 > 0.01) put(Math.max(a, from), Math.min(b, to), y1, y2, ...cover(near, far), how);
    };
    clear(0, long, 0, HIGH - 0.01, 0, 0.016, { ...wood, shade: 0.72 });
    clear(0, long, 0, 0.13, 0.016, 0.034, wood);
    clear(0, long, 0.93, 1.0, 0.016, 0.03, { ...wood, grain: put.axis });
    clear(0, long, 1.98, HIGH - 0.01, 0.016, 0.03, { ...wood, grain: put.axis });
    const n = Math.max(1, Math.round(long / 0.72));
    for (let k = 0; k <= n; k++) {
        const x = clamp((long * k) / n, 0.035, long - 0.035);
        if (!holes.some(([a, b]) => x > a - 0.03 && x < b + 0.03)) put(x - 0.035, x + 0.035, 0.13, 1.99, ...cover(0.016, 0.03), wood);
    }
}

/** Large slabs of stone, a fine shadow between them. */
function slabs(put, long, cover, holes) {
    const n = Math.max(1, Math.round(long / 1.15));
    for (let k = 0; k < n; k++) for (const [foot, top] of [[0.1, 1.24], [1.25, HIGH - 0.01]]) {
        for (const [a, b] of gaps((long * k) / n + 0.005, (long * (k + 1)) / n - 0.005, holes)) if (b - a > 0.02) put(a, b, foot, top, ...cover(0, 0.018), { ...STONE, shade: 0.94 + 0.06 * ((k * 7 + (foot > 1 ? 3 : 0)) % 3) / 2 });
    }
}

/**
 * @param {object} floor a floor of `readPlan`
 * @returns {{boxes: import('./solid.js').Box[], windows: {axis: 'x'|'z'|'d', at: number, from: number, to: number, inward: 1|-1}[], doors: object[]}}
 */
export function wallBoxes(floor) {
    const boxes = [];
    const windows = [];
    const touches = (w, end) => {
        const [x, z] = end ? [w.x2, w.z2] : [w.x1, w.z1];
        return floor.walls.some((o) => o.axis !== w.axis && o.kind !== 'glass' && x >= o.x1 - 0.02 && x <= o.x2 + 0.02 && z >= o.z1 - 0.02 && z <= o.z2 + 0.02);
    };
    const accents = new Map(floor.rooms.map((r) => [r.id, accentSide(floor, r)]));
    /** How a side of a wall looks: the colour of its room, panels or stone. */
    const face = (w, side, sign) => {
        const r = side.room;
        if (!r) return { tone: side.inside ? PAINT.plaster : PAINT.facade };
        const mine = w.axis === 'x' ? (sign > 0 ? 'n' : 's') : (sign > 0 ? 'w' : 'e');
        if (accents.get(r.id) !== mine) return { tone: PAINT.plaster };
        if (r.kind === 'executive' || r.kind === 'board' || r.kind === 'meeting') return { tone: PAINT.lining, faced: panels };
        if (r.kind === 'reception') return { tone: PAINT.post, faced: slabs };
        return { tone: ACCENT[r.tint] ?? PAINT.plaster, faced: { panels, slabs }[FACED[r.tint]] };
    };

    for (const w of [...floor.walls, ...floor.slants.map((o) => ({ ...o, axis: 'd' }))]) {
        const { minus, plus } = w.axis === 'd' ? slantSides(floor, w) : sidesOf(floor, w);
        const outer = minus.inside !== plus.inside;
        const low = w.kind === 'solid' ? (outer ? LOW : SHELF) : w.kind === 'glass' ? PARAPET : w.high;
        const sinks = w.axis === 'd' ? [w.nx, 1, outer ? 0 : 1, w.nz, low] : [w.axis === 'z' ? 1 : 0, +minus.inside, +plus.inside, w.axis === 'z' ? 0 : 1, low];
        const long = lengthOf(w);
        const t = w.thick / 2;
        const put = drawing(w, boxes, sinks);
        if (w.kind === 'glass') {
            if (outer) glassWall(outwards(put, plus.inside), long, HIGH, { stout: 1.2, sill: 0.16 }); else glassWall(put, long, w.high);
            if (outer) windows.push(lightOf(w, plus.inside ? 1 : -1, 0, long));
            continue;
        }
        const [from, to] = w.axis === 'd' ? [0, long] : [touches(w, 0) ? -t : 0, long + (touches(w, 1) ? t : 0)];
        if (w.kind === 'half') {
            put(from, to, 0, w.high - 0.03, -t, t, { tone: PAINT.plaster, low: 0.75 });
            put(from - 0.01, to + 0.01, w.high - 0.03, w.high + 0.03, -t - 0.02, t + 0.02, LID);
            continue;
        }
        const looks = w.axis === 'd' ? [{ tone: PAINT.plaster }, { tone: PAINT.plaster }] : [face(w, minus, -1), face(w, plus, 1)];
        // an outer wall is as thick as a wall of a house is, and grows outwards
        const [near, far] = !outer ? [-t, t] : plus.inside ? [-0.24, t] : [-t, 0.24];
        const how = { minus: looks[0].tone, plus: looks[1].tone, tone: PAINT.plaster, low: 0.72 };
        const holes = windowsOf(floor, w, outer && w.axis !== 'd');
        const inward = plus.inside ? 1 : -1;
        for (const [a, b] of gaps(from, to, holes)) put(a, b, 0, HIGH, near, far, how);
        cap(put, from, to, near - 0.035, far + 0.035);
        for (const [a, b] of holes) {
            put(a, b, 0, SILL, near, far, how);
            put(a, b, HEAD, HIGH, near, far, how);
            const count = Math.max(1, Math.round((b - a) / 0.85));
            for (let k = 0; k <= count; k++) { const x = a + ((b - a) * k) / count; put(Math.max(a, x - 0.02), Math.min(b, x + 0.02), SILL, HEAD, -0.035, 0.035, DARK); }
            put(a, b, SILL, SILL + 0.045, -0.04, 0.04, DARK);
            put(a, b, HEAD - 0.045, HEAD, -0.04, 0.04, DARK);
            put(a, b, SILL + 0.045, HEAD - 0.045, 0, 0, { ...pane(w.axis), shade: 0.16 });
            put(a - 0.03, b + 0.03, SILL - 0.03, SILL, ...(inward > 0 ? [t, t + 0.09] : [-t - 0.09, -t]), LID);
            windows.push({ ...lightOf(w, inward, a, b), framed: true });
        }
        for (const [k, side] of [minus, plus].entries()) {
            if (!side.inside) continue;
            const sign = k ? 1 : -1;
            const cover = (d1, d2) => (sign > 0 ? [t + d1, t + d2] : [-t - d2, -t - d1]);
            if (looks[k].faced) looks[k].faced(put, long, cover, holes);
            if (looks[k].faced !== panels) put(0, long, 0, 0.1, ...cover(0, 0.022), { mat: 'wall_walnut', tone: '#ffffff', unit: 4, rough: 0.5, low: 0.8 });
        }
    }
    const doors = floor.doors.map((door) => {
        const beside = floor.walls.filter((w) => w.axis === door.axis && Math.abs((door.axis === 'x' ? w.z1 - door.z : w.x1 - door.x)) < 0.02
            && [w.axis === 'x' ? w.x1 : w.z1, w.axis === 'x' ? w.x2 : w.z2].some((end) => Math.abs(Math.abs(end - (door.axis === 'x' ? door.x : door.z)) - door.width / 2) < 0.03));
        const kind = beside.some((w) => w.kind === 'solid') ? 'solid' : beside.some((w) => w.kind === 'glass') ? 'glass' : 'none';
        const half = door.width / 2;
        const line = door.axis === 'x' ? { axis: 'x', x1: door.x - half, x2: door.x + half, z1: door.z, z2: door.z } : { axis: 'z', z1: door.z - half, z2: door.z + half, x1: door.x, x2: door.x };
        const { minus, plus } = sidesOf(floor, line);
        const across = door.axis === 'z' ? 1 : 0;
        const low = kind === 'glass' ? PARAPET : minus.inside === plus.inside ? SHELF : LOW;
        const sinks = [across, +minus.inside, +plus.inside, 1 - across, low];
        const put = drawing(line, boxes, sinks);
        if (kind === 'solid') {
            const wood = { mat: 'wall_walnut', tone: '#ffffff', rough: 0.45, unit: 4 };
            put(0, door.width, LINTEL, HIGH, -0.06, 0.06, { tone: PAINT.plaster });
            cap(put, 0, door.width, -0.095, 0.095);
            put(0, 0.05, 0, LINTEL, -0.08, 0.08, wood);
            put(door.width - 0.05, door.width, 0, LINTEL, -0.08, 0.08, wood);
            put(0.05, door.width - 0.05, LINTEL - 0.05, LINTEL, -0.08, 0.08, wood);
        } else if (kind === 'glass') {
            for (const x of [0, door.width - 0.036]) put(x, x + 0.036, 0, WALL.glass.high, -0.03, 0.03, { ...DARK, tone: PAINT.brass, metal: 0.85 });
            put(0, door.width, LINTEL, WALL.glass.high, -0.03, 0.03, DARK);
        }
        return { ...door, kind, sinks, leaf: door.leaf && kind !== 'none', high: LINTEL - 0.02 };
    });
    for (const line of openEdges(floor)) {
        glassWall(outwards(drawing(line, boxes, line.sinks), line.inward > 0), lengthOf(line), HIGH, { stout: 1.2, sill: 0.16 });
        windows.push(lightOf(line, line.inward, 0, lengthOf(line)));
    }
    piers(floor, boxes);
    return { boxes, windows, doors };
}

/** The side of an outer wall that stands out is always its first: turns the wall round where it lies the other way. */
const outwards = (put, plusInside) => (plusInside ? put : Object.assign((from, to, foot, top, near, far, how) => put(from, to, foot, top, -far, -near, how), { axis: put.axis }));

/** Where daylight comes in, in the words of `lamps.js`. */
function lightOf(w, inward, from, to) {
    if (w.axis !== 'd') return { axis: w.axis, at: w.axis === 'x' ? w.z1 : w.x1, from: (w.axis === 'x' ? w.x1 : w.z1) + from, to: (w.axis === 'x' ? w.x1 : w.z1) + to, inward };
    return { axis: 'd', x1: w.x1, z1: w.z1, x2: w.x2, z2: w.z2, nx: w.nx, nz: w.nz, inward };
}

function slantSides(floor, w) {
    const turn = Math.atan2(w.z1 - w.z2, w.x2 - w.x1);
    const [x, z] = [(w.x1 + w.x2) / 2, (w.z1 + w.z2) / 2];
    const at = (d) => { const [px, pz] = [x + Math.sin(turn) * d, z + Math.cos(turn) * d]; const inside = within(floor.outline, px, pz); return { inside, room: inside ? roomAt(floor, px, pz) : null }; };
    return { minus: at(-0.35), plus: at(0.35) };
}

/** Piers of light stone: where the outline turns, where a room ends at the glazing, and the two at the entrance. */
function piers(floor, boxes) {
    const half = 0.17;
    const spots = [];
    const add = (x, z, nx, nz) => { if (!spots.some((o) => Math.hypot(o.x - x, o.z - z) < 0.5)) spots.push({ x, z, nx, nz }); };
    const line = floor.outline;
    line.forEach((p, n) => {
        const q = line[(n + 1) % line.length];
        const long = Math.hypot(q.x - p.x, q.z - p.z);
        const [ux, uz] = [(q.x - p.x) / long, (q.z - p.z) / long];
        if (Math.abs(ux) > 0.1 && Math.abs(uz) > 0.1) return; // the piers stand on the long sides
        const [nx, nz] = [uz, -ux];
        for (const d of [half, long - half]) add(p.x + ux * d, p.z + uz * d, nx, nz);
        for (const r of floor.rooms) for (const c of r.outline) {
            const along = (c.x - p.x) * ux + (c.z - p.z) * uz;
            if (Math.abs((c.x - p.x) * nx + (c.z - p.z) * nz) < 0.05 && along > 0.6 && along < long - 0.6) add(p.x + ux * along, p.z + uz * along, nx, nz);
        }
    });
    const doors = floor.pieces.filter((p) => p.kind === 'entrance');
    for (const { x, z, nx, nz } of spots) {
        if (doors.some((d) => Math.hypot(d.x - x, d.z - z) < d.w / 2 + PIER.w)) continue;
        const across = Math.abs(nx) > 0.5;
        const [ox, oz] = [x + nx * 0.09, z + nz * 0.09];
        const [w, d] = across ? [half + 0.02, half] : [half, half + 0.02];
        const wall = [nx, 1, 0, nz, PARAPET + 0.1];
        boxes.push({ ...FACADE, grain: 'y', low: 0.8, wall, a: { x: ox - w, y: 0, z: oz - d }, b: { x: ox + w, y: HIGH, z: oz + d } },
            { ...LID, wall, rides: HIGH, a: { x: ox - w - 0.03, y: HIGH, z: oz - d - 0.03 }, b: { x: ox + w + 0.03, y: HIGH + CAP, z: oz + d + 0.03 } });
    }
    for (const door of doors) for (const p of piersOf(door)) {
        const how = (by, y1, y2, look) => ({ mat: 'wall', ...look, grain: 'y', wall: [0, 0, 0], a: { x: p.x1 - by, y: y1, z: p.z1 - by }, b: { x: p.x2 + by, y: y2, z: p.z2 + by } });
        boxes.push(how(0, 0, PIER.h, { ...FACADE, low: 0.8 }), how(0.035, PIER.h, PIER.h + 0.09, LID), how(0.012, 0, 0.1, { ...DARK, metal: 0.2 }), how(0.006, PIER.h - 0.16, PIER.h - 0.13, { tone: PAINT.brass, metal: 0.9, rough: 0.3 }));
    }
}

/** The edge of the floor where no wall stands and nobody comes in: glazed. */
export function openEdges(floor) {
    const out = [];
    const cut = floor.cut ?? 0;
    for (const [axis, at, long, sinks] of [['x', 0, floor.width, [0, 0, 1]], ['x', floor.depth, floor.width, [0, 1, 0]], ['z', 0, floor.depth, [1, 0, 1]], ['z', floor.width, floor.depth, [1, 1, 0]]]) {
        const taken = floor.walls.filter((w) => w.axis === axis && Math.abs((axis === 'x' ? w.z1 : w.x1) - at) < 0.05).map((w) => (axis === 'x' ? [w.x1, w.x2] : [w.z1, w.z2]));
        for (const p of floor.pieces) {
            const near = Math.abs((axis === 'x' ? p.z : p.x) - at);
            const place = axis === 'x' ? p.x : p.z;
            if (p.kind === 'entrance' && near < 0.6) taken.push([place - p.w / 2 - PIER.w, place + p.w / 2 + PIER.w]);
            if (p.kind === 'lift' && near < 1.2) taken.push([place - p.w / 2, place + p.w / 2]);
        }
        for (const [from, to] of gaps(cut, long - cut, taken)) {
            if (to - from < 0.3) continue;
            out.push({ axis, sinks: [...sinks, 1 - sinks[0], PARAPET], inward: at ? -1 : 1, ...(axis === 'x' ? { x1: from, x2: to, z1: at, z2: at } : { z1: from, z2: to, x1: at, x2: at }) });
        }
    }
    if (cut) floor.outline.forEach((p, n) => {
        const q = floor.outline[(n + 1) % floor.outline.length];
        if (Math.abs(q.x - p.x) < 0.1 || Math.abs(q.z - p.z) < 0.1) return;
        const middle = { x: (p.x + q.x) / 2, z: (p.z + q.z) / 2 };
        if (floor.slants.some((w) => w.outer && Math.hypot((w.x1 + w.x2) / 2 - middle.x, (w.z1 + w.z2) / 2 - middle.z) < 0.1)) return;
        const [a, b] = p.x < q.x ? [p, q] : [q, p];
        const [nx, nz] = [Math.sign(middle.x - floor.width / 2) * Math.SQRT1_2, Math.sign(middle.z - floor.depth / 2) * Math.SQRT1_2];
        out.push({ axis: 'd', x1: a.x, z1: a.z, x2: b.x, z2: b.z, nx, nz, sinks: [nx, 1, 0, nz, PARAPET], inward: nz < 0 ? 1 : -1 });
    });
    return out;
}
