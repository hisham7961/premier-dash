/**
 * A layout read once into what every part of the office needs: the walls as they stand, the openings in them, the
 * furniture with its corners, and every place somebody can take. Plain numbers, no graphics: the engine, the light
 * plan and the tests all stand on this one reading, so a door is at the same spot for whoever walks and whoever draws.
 */
import kinds from '../../office/furniture.json' with { type: 'json' };
import { ROOM_KINDS, SIDES, WALL_KINDS } from './contract.js';

export const STOREY = 3.2; // metres from one floor to the next
export const WALL = { solid: { thick: 0.12, high: 2.6 }, glass: { thick: 0.06, high: 2.4 }, half: { thick: 0.1, high: 1.1 } };
export const BODY = 0.26; // the radius somebody needs to pass

export const FURNITURE = Object.fromEntries(Object.entries(kinds).filter(([key]) => key !== '_'));

const cm = (n) => Math.round(n * 100) / 100;
const rad = (degrees) => (degrees * Math.PI) / 180;

/** A point of a piece, or a direction, turned with it. */
export function turned(x, z, turn) {
    const c = Math.cos(rad(turn));
    const s = Math.sin(rad(turn));
    return { x: x * c + z * s, z: z * c - x * s };
}

const isSquare = (turn) => ((turn % 90) + 90) % 90 === 0;

/** The room a piece takes on the floor, along the axes. */
export function footprint(piece, kind) {
    const c = Math.abs(Math.cos(rad(piece.turn ?? 0)));
    const s = Math.abs(Math.sin(rad(piece.turn ?? 0)));
    const w = kind.w * c + kind.d * s;
    const d = kind.w * s + kind.d * c;
    return { x1: piece.x - w / 2, z1: piece.z - d / 2, x2: piece.x + w / 2, z2: piece.z + d / 2 };
}

/** The floor a piece takes: one box, and of a round table a few, so that one can walk and sit where its corners would be. */
function blocksOf(piece, kind) {
    const all = { ...footprint(piece, kind), of: piece.id, turn: piece.turn ?? 0 };
    if (!kind.round || !isSquare(piece.turn ?? 0)) return [all];
    const [mx, mz, w, d] = [(all.x1 + all.x2) / 2, (all.z1 + all.z2) / 2, all.x2 - all.x1, all.z2 - all.z1];
    const power = w === d ? 2 : 2.6;
    return Array.from({ length: 9 }, (_, n) => {
        const at = (n - 4) / 4.5;
        const half = (d / 2) * (1 - Math.abs(at) ** power) ** (1 / power);
        return { ...all, x1: mx + ((n - 4.5) / 9) * w, x2: mx + ((n - 3.5) / 9) * w, z1: mz - half, z2: mz + half };
    });
}

const CHAIR = 0.24; // half as wide as a chair stands on the floor, less what nobody sees
const ON_LEGS = new Set(['work', 'meet', 'visit']); // the places with a chair of their own; one sits on a sofa itself
/** How far a place lies from the nearest edge of a piece, however that is turned; 0 on it. */
function besideOf(seat, piece) {
    const at = turned(seat.x - piece.x, seat.z - piece.z, -(piece.turn ?? 0));
    return Math.min(...blocksOf({ id: piece.id, x: 0, z: 0 }, FURNITURE[piece.kind]).map((b) => Math.hypot(Math.max(b.x1 - at.x, 0, at.x - b.x2), Math.max(b.z1 - at.z, 0, at.z - b.z2))));
}

const clip = (points, keep) => { // what is left of an outline on one side of a line
    const out = [];
    points.forEach((p, n) => {
        const q = points[(n + 1) % points.length];
        const [a, b] = [keep(p), keep(q)];
        if (a >= 0) out.push(p);
        if (a * b < 0) out.push({ x: p.x + ((q.x - p.x) * a) / (a - b), z: p.z + ((q.z - p.z) * a) / (a - b) });
    });
    return out;
};
const CORNERS = [[-1, -1], [1, -1], [1, 1], [-1, 1]]; // from the one nearest the origin, on along the back

/** A rectangle whose corners are cut at 45 degrees, as points, going round from the back on the left. */
function outlineOf({ x = 0, z = 0, w, d, cut = 0 }) {
    let points = [{ x, z }, { x: x + w, z }, { x: x + w, z: z + d }, { x, z: z + d }];
    if (cut > 0) for (const [sx, sz] of CORNERS) {
        const [cx, cz] = [sx < 0 ? x : x + w, sz < 0 ? z : z + d];
        points = clip(points, (p) => sx * (cx - p.x) + sz * (cz - p.z) - cut);
    }
    return points;
}

