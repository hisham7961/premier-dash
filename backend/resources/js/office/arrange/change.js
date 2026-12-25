/**
 * What can be done to a layout by hand, as plain functions: a layout goes in, another comes out, and the one that went in
 * is as it was. Every floor, room and list that did not change is the same object in both, so whoever reads or draws the
 * new one does only what is new (`createReader` in plan.js), and going back is only taking the one before.
 *
 * Nothing here says whether something may stand where it is put: that is the law of plan.js, asked by index.js after each step.
 */
import { SIDES } from '../contract.js';
import { FURNITURE, footprint, turned, wallOf, within } from '../plan.js';

export const STEP = 0.1; // metres: the step of everything that is moved
export const LEAST = { room: 1.5, door: 0.8 }; // no side of a room and no door is drawn shorter than this
const cm = (n) => Math.round(n * 100) / 100;
export const grid = (n) => cm(Math.round(n / STEP) * STEP);
export const quarter = (turn) => ((Math.round(turn) % 360) + 360) % 360;
const near = (a, b) => Math.abs(a - b) < 0.011;

/** A name nobody has yet. By chance, so that a desk that was taken away and one that is added are never the same one. */
export function newId(layout, random = Math.random) {
    const taken = idsOf(layout);
    for (;;) {
        const id = `p-${Math.floor(random() * 36 ** 7).toString(36).padStart(7, '0')}`;
        if (!taken.has(id)) return id;
    }
}
export function idsOf(layout) {
    return new Set(layout.floors.flatMap((f) => [f.id, ...(f.pieces ?? []).map((p) => p.id), ...f.rooms.flatMap((r) => [r.id, ...(r.pieces ?? []).map((p) => p.id)])]));
}

/**
 * What an id stands for: `{on: 'piece'|'room'|'door'|'floor', floor, room, piece, door, n}`, or null. A door has no id of its own
 * in a layout; it is told by its room and its number there, `<room>/<1, 2, …>`, as `readPlan` names it.
 */
export function find(layout, id) {
    for (const floor of layout.floors) {
        if (floor.id === id) return { on: 'floor', floor };
        for (const piece of floor.pieces ?? []) if (piece.id === id) return { on: 'piece', floor, room: null, piece };
        for (const room of floor.rooms) {
            if (room.id === id) return { on: 'room', floor, room };
            for (const piece of room.pieces ?? []) if (piece.id === id) return { on: 'piece', floor, room, piece };
            if (id?.startsWith(`${room.id}/`)) {
                const n = Number(id.slice(room.id.length + 1)) - 1;
                if (room.doors?.[n]) return { on: 'door', floor, room, door: room.doors[n], n };
            }
        }
    }
    return null;
}

const withFloor = (layout, id, fn) => ({ ...layout, floors: layout.floors.map((f) => (f.id === id ? fn(f) : f)) });
const withRoom = (layout, id, fn) => ({ ...layout, floors: layout.floors.map((f) => (f.rooms.some((r) => r.id === id) ? { ...f, rooms: f.rooms.map((r) => (r.id === id ? fn(r) : r)) } : f)) });
/** Fields with what was said, and without those that were taken away (null). */
const mended = (thing, fields) => Object.fromEntries(Object.entries({ ...thing, ...fields }).filter(([, v]) => v !== null && v !== undefined));

// -------------------------------------------------------------------------------------------------------------- pieces

/** The room a point lies in; of what hangs on a wall the room it hangs in. */
export function roomFor(floor, piece) {
    const kind = FURNITURE[piece.kind];
    const at = kind?.wall ? turned(0, 0.2, piece.turn ?? 0) : { x: 0, z: 0 };
    const [x, z] = [piece.x + at.x, piece.z + at.z];
    return floor.rooms.find((r) => x >= r.x - 0.005 && x <= r.x + r.w + 0.005 && z >= r.z - 0.005 && z <= r.z + r.d + 0.005) ?? null;
}

