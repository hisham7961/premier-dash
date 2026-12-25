/** For the tests of this folder: a stage and people without graphics that write down what they are told, and invented offices. */
import { createMotion } from './index.js';
import { BODY, isFree, readPlan } from '../plan.js';
import { POSTURES } from '../contract.js';
import { seeded } from './random.js';

export const settle = async () => { for (let i = 0; i < 6; i++) await Promise.resolve(); };

/** `people`: a cast with real bodies (`bodies.mjs`) in the place of those that only write down what they are told. */
export function openMotion(layout, { motion = 'full', shown = null, people = null, px = 100, all = null } = {}) {
    const told = { doors: new Map(), lifts: new Map(), chairs: new Map(), marks: new Map(), busy: new Set(), acts: new Map(), looks: new Map(), held: new Map(), work: new Set(), meeting: new Set(), log: [], ready: 0, freed: 0 };
    const world = readPlan(layout);
    let floor = shown ?? world.floors[0].id;
    const stage = {
        group: () => ({ add() {} }), invalidate() {}, seen: () => ({ seen: true, px }), ...(all ? { shown: all } : {}),
        busy(key, yes) { if (yes) told.busy.add(key); else told.busy.delete(key); },
        mark(id, what) { if (what) told.marks.set(id, what); else told.marks.delete(id); },
        door(id, open) { told.doors.set(id, open); }, lift(id, open) { told.lifts.set(id, open); },
        chair(id, at) { if (at) told.chairs.set(id, { ...at }); else told.chairs.delete(id); },
        work(id, yes) { if (yes) told.work.add(id); else told.work.delete(id); }, meeting(id, yes) { if (yes) told.meeting.add(id); else told.meeting.delete(id); },
        view: { floor: () => floor },
    };
    let now = 0;
    const cast = {
        async puppet() {
            const object = { userData: {}, visible: true, position: { set() {} }, rotation: {} };
            return {
                object, pace: 1.25, turnPace: 95,
                act(action, { speed } = {}) { const { figure } = object.userData; if (!told.acts.has(figure)) told.acts.set(figure, []); told.acts.get(figure).push({ at: now, action, speed }); return { length: ['sit_down', 'stand_up'].includes(action) ? 1.4 : Infinity }; },
                sitting() {}, voice(v) { told.log.push(['voice', object.userData.figure, v]); }, wear(l) { told.log.push(['wear', object.userData.figure, l]); }, update() {}, fade() {}, hold(thing) { told.held.set(object.userData.figure, thing); },
                look(at) { told.looks.set(object.userData.figure, at ? { ...at } : null); }, free() { told.freed += 1; },
            };
        },
    };
    const m = createMotion({ stage, cast: people ?? cast, motion, onReady: () => { told.ready += 1; } });
    m.setWorld(world);
    return {
        m, told, world, layout,
        show(id) { floor = id; },
        get shown() { return floor; },
        async figures(list) { const p = m.setFigures(list); await settle(); return p; },
        /** Runs on for some seconds; `each(places, now)` after every picture. */
        run(seconds, each = null, dt = 1 / 60) { const end = now + seconds; while (now < end - 1e-9) { m.update(dt); now += dt; each?.(m.places(), now); } },
        /** Runs until everybody stands or sits where he belongs. @returns the seconds it took, or Infinity */
        until(list, most, each = null, dt = 1 / 60) {
            const begin = now;
            while (now - begin < most) { m.update(dt); now += dt; each?.(m.places(), now); if (list.every((f) => m.places().get(f.id)?.settled)) return now - begin; }
            return Infinity;
        },
        get now() { return now; },
    };
}

/** Watches what may never be: through a wall, into another, further than a pace allows. Collects what it sees. */
export function watch(office, { pace = 1.25 } = {}) {
    const last = new Map();
    const seen = { wall: [], together: [], jump: [], nearest: Infinity, moved: new Map(), turns: 0 };
    let before = office.now;
    const floors = new Map(office.world.floors.map((f) => [f.id, f]));
    const chair = [...office.world.seats.values()].filter((s) => ['rest', 'lift'].includes(s.kind));
    const inWay = [...office.world.pieces.values()].filter((p) => p.kind === 'lift' || p.kind === 'entrance');
    seen.each = (places, now) => {
        const dt = now - before;
        before = now;
        const all = [...places.entries()];
        for (const id of last.keys()) if (!places.has(id)) last.delete(id);
        for (const [id, p] of all) {
            const was = last.get(id);
            if (was && was.floor === p.floor) {
                const far = Math.hypot(p.x - was.x, p.z - was.z);
                if (far > pace * 1.25 * (p.floor === office.shown ? dt : Math.max(dt, 0.12)) + 0.002) seen.jump.push(`${id} ${far.toFixed(3)} m in one picture at ${now.toFixed(1)}`);
                if (far > 0) seen.moved.set(id, (seen.moved.get(id) ?? 0) + far);
            }
            last.set(id, { floor: p.floor, x: p.x, z: p.z });
            const soft = chair.some((s) => s.floor === p.floor && Math.hypot(s.x - p.x, s.z - p.z) < 1) || inWay.some((w) => w.floor === p.floor && Math.hypot(w.x - p.x, w.z - p.z) < 1.35);
            if (!soft && !clear(floors.get(p.floor), p.x, p.z, BODY - 0.07)) seen.wall.push(`${id} at ${p.x.toFixed(2)}, ${p.z.toFixed(2)} at ${now.toFixed(1)}`);
        }
        for (let i = 0; i < all.length; i++) for (let j = i + 1; j < all.length; j++) {
            const [a, b] = [all[i][1], all[j][1]];
            if (a.floor !== b.floor) continue;
            const far = Math.hypot(a.x - b.x, a.z - b.z);
            seen.nearest = Math.min(seen.nearest, far);
            if (far < 0.4) seen.together.push(`${all[i][0]} and ${all[j][0]} ${far.toFixed(2)} m at ${now.toFixed(1)}`);
        }
    };
    return seen;
}