/** Is a point within an outline, `rim` metres from its edge? */
export function within(outline, x, z, rim = 0) {
    return outline.every((p, n) => {
        const q = outline[(n + 1) % outline.length];
        const long = Math.hypot(q.x - p.x, q.z - p.z);
        return long < 1e-6 || ((q.x - p.x) * (z - p.z) - (q.z - p.z) * (x - p.x)) / long >= rim - 1e-6;
    });
}

/** The walls that run across a cut corner: of the outline of the floor, and of rooms whose own corners are cut. */
function slantsOf(floor) {
    const out = [];
    const add = (r, frame, corner) => {
        const [sx, sz] = CORNERS[corner];
        const cut = frame.cut;
        const [cx, cz] = [sx < 0 ? frame.x : frame.x + frame.w, sz < 0 ? frame.z : frame.z + frame.d];
        const line = [{ x: cx - sx * cut, z: cz }, { x: cx, z: cz - sz * cut }];
        const inside = (p) => p.x >= r.x - 0.01 && p.x <= r.x + r.w + 0.01 && p.z >= r.z - 0.01 && p.z <= r.z + r.d + 0.01;
        if (!line.every(inside)) return;
        const kind = wallOf(r, sx < 0 ? 'w' : 'e');
        if (kind === 'open') return;
        const [a, b] = line[0].x < line[1].x ? line : [line[1], line[0]];
        out.push({ id: `${r.id}/c${corner + 1}`, kind, ...WALL[kind], x1: cm(a.x), z1: cm(a.z), x2: cm(b.x), z2: cm(b.z), nx: sx * Math.SQRT1_2, nz: sz * Math.SQRT1_2, rooms: [r.id], outer: frame !== r });
    };
    for (const r of floor.rooms) for (let n = 0; n < 4; n++) {
        if (r.cut) add(r, r, n);
        if (floor.cut) add(r, { x: 0, z: 0, w: floor.width, d: floor.depth, cut: floor.cut }, n);
    }
    return out;
}

/** What nobody can stand on because a corner is cut: small squares along a slanted wall, and all that lies outside. */
function cutBlocks(floor, slants) {
    const out = [];
    const step = 0.2;
    const put = (x, z, of) => out.push({ x1: cm(x - step / 2), z1: cm(z - step / 2), x2: cm(x + step / 2), z2: cm(z + step / 2), of, turn: 0, cut: true });
    for (const w of slants.filter((o) => !o.outer)) {
        const n = Math.ceil(Math.hypot(w.x2 - w.x1, w.z2 - w.z1) / step);
        for (let k = 0; k <= n; k++) put(w.x1 + ((w.x2 - w.x1) * k) / n, w.z1 + ((w.z2 - w.z1) * k) / n, w.id);
    }
    for (const [sx, sz] of floor.cut ? CORNERS : []) for (let row = 0; row * step < floor.cut; row++) {
        const long = floor.cut - row * step; // one bar for each step into the corner
        const [z1, z2] = sz < 0 ? [row * step, (row + 1) * step] : [floor.depth - (row + 1) * step, floor.depth - row * step];
        out.push({ x1: cm(sx < 0 ? 0 : floor.width - long), x2: cm(sx < 0 ? long : floor.width), z1: cm(z1), z2: cm(z2), of: `${floor.id}/cut`, turn: 0, cut: true });
    }
    return out;
}

export const PIER = { w: 0.9, d: 0.75, h: 1.5 }; // the two piers of stone beside an entrance
export function piersOf(entrance) {
    return [-1, 1].map((side) => {
        const at = turned(side * (entrance.w / 2 + PIER.w / 2), 0.1, entrance.turn ?? 0);
        const square = Math.round((entrance.turn ?? 0) / 90) % 2 === 0;
        const [w, d] = square ? [PIER.w, PIER.d] : [PIER.d, PIER.w];
        return { x1: cm(entrance.x + at.x - w / 2), x2: cm(entrance.x + at.x + w / 2), z1: cm(entrance.z + at.z - d / 2), z2: cm(entrance.z + at.z + d / 2), of: entrance.id, turn: 0, pier: true };
    });
}