/** Pieces of one floor with other fields: `fields(piece)` gives them, or null for one that stays. Whoever crosses into another room belongs to it from then on. */
export function changePieces(layout, floorId, fields) {
    return withFloor(layout, floorId, (floor) => {
        const moved = []; // [piece, room it goes to]
        const pass = (list, holder) => {
            if (!list?.length) return list;
            let same = true;
            const kept = [];
            for (const p of list) {
                const to = fields(p);
                if (!to) { kept.push(p); continue; }
                same = false;
                const next = mended(p, { ...to, ...(to.x === undefined ? {} : { x: cm(to.x) }), ...(to.z === undefined ? {} : { z: cm(to.z) }), ...(to.turn === undefined ? {} : { turn: quarter(to.turn) || null }) });
                const room = roomFor(floor, next)?.id ?? null;
                if (room === holder) kept.push(next); else moved.push([next, room]);
            }
            return same ? list : kept;
        };
        const pieces = pass(floor.pieces, null);
        const rooms = floor.rooms.map((r) => { const list = pass(r.pieces, r.id); return list === r.pieces ? r : { ...r, pieces: list }; });
        const into = (id) => moved.filter(([, room]) => room === id).map(([p]) => p);
        const free = into(null);
        return {
            ...floor, ...(free.length ? { pieces: [...(pieces ?? []), ...free] } : pieces ? { pieces } : {}),
            rooms: rooms.map((r) => { const more = into(r.id); return more.length ? { ...r, pieces: [...(r.pieces ?? []), ...more] } : r; }),
        };
    });
}

export function addPieces(layout, floorId, list) {
    return withFloor(layout, floorId, (floor) => {
        const by = new Map();
        for (const p of list) { const room = roomFor(floor, p)?.id ?? null; by.set(room, [...(by.get(room) ?? []), mended({ ...p, x: cm(p.x), z: cm(p.z) }, { turn: quarter(p.turn ?? 0) || null })]); }
        return { ...floor, ...(by.has(null) ? { pieces: [...(floor.pieces ?? []), ...by.get(null)] } : {}), rooms: floor.rooms.map((r) => (by.has(r.id) ? { ...r, pieces: [...(r.pieces ?? []), ...by.get(r.id)] } : r)) };
    });
}

export function removePieces(layout, ids) {
    const gone = new Set(ids);
    const left = (list) => (list?.some((p) => gone.has(p.id)) ? list.filter((p) => !gone.has(p.id)) : list);
    return {
        ...layout,
        floors: layout.floors.map((f) => {
            const pieces = left(f.pieces);
            const rooms = f.rooms.map((r) => { const list = left(r.pieces); return list === r.pieces ? r : { ...r, pieces: list }; });
            return pieces === f.pieces && rooms.every((r, n) => r === f.rooms[n]) ? f : { ...f, ...(pieces ? { pieces } : {}), rooms };
        }),
    };
}

/** A lift goes through the whole house: where it goes on one floor, it goes on all that had it there. */
export function alongTheShaft(layout, floorId, was, now) {
    return layout.floors.reduce((all, f) => (f.id === floorId ? all : changePiecesIfAny(all, f, (p) => (p.kind === 'lift' && near(p.x, was.x) && near(p.z, was.z) ? { x: now.x, z: now.z, turn: now.turn ?? 0 } : null))), layout);
}
const changePiecesIfAny = (layout, floor, fields) => ([...(floor.pieces ?? []), ...floor.rooms.flatMap((r) => r.pieces ?? [])].some(fields) ? changePieces(layout, floor.id, fields) : layout);

// --------------------------------------------------------------------------------------------------------------- rooms

const lineOf = (r, side) => ({ n: r.z, s: r.z + r.d, w: r.x, e: r.x + r.w })[side];
const OTHER = { n: 's', s: 'n', w: 'e', e: 'w' };
const alongX = (side) => side === 'n' || side === 's';
export const longOf = (r, side) => (alongX(side) ? r.w : r.d);

/** Rooms that stand on the other side of a wall: they have the same line, and part of it in common. */
export function neighboursAt(floor, room, side) {
    const line = lineOf(room, side);
    const [from, to] = alongX(side) ? [room.x, room.x + room.w] : [room.z, room.z + room.d];
    return floor.rooms.filter((o) => {
        if (o.id === room.id || !near(lineOf(o, OTHER[side]), line)) return false;
        const [a, b] = alongX(side) ? [o.x, o.x + o.w] : [o.z, o.z + o.d];
        return Math.min(b, to) - Math.max(a, from) > 0.05;
    });
}