/** Is a round body of this radius free of walls and furniture here? Worked out from the plan, not from the grid. */
export function clear(floor, x, z, radius) {
    if (!isFree(floor, x, z, 0)) return false;
    const off = (b) => Math.hypot(Math.max(b.x1 - x, 0, x - b.x2), Math.max(b.z1 - z, 0, z - b.z2)) >= radius;
    if (!floor.blocks.every(off)) return false;
    return floor.walls.every((w) => off({ x1: Math.min(w.x1, w.x2) - (w.axis === 'z' ? w.thick / 2 : 0), x2: Math.max(w.x1, w.x2) + (w.axis === 'z' ? w.thick / 2 : 0), z1: Math.min(w.z1, w.z2) - (w.axis === 'x' ? w.thick / 2 : 0), z2: Math.max(w.z1, w.z2) + (w.axis === 'x' ? w.thick / 2 : 0) }));
}

/** `count` people at places drawn from a seed, no place twice. */
export function peopled(world, count, seed, { floors = null, begin = 0 } = {}) {
    const random = seeded(seed);
    const seats = [...world.seats.values()].filter((s) => s.room && !['lift', 'entry'].includes(s.kind) && (!floors || floors.includes(s.floor)));
    const postures = Object.keys(POSTURES).filter((p) => p !== 'away');
    const list = [];
    while (list.length < count && seats.length) {
        const [seat] = seats.splice(Math.floor(random() * seats.length), 1);
        const may = postures.filter((p) => POSTURES[p].includes(seat.kind));
        list.push({ id: `d${begin + list.length + 1}`, being: 'ai', room: seat.room, seat: seat.id, posture: may[Math.floor(random() * may.length)], mark: 'busy' });
    }
    return list;
}

const KINDS = [
    (id, w, d) => ({ kind: 'open', pieces: Array.from({ length: Math.max(1, Math.floor((w - 1) / 2.3)) * 2 }, (_, n) => ({ id: `${id}.d${n}`, kind: 'desk', x: 1.5 + Math.floor(n / 2) * 2.3, z: n % 2 ? d - 2.6 : 1.7, turn: n % 3 === 0 ? 180 : 0 })) }),
    (id, w, d) => ({ kind: 'meeting', pieces: [{ id: `${id}.t`, kind: w > 7.4 ? 'table_12' : 'table_8', x: w / 2, z: d / 2 }] }),
    (id, w, d) => ({ kind: 'meeting', pieces: [{ id: `${id}.t`, kind: 'table_round_4', x: w / 2, z: d / 2 }, { id: `${id}.r`, kind: 'review_wall', x: 0.2, z: d / 2, turn: 90 }] }),
    (id, w, d) => ({ kind: 'lounge', pieces: [{ id: `${id}.s`, kind: 'sofa', x: w / 2, z: d / 2 - 1.2 }, { id: `${id}.a`, kind: 'armchair', x: w / 2, z: d / 2 + 1.2, turn: 180 }, { id: `${id}.p`, kind: 'plant_tall', x: w - 0.5, z: 0.5 }] }),
    (id, w) => ({ kind: 'executive', pieces: [{ id: `${id}.d`, kind: 'executive_desk', x: w / 2, z: 2.1 }] }),
];

/** An office of rooms of any size on both sides of a corridor, drawn from a seed; now and then a door between two rooms. */
export function randomLayout(seed) {
    const random = seeded(seed);
    const between = (a, b) => a + random() * (b - a);
    const floors = Array.from({ length: 1 + Math.floor(random() * 2.4) }, (_, level) => {
        const lane = between(1.9, 3);
        const depth = between(5.2, 7);
        const rooms = [];
        const widths = [0, 0];
        for (const row of [0, 1]) for (let n = 0; n < 2 + Math.floor(random() * 3); n++) {
            const w = between(5, 9);
            const id = `f${level}.${row}${n}`;
            const { kind, pieces } = KINDS[Math.floor(random() * KINDS.length)](id, w, depth);
            const [x, z] = [widths[row], row ? depth + lane : 0];
            const side = row ? 'n' : 's';
            const doors = [{ side, at: between(1, w - 1), width: between(0.95, 1.8) }];
            if (n && random() < 0.3) doors.push({ side: 'w', at: between(1, depth - 1), width: 1 });
            rooms.push({ id, label: id, kind, x, z, w, d: depth, doors, walls: { [side]: random() < 0.5 ? 'glass' : 'solid' }, pieces: pieces.map((p) => ({ ...p, x: p.x + x, z: p.z + z })) });
            widths[row] += w;
        }
        const width = Math.max(...widths) + 2.6;
        const pieces = [{ id: `f${level}.lift`, kind: 'lift', x: width - 1.1, z: depth + lane / 2, turn: 270 }];
        if (!level) pieces.push({ id: 'in', kind: 'entrance', x: 0.2, z: depth + lane / 2, turn: 90 });
        return { id: `f${level}`, label: `f${level}`, width, depth: 2 * depth + lane, rooms, pieces };
    });
    return { id: seed, version: 1, floors };
}