/** What the walls of a room are when nothing is said. */
export function wallOf(room, side) {
    const said = room.walls?.[side];
    if (said) return said;
    return { open: 'glass', corridor: 'open', reception: 'open', lounge: 'half' }[room.kind] ?? 'solid';
}

/** The four sides of the rooms, cut where they meet and joined to one wall each. */
function wallsOf(floor) {
    const lines = new Map(); // 'x|z1' → pieces of wall along that line
    const add = (axis, at, from, to, kind, room, side) => {
        const key = `${axis}|${cm(at)}`;
        if (!lines.has(key)) lines.set(key, { axis, at: cm(at), parts: [] });
        lines.get(key).parts.push({ from: cm(from), to: cm(to), kind, room, side });
    };
    for (const r of floor.rooms) {
        const own = r.cut ?? 0;
        // a side is as long as its cut corners leave it, those of the room and those of the floor
        const span = (from, to, at, long, deep) => {
            const off = floor.cut ? Math.max(0, floor.cut - at, floor.cut - (deep - at)) : 0;
            return [Math.max(from + own, off), Math.min(to - own, long - off)];
        };
        add('x', r.z, ...span(r.x, r.x + r.w, r.z, floor.width, floor.depth), wallOf(r, 'n'), r.id, 'n');
        add('x', r.z + r.d, ...span(r.x, r.x + r.w, r.z + r.d, floor.width, floor.depth), wallOf(r, 's'), r.id, 's');
        add('z', r.x, ...span(r.z, r.z + r.d, r.x, floor.depth, floor.width), wallOf(r, 'w'), r.id, 'w');
        add('z', r.x + r.w, ...span(r.z, r.z + r.d, r.x + r.w, floor.depth, floor.width), wallOf(r, 'e'), r.id, 'e');
    }
    const doors = [];
    const byRoom = new Map(floor.rooms.map((r) => [r.id, r]));
    for (const r of floor.rooms) {
        (r.doors ?? []).forEach((door, n) => {
            const along = door.side === 'n' || door.side === 's';
            const line = { n: r.z, s: r.z + r.d, w: r.x, e: r.x + r.w }[door.side];
            const middle = (along ? r.x : r.z) + door.at;
            doors.push({
                id: `${r.id}/${n + 1}`, axis: along ? 'x' : 'z', at: cm(line), from: cm(middle - door.width / 2), to: cm(middle + door.width / 2),
                x: cm(along ? middle : line), z: cm(along ? line : middle), width: door.width, leaf: door.leaf ?? true, rooms: [r.id],
            });
        });
    }
    const walls = [];
    for (const { axis, at, parts } of lines.values()) {
        const openings = doors.filter((d) => d.axis === axis && d.at === at);
        const cuts = [...new Set([...parts.flatMap((p) => [p.from, p.to]), ...openings.flatMap((d) => [d.from, d.to])])].sort((a, b) => a - b);
        let last = null;
        for (let i = 0; i + 1 < cuts.length; i++) {
            const [from, to] = [cuts[i], cuts[i + 1]];
            const middle = (from + to) / 2;
            const here = parts.filter((p) => p.from <= middle && p.to >= middle);
            const opening = openings.find((d) => d.from <= middle && d.to >= middle);
            const rooms = [...new Set(here.map((p) => p.room))].sort();
            if (opening) opening.rooms = [...new Set([...opening.rooms, ...rooms])].sort();
            const kind = opening || !here.length ? 'open' : WALL_KINDS[Math.max(...here.map((p) => WALL_KINDS.indexOf(p.kind)))];
            if (kind === 'open') { last = null; continue; }
            if (last && last.kind === kind && last.rooms.join() === rooms.join()) { last.to = to; continue; }
            last = { axis, at, from, to, kind, rooms };
            walls.push(last);
        }
    }
    const standing = walls.map((w, n) => ({
        id: `${floor.id}/w${n + 1}`, kind: w.kind, axis: w.axis, rooms: w.rooms, ...WALL[w.kind],
        ...(w.axis === 'x' ? { x1: w.from, z1: w.at, x2: w.to, z2: w.at } : { x1: w.at, z1: w.from, x2: w.at, z2: w.to }),
    }));
    return { walls: standing, doors: doors.map(({ at, from, to, ...door }) => door), byRoom };
}