/** A room whose wall on one side stands `by` further along its axis. What stands or hangs at that wall goes with it, and the doors of the other walls stay where they are. */
function pulled(room, side, by) {
    const grows = side === 's' || side === 'e' ? by : -by;
    const line = lineOf(room, side);
    const next = { ...room };
    if (alongX(side)) { next.d = cm(room.d + grows); if (side === 'n') next.z = cm(room.z + by); } else { next.w = cm(room.w + grows); if (side === 'w') next.x = cm(room.x + by); }
    if (room.pieces?.length) next.pieces = room.pieces.map((p) => {
        const at = footprint(p, FURNITURE[p.kind] ?? { w: 0.1, d: 0.1 });
        const gap = { n: at.z1 - line, s: line - at.z2, w: at.x1 - line, e: line - at.x2 }[side];
        return gap < 0.3 ? { ...p, ...(alongX(side) ? { z: cm(p.z + by) } : { x: cm(p.x + by) }) } : p;
    });
    if (room.doors?.length && (side === 'n' || side === 'w')) next.doors = room.doors.map((d) => (alongX(d.side) === alongX(side) ? d : { ...d, at: cm(d.at - by) }));
    if (next.doors) next.doors = next.doors.map((d) => keptIn(next, d));
    if (next.cut) next.cut = Math.min(next.cut, cm(Math.min(next.w, next.d) / 2));
    return next;
}
/** A door within the length of its wall. */
const keptIn = (room, door) => {
    const long = longOf(room, door.side);
    const at = cm(Math.min(long - door.width / 2, Math.max(door.width / 2, door.at)));
    return at === door.at ? door : { ...door, at };
};

/** The wall of a room moved `by` along x or z, to the outline of the floor at most; rooms that share it give or take as much, except when `alone`. Gives back how far it went. */
export function moveWall(layout, roomId, side, by, { alone = false } = {}) {
    const { floor, room } = find(layout, roomId);
    const others = alone ? [] : neighboursAt(floor, room, side);
    const limit = alongX(side) ? floor.depth : floor.width;
    const line = lineOf(room, side);
    const room_ = longOf(room, alongX(side) ? 'w' : 'n') - LEAST.room; // how much this one can give
    const theirs = Math.min(Infinity, ...others.map((o) => longOf(o, alongX(side) ? 'w' : 'n') - LEAST.room));
    const plus = side === 's' || side === 'e'; // it grows towards larger numbers
    const most = Math.min(limit - line, plus ? theirs : room_);
    const least = -Math.min(line, plus ? room_ : theirs);
    const goes = cm(Math.min(Math.max(0, most), Math.max(Math.min(0, least), by)));
    if (!goes) return { layout, by: 0 };
    const ids = new Set(others.map((o) => o.id));
    return {
        by: goes,
        layout: withFloor(layout, floor.id, (f) => ({ ...f, rooms: f.rooms.map((r) => (r.id === roomId ? pulled(r, side, goes) : ids.has(r.id) ? pulled(r, OTHER[side], goes) : r)) })),
    };
}

/** A room with all that is in it somewhere else on its floor, within the outline. */
export function moveRoom(layout, roomId, dx, dz) {
    const { floor, room } = find(layout, roomId);
    const x = cm(Math.min(floor.width - room.w, Math.max(0, room.x + dx)));
    const z = cm(Math.min(floor.depth - room.d, Math.max(0, room.z + dz)));
    const [bx, bz] = [cm(x - room.x), cm(z - room.z)];
    if (!bx && !bz) return layout;
    return withRoom(layout, roomId, (r) => ({ ...r, x, z, ...(r.pieces ? { pieces: r.pieces.map((p) => ({ ...p, x: cm(p.x + bx), z: cm(p.z + bz) })) } : {}) }));
}

/** Its other fields: finish, tint, kind, trade, walls, names, department, cut. `walls` may name one side only; null takes a field away. */
export function changeRoom(layout, roomId, { walls, ...fields }) {
    return withRoom(layout, roomId, (r) => mended(r, { ...fields, ...(walls ? { walls: mended(r.walls ?? {}, walls) } : {}) }));
}

/**
 * A room on a floor. `room`: a layout's room, or a room set of the office, whose pieces have a `key` and are told from the corner
 * of the room: they get ids of their own here. Gives back the id of the room.
 */
export function addRoom(layout, floorId, room, { x = room.x ?? 0, z = room.z ?? 0 } = {}, random = Math.random) {
    const taken = { floors: [{ id: '', rooms: [], pieces: [...idsOf(layout)].map((id) => ({ id })) }] };
    const next = () => { const id = newId(taken, random); taken.floors[0].pieces.push({ id }); return id; };
    const { pieces = [], key: _, id: __, x: ___, z: ____, ...rest } = room;
    const id = next();
    const own = { ...rest, id, x: cm(x), z: cm(z), doors: rest.doors ?? [], pieces: pieces.map(({ key, id: ___id, ...p }) => ({ ...p, id: next(), x: cm(p.x + x), z: cm(p.z + z) })) };
    return { id, layout: withFloor(layout, floorId, (f) => ({ ...f, rooms: [...f.rooms, own] })) };
}