/** Is this spot free to stand on: on the floor, away from walls and furniture? */
export function isFree(floor, x, z, radius = BODY, except = null) {
    if (x < radius || z < radius || x > floor.width - radius || z > floor.depth - radius) return false;
    const near = (b) => x > b.x1 - radius && x < b.x2 + radius && z > b.z1 - radius && z < b.z2 + radius;
    if (floor.blocks.some((b) => b.of !== except && near(b))) return false;
    return !floor.walls.some((w) => near({ x1: Math.min(w.x1, w.x2) - w.thick / 2, x2: Math.max(w.x1, w.x2) + w.thick / 2, z1: Math.min(w.z1, w.z2) - w.thick / 2, z2: Math.max(w.z1, w.z2) + w.thick / 2 }));
}

/**
 * @param {import('./contract.js').Layout} layout
 * @returns {{id: string, version: number, floors: object[], rooms: Map<string, object>, seats: Map<string, object>, pieces: Map<string, object>, ways: {floor: string, kind: 'lift'|'entry', seat: string}[]}}
 *   a floor: `{id, label, index, level, width, depth, cut, outline, rooms, walls, slants, doors, pieces, blocks}`; `walls` run along x or z, `slants` across cut corners; what a cut corner takes away is in `blocks` too, so whoever keeps off those keeps off it;
 *   a seat: `{id, kind, piece, room, floor, x, z, turn, approach: [{x, z}]}`,
 *   where `approach` are the free spots beside it from which one sits down, the nearest first.
 */
export function readPlan(layout) {
    return createReader().read(layout);
}

/** One floor of a reading, for its place in the house. */
function readFloor(floor, index) {
    const { walls, doors } = wallsOf(floor);
    const slants = slantsOf(floor);
    const outline = outlineOf({ w: floor.width, d: floor.depth, cut: floor.cut });
    const read = { id: floor.id, label: floor.label, index, level: index * STOREY, width: floor.width, depth: floor.depth, cut: floor.cut ?? 0, outline, rooms: [], walls, slants, doors, pieces: [], blocks: cutBlocks(floor, slants) };
    const part = { floor: read, seats: [], ways: [] };
    for (const room of floor.rooms) {
        let shape = outlineOf(room);
        if (floor.cut) for (const [sx, sz] of CORNERS) shape = clip(shape, (p) => sx * ((sx < 0 ? 0 : floor.width) - p.x) + sz * ((sz < 0 ? 0 : floor.depth) - p.z) - floor.cut);
        read.rooms.push({ ...room, floor: floor.id, outline: shape, centre: { x: room.x + room.w / 2, z: room.z + room.d / 2 } });
    }
    const all = [...floor.rooms.flatMap((r) => (r.pieces ?? []).map((p) => ({ ...p, room: r.id }))), ...(floor.pieces ?? []).map((p) => ({ ...p, room: null }))];
    for (const piece of all) {
        const kind = FURNITURE[piece.kind];
        if (!kind) continue; // told by problemsOfLayout; an office with an unknown chair still opens
        const own = { ...piece, turn: piece.turn ?? 0, w: kind.w, d: kind.d, h: kind.h, floor: floor.id, room: piece.room ?? roomAt(read, piece.x, piece.z)?.id ?? null };
        read.pieces.push(own);
        if (kind.solid) read.blocks.push(...blocksOf(own, kind));
        if (piece.kind === 'entrance') read.blocks.push(...piersOf(own));
    }
    for (const piece of read.pieces) for (const seat of FURNITURE[piece.kind].seats) {
        const at = turned(seat.x, seat.z, piece.turn);
        const own = { id: `${piece.id}:${seat.key}`, kind: seat.kind, piece: piece.id, room: piece.room, floor: floor.id, x: cm(piece.x + at.x), z: cm(piece.z + at.z), turn: (((piece.turn + seat.turn) % 360) + 360) % 360 };
        own.approach = approaches(read, own, piece);
        part.seats.push(own);
        if (seat.kind === 'lift' || seat.kind === 'entry') part.ways.push({ floor: floor.id, kind: seat.kind, seat: own.id });
    }
    return part;
}

/**
 * Reads layouts that follow one another, and what is wrong with them. A floor that is the same object at the same height as
 * before is not read or judged again: its reading is the same object too, so whoever draws or walks on it knows that it
 * stands. Only for layouts that are never changed in place: whoever changes one makes a new floor (`arrange/change.js`).
 */
export function createReader() {
    const parts = new WeakMap();
    const judged = new WeakMap();
    const partOf = (floor, index) => {
        if (parts.get(floor)?.floor.index !== index) parts.set(floor, readFloor(floor, index));
        return parts.get(floor);
    };
    const keep = (floor, what, make) => {
        const own = judged.get(floor) ?? judged.set(floor, {}).get(floor);
        return (own[what] ??= make());
    };
    return {
        read(layout) {
            const world = { id: layout.id, version: layout.version, floors: [], rooms: new Map(), seats: new Map(), pieces: new Map(), ways: [] };
            layout.floors.forEach((floor, index) => {
                const { floor: read, seats, ways } = partOf(floor, index);
                world.floors.push(read);
                for (const room of read.rooms) world.rooms.set(room.id, room);
                for (const piece of read.pieces) world.pieces.set(piece.id, piece);
                for (const seat of seats) world.seats.set(seat.id, seat);
                world.ways.push(...ways);
            });
            return world;
        },
        /** `{code, on, id, other, line, floor}` each, as `LayoutRules::pieces` of the server tells them; `on`: floor, room, piece or seat. */
        problems(layout) {
            const floors = layout.floors ?? [];
            const ids = new Set();
            const found = floors.flatMap((floor) => keep(floor, 'built', () => builtWrong(floor))).filter((p) => {
                if (p.code !== 'twice') return true;
                const again = ids.has(p.id);
                ids.add(p.id);
                return again;
            });
            if (found.length) return found;
            const walked = floors.map((floor, index) => keep(floor, 'walked', () => walkedWrong(partOf(floor, index))));
            for (const what of ['seats', 'chairs', 'legs', 'ways']) found.push(...walked.flatMap((w) => w[what]));
            const ways = floors.map((floor, index) => partOf(floor, index).ways);
            if (floors.length > 1) floors.forEach((f, n) => { if (!ways[n].some((w) => w.kind === 'lift')) found.push({ code: 'no_lift', on: 'floor', id: f.id, other: null, line: `floor ${f.id}: no lift`, floor: f.id }); });
            if (floors.length && !ways[0].length) found.push({ code: 'no_entrance', on: 'floor', id: floors[0].id, other: null, line: 'no entrance and no lift on the ground floor', floor: floors[0].id });
            return found;
        },
    };
}

/** The same layout, its floors taken from `before` where nothing in them is another: what comes anew from the server is known again. */
export function settled(next, before) {
    const known = new Map((before?.floors ?? []).map((f) => [f.id, f]));
    return { ...next, floors: next.floors.map((f) => { const was = known.get(f.id); return was && (was === f || JSON.stringify(was) === JSON.stringify(f)) ? was : f; }) };
}

function approaches(floor, seat, piece) {
    if (seat.kind === 'stand' || seat.kind === 'entry') return [{ x: seat.x, z: seat.z }];
    // A sofa and a lift are entered from the front; a chair at a table from beside it, from behind, then from a little further out.
    const from = {
        lift: [[0, 1.3]],
        rest: [[0, 0.7], [0, 0.85], [0.3, 0.72], [-0.3, 0.72], [0.8, 0.62], [-0.8, 0.62]],
    }[seat.kind] ?? [[0.62, -0.05], [-0.62, -0.05], [0, -0.7], [0.75, 0.35], [-0.75, 0.35], [0.8, -0.6], [-0.8, -0.6]];
    return from.map(([x, z]) => {
        const at = turned(x, z, seat.turn);
        return { x: cm(seat.x + at.x), z: cm(seat.z + at.z) };
    }).filter((p) => isFree(floor, p.x, p.z, BODY, seat.kind === 'lift' ? piece.id : null));
}

export function roomAt(floor, x, z) {
    return floor.rooms.find((r) => (r.outline ? within(r.outline, x, z) : x >= r.x && x <= r.x + r.w && z >= r.z && z <= r.z + r.d)) ?? null;
}

/**
 * The places where people meet in a room, in the order they are filled: the first is the head of the table, for whoever
 * leads, then opposite sides in turn, so that few sit around a corner and more around the whole table. The order stands in
 * `resources/office/furniture.json` (`order`), where the server reads it too. Of several tables the one with most places comes first.
 */
export function tableOf(world, room) {
    const tables = [...world.pieces.values()].filter((p) => p.room === room && FURNITURE[p.kind].order);
    tables.sort((a, b) => FURNITURE[b.kind].order.length - FURNITURE[a.kind].order.length);
    return tables.flatMap((p) => FURNITURE[p.kind].order.map((key) => world.seats.get(`${p.id}:${key}`)));
}