export const removeRoom = (layout, roomId) => withFloor(layout, find(layout, roomId).floor.id, (f) => ({ ...f, rooms: f.rooms.filter((r) => r.id !== roomId) }));

/** What a room is as a set of its own: told from its corner, with keys and no ids. The page keeps it where room sets are kept. */
export function asSet(room) {
    const { id: _, x, z, pieces = [], department: __, label: ___, label_ar: ____, ...rest } = room;
    return { ...rest, pieces: pieces.map(({ id: ___id, ...p }, n) => ({ ...p, key: `k${n + 1}`, x: cm(p.x - x), z: cm(p.z - z) })) };
}

/** Where a room so large is free on a floor, the nearest to a point; null where there is no place. */
export function placeForRoom(floor, w, d, near_ = { x: floor.width / 2, z: floor.depth / 2 }) {
    const xs = [...new Set([0, cm(floor.width - w), ...floor.rooms.flatMap((r) => [cm(r.x + r.w), cm(r.x - w)])])].filter((x) => x >= 0 && x + w <= floor.width + 0.001);
    const zs = [...new Set([0, cm(floor.depth - d), ...floor.rooms.flatMap((r) => [cm(r.z + r.d), cm(r.z - d)])])].filter((z) => z >= 0 && z + d <= floor.depth + 0.001);
    const ways = (floor.pieces ?? []).filter((p) => FURNITURE[p.kind]?.way).map((p) => footprint(p, FURNITURE[p.kind]));
    const meets = (a, b) => Math.min(a.x2, b.x2) - Math.max(a.x1, b.x1) > 0.01 && Math.min(a.z2, b.z2) - Math.max(a.z1, b.z1) > 0.01;
    let best = null;
    for (const x of xs) for (const z of zs) {
        const at = { x1: x, z1: z, x2: x + w, z2: z + d };
        if (floor.rooms.some((r) => meets(at, { x1: r.x, z1: r.z, x2: r.x + r.w, z2: r.z + r.d })) || ways.some((o) => meets(at, o))) continue;
        const far = Math.hypot(x + w / 2 - near_.x, z + d / 2 - near_.z);
        if (!best || far < best.far) best = { x, z, far };
    }
    return best && { x: best.x, z: best.z };
}

// --------------------------------------------------------------------------------------------------------------- doors

/** The side of a room a point is nearest to, and how far along it that is. */
export function wallAt(room, x, z, sides = SIDES) {
    const off = (side) => Math.abs((alongX(side) ? z : x) - lineOf(room, side)) + Math.max(0, alongX(side) ? Math.max(room.x - x, x - room.x - room.w) : Math.max(room.z - z, z - room.z - room.d));
    const side = sides.reduce((a, b) => (off(b) < off(a) ? b : a));
    return { side, at: cm(alongX(side) ? x - room.x : z - room.z), far: off(side) };
}

export function changeDoor(layout, id, fields) {
    const { room, n } = find(layout, id);
    return withRoom(layout, room.id, (r) => ({ ...r, doors: r.doors.map((d, k) => (k === n ? keptIn(r, mended(d, { ...fields, ...(fields.at === undefined ? {} : { at: cm(fields.at) }) })) : d)) }));
}

/** Another door; without a word where, in the middle of the longest wall that stands. */
export function addDoor(layout, roomId, { side, at, width = 1, leaf } = {}) {
    const { room } = find(layout, roomId);
    const on = side ?? [...SIDES].sort((a, b) => longOf(room, b) - longOf(room, a)).find((s) => wallOf(room, s) !== 'open') ?? 's';
    const door = keptIn(room, { side: on, at: grid(at ?? longOf(room, on) / 2), width, ...(leaf === undefined ? {} : { leaf }) });
    return { id: `${roomId}/${(room.doors?.length ?? 0) + 1}`, layout: withRoom(layout, roomId, (r) => ({ ...r, doors: [...(r.doors ?? []), door] })) };
}