/** Where on a floor nobody can stand, on a grid: the same question as `isFree` at each point, asked of all at once. */
function takenOn(floor, step, radius = BODY) {
    const cols = Math.floor(floor.width / step) + 1;
    const rows = Math.floor(floor.depth / step) + 1;
    const taken = new Uint8Array(cols * rows);
    const over = (b) => {
        const [x1, x2, z1, z2] = [b.x1 - radius, b.x2 + radius, b.z1 - radius, b.z2 + radius];
        for (let r = Math.max(0, Math.floor(z1 / step)); r < rows && r * step < z2; r++) {
            if (!(r * step > z1)) continue;
            for (let c = Math.max(0, Math.floor(x1 / step)); c < cols && c * step < x2; c++) if (c * step > x1) taken[r * cols + c] = 1;
        }
    };
    for (const b of floor.blocks) over(b);
    for (const w of floor.walls) over({ x1: Math.min(w.x1, w.x2) - w.thick / 2, x2: Math.max(w.x1, w.x2) + w.thick / 2, z1: Math.min(w.z1, w.z2) - w.thick / 2, z2: Math.max(w.z1, w.z2) + w.thick / 2 });
    for (let r = 0, n = 0; r < rows; r++) for (let c = 0; c < cols; c++, n++) {
        const [x, z] = [c * step, r * step];
        if (x < radius || z < radius || x > floor.width - radius || z > floor.depth - radius) taken[n] = 1;
    }
    return { taken, cols };
}

/** Places nobody can walk to from the entrance or the lift: a board before a door, a desk across the only way. */
function unreached({ floor, seats, ways }, step = 0.15) {
    const from = ways.flatMap((w) => seats.find((s) => s.id === w.seat).approach);
    if (!from.length) return [];
    const { taken, cols } = takenOn(floor, step);
    const cell = (x, z) => Math.round(z / step) * cols + Math.round(x / step);
    const known = new Uint8Array(taken.length + 4 * cols); // whoever comes in stands on the sill, a little outside of it
    const open = from.map((p) => cell(p.x, p.z));
    for (const n of open) known[n] = 1;
    while (open.length) {
        const n = open.pop();
        for (const next of [n + 1, n - 1, n + cols, n - cols]) {
            if (taken[next] !== 0 || known[next]) continue;
            known[next] = 1;
            open.push(next);
        }
    }
    const near = (p) => [[0, 0], [step, 0], [-step, 0], [0, step], [0, -step]].some(([x, z]) => known[cell(p.x + x, p.z + z)]);
    return seats.filter((s) => s.approach.length && !s.approach.some(near));
}

const NEAR = 0.011; // a centimetre is not a fault

/** What is wrong with a layout, one line each: the planner of the server is held to this by its test, and so are the samples. */
export function problemsOfLayout(layout) {
    return createReader().problems(layout).map((p) => p.line);
}

/** What stands on what on a floor, and in which wall. `twice` is only a name here: whether it was there before is asked of the whole house. */
function builtWrong(floor) {
    const found = [];
    const say = (code, on, id, line, other = null) => found.push({ code, on, id, other, line, floor: floor.id });
    const once = (id, what) => say('twice', what, id, `${what} ${id}: twice`);
    once(floor.id, 'floor');
    for (const r of floor.rooms) {
        once(r.id, 'room');
        if (!ROOM_KINDS.includes(r.kind)) say('kind_not_known', 'room', r.id, `room ${r.id}: kind ${r.kind}`);
        if (r.x < -NEAR || r.z < -NEAR || r.x + r.w > floor.width + NEAR || r.z + r.d > floor.depth + NEAR) say('outside_its_floor', 'room', r.id, `room ${r.id}: outside its floor`);
        for (const o of floor.rooms) {
            if (o.id > r.id && Math.min(r.x + r.w, o.x + o.w) - Math.max(r.x, o.x) > NEAR && Math.min(r.z + r.d, o.z + o.d) - Math.max(r.z, o.z) > NEAR) say('one_on_the_other', 'room', r.id, `rooms ${r.id} and ${o.id}: one on the other`, o.id);
        }
        for (const door of r.doors ?? []) {
            const long = door.side === 'n' || door.side === 's' ? r.w : r.d;
            if (!SIDES.includes(door.side) || door.at - door.width / 2 < -NEAR || door.at + door.width / 2 > long + NEAR) say('door_beside_its_wall', 'room', r.id, `room ${r.id}: a door beside its wall`);
            if (door.width < 2 * BODY + 0.2) say('door_too_narrow', 'room', r.id, `room ${r.id}: a door nobody fits through`);
        }
        if (!(r.doors ?? []).length && SIDES.every((s) => wallOf(r, s) !== 'open')) say('no_way_in', 'room', r.id, `room ${r.id}: no way in`);
        if (r.cut !== undefined && !(r.cut >= 0 && r.cut <= Math.min(r.w, r.d) / 2)) say('cut_not_possible', 'room', r.id, `room ${r.id}: a cut of ${r.cut}`); // two cut corners of one side do not meet
    }
    if (floor.cut !== undefined && !(floor.cut >= 0 && floor.cut <= 4)) say('cut_not_possible', 'floor', floor.id, `floor ${floor.id}: a cut of ${floor.cut}`);
    const solid = [];
    const whole = floor.cut ? outlineOf({ w: floor.width, d: floor.depth, cut: floor.cut }) : null;
    for (const [piece, room] of [...floor.rooms.flatMap((r) => (r.pieces ?? []).map((p) => [p, r])), ...(floor.pieces ?? []).map((p) => [p, null])]) {
        once(piece.id, 'piece');
        const kind = FURNITURE[piece.kind];
        if (!kind) { say('kind_not_known', 'piece', piece.id, `piece ${piece.id}: kind ${piece.kind}`); continue; }
        const at = footprint(piece, kind);
        const inside = room ? { x1: room.x, z1: room.z, x2: room.x + room.w, z2: room.z + room.d } : { x1: 0, z1: 0, x2: floor.width, z2: floor.depth };
        if (!kind.way && (at.x1 < inside.x1 - NEAR || at.z1 < inside.z1 - NEAR || at.x2 > inside.x2 + NEAR || at.z2 > inside.z2 + NEAR)) say('through_a_wall', 'piece', piece.id, `piece ${piece.id}: through a wall`);
        const frames = [room?.cut ? outlineOf(room) : null, whole].filter(Boolean);
        if (!kind.way && frames.some((f) => [[at.x1, at.z1], [at.x2, at.z1], [at.x2, at.z2], [at.x1, at.z2]].some(([x, z]) => !within(f, x, z, -NEAR * 2)))) say('through_a_cut_corner', 'piece', piece.id, `piece ${piece.id}: through a cut corner`);
        if (!kind.solid) continue;
        if (isSquare(piece.turn ?? 0)) {
            const on = solid.find((o) => Math.min(o.x2, at.x2) - Math.max(o.x1, at.x1) > NEAR && Math.min(o.z2, at.z2) - Math.max(o.z1, at.z1) > NEAR);
            if (on) say('one_on_the_other', 'piece', piece.id, `pieces ${on.of} and ${piece.id}: one on the other`, on.of);
        }
        solid.push({ ...at, of: piece.id });
    }
    return found;
}

/** What nobody can sit down on or walk to, on a floor that can be built. */
function walkedWrong(part) {
    const { floor, seats } = part;
    const say = (code, s, line, other = null) => ({ code, on: 'seat', id: s.id, other, line, floor: floor.id });
    const chairs = seats.filter((s) => !['lift', 'entry'].includes(s.kind));
    return {
        seats: seats.filter((s) => !s.approach.length).map((s) => say('no_spot_beside_it', s, `seat ${s.id}: no spot beside it to sit down from`)),
        chairs: chairs.flatMap((a, n) => chairs.slice(n + 1).filter((b) => Math.hypot(a.x - b.x, a.z - b.z) < 0.6).map((b) => say('one_on_the_other', a, `seats ${a.id} and ${b.id}: one on the other`, b.id))),
        legs: chairs.filter((s) => ON_LEGS.has(s.kind)).flatMap((s) => floor.pieces.filter((p) => FURNITURE[p.kind].solid && p.id !== s.piece && besideOf(s, p) < CHAIR).map((p) => say('one_on_the_other', s, `seat ${s.id} and piece ${p.id}: one on the other`, p.id))),
        ways: unreached(part).map((s) => say('no_way_to_it', s, `seat ${s.id}: no way to it from the entrance or the lift`)),
    };
}