export function removeDoor(layout, id) {
    const { room, n } = find(layout, id);
    return withRoom(layout, room.id, (r) => ({ ...r, doors: r.doors.filter((_, k) => k !== n) }));
}

// -------------------------------------------------------------------------------------------------------------- floors

/** Another floor with the outline of the house and its lift where it is on the others; `like`: a floor whose rooms and furniture it takes as well. */
export function addFloor(layout, { at = layout.floors.length, like = null, names = null } = {}, random = Math.random) {
    const taken = { floors: [{ id: '', rooms: [], pieces: [...idsOf(layout)].map((id) => ({ id })) }] };
    const next = () => { const id = newId(taken, random); taken.floors[0].pieces.push({ id }); return id; };
    const from = layout.floors.find((f) => f.id === like) ?? null;
    const base = from ?? layout.floors[0];
    const lift = (from ? [from, ...layout.floors] : layout.floors).flatMap((f) => f.pieces ?? []).find((p) => p.kind === 'lift');
    const own = (p) => ({ ...p, id: next() });
    const pieces = (from?.pieces ?? []).filter((p) => !FURNITURE[p.kind]?.way);
    const floor = {
        id: next(), label: names?.en ?? names?.ar ?? '', width: base.width, depth: base.depth, ...(base.cut === undefined ? {} : { cut: base.cut }), ...(names ? { names } : {}),
        rooms: (from?.rooms ?? []).map(({ department: _, ...r }) => ({ ...r, id: next(), pieces: (r.pieces ?? []).map(own) })),
        pieces: [...(lift ? [own(lift)] : liftFor(base).map(own)), ...pieces.map(own)],
    };
    const floors = [...layout.floors];
    floors.splice(Math.min(floors.length, Math.max(1, at)), 0, floor); // the ground floor has the entrance and stays below
    return { id: floor.id, layout: { ...layout, floors } };
}
/** A house of one floor has no lift yet: at the back, where most room is. */
const liftFor = (floor) => {
    const [w, d] = [FURNITURE.lift.w, FURNITURE.lift.d];
    const spot = placeForRoom(floor, w, d + 1.4, { x: floor.width / 2, z: 0 });
    return [{ kind: 'lift', x: cm((spot?.x ?? floor.width / 2) + w / 2), z: cm((spot?.z ?? 0) + d / 2 + 0.1) }];
};

export const removeFloor = (layout, id) => ({ ...layout, floors: layout.floors.filter((f) => f.id !== id) });

/** A floor goes to another height. The ground floor, with the entrance, stays below. */
export function moveFloor(layout, id, to) {
    const from = layout.floors.findIndex((f) => f.id === id);
    const at = Math.min(layout.floors.length - 1, Math.max(1, to));
    if (from < 1 || from === at) return layout;
    const floors = [...layout.floors];
    floors.splice(at, 0, ...floors.splice(from, 1));
    return { ...layout, floors };
}

export const changeFloor = (layout, id, fields) => withFloor(layout, id, (f) => mended(f, fields));

/** Is this footprint within a room, and clear of the corners that are cut off? Only to look for a place; whether it may stand there says the law. */
export function fits(floor, room, at) {
    const box = room ? { x1: room.x, z1: room.z, x2: room.x + room.w, z2: room.z + room.d } : { x1: 0, z1: 0, x2: floor.width, z2: floor.depth };
    if (at.x1 < box.x1 || at.z1 < box.z1 || at.x2 > box.x2 || at.z2 > box.z2) return false;
    const corners = [[at.x1, at.z1], [at.x2, at.z1], [at.x2, at.z2], [at.x1, at.z2]];
    return [room?.outline, floor.outline].filter(Boolean).every((o) => corners.every(([x, z]) => within(o, x, z)));
}

/** The outline of the whole house, the same on every floor. It grows and shrinks at the right and in front; the entrance and what stands beside it stay at the front. */
export function changeHouse(layout, { width, depth, cut }) {
    return {
        ...layout,
        floors: layout.floors.map((f) => {
            const by = depth === undefined ? 0 : cm(depth - f.depth);
            return {
                ...f, ...(width === undefined ? {} : { width: cm(width) }), ...(depth === undefined ? {} : { depth: cm(depth) }), ...(cut === undefined ? {} : { cut: cm(cut) }),
                ...(by && f.pieces ? { pieces: f.pieces.map((p) => (f.depth - p.z < 1 ? { ...p, z: cm(p.z + by) } : p)) } : {}),
            };
        }),
    };
}
