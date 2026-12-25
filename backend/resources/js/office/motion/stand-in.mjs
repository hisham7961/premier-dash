/** For the tests of this folder: a stage and people without graphics that write down what they are told, and invented offices. */
import { createMotion } from './index.js';
import { BODY, isFree, readPlan } from '../plan.js';
import { POSTURES } from '../contract.js';
import { seeded } from './random.js';

export const settle = async () => { for (let i = 0; i < 6; i++) await Promise.resolve(); };

export function openMotion(layout, { motion = 'full', shown = null } = {}) {
    const told = { doors: new Map(), lifts: new Map(), chairs: new Map(), marks: new Map(), busy: new Set(), acts: new Map(), looks: new Map(), log: [], ready: 0, freed: 0 };
    const world = readPlan(layout);
    let floor = shown ?? world.floors[0].id;
    const stage = {
        group: () => ({ add() {} }), invalidate() {}, seen: () => ({ seen: true, px: 100 }),
        busy(key, yes) { if (yes) told.busy.add(key); else told.busy.delete(key); },
        mark(id, what) { if (what) told.marks.set(id, what); else told.marks.delete(id); },
        door(id, open) { told.doors.set(id, open); }, lift(id, open) { told.lifts.set(id, open); },
        chair(id, at) { if (at) told.chairs.set(id, { ...at }); else told.chairs.delete(id); },
        view: { floor: () => floor },
    };
    let now = 0;
    const cast = {
        async puppet() {
            const name = { id: null };
            const object = { userData: {}, visible: true, position: { set() {} }, rotation: {} };
            return {
                object, pace: 1.25, turnPace: 200,
                act(action, { speed } = {}) { const { figure } = object.userData; if (!told.acts.has(figure)) told.acts.set(figure, []); told.acts.get(figure).push({ at: now, action, speed }); return { length: ['sit_down', 'stand_up'].includes(action) ? 1.4 : Infinity }; },
                sitting() {}, voice(v) { told.log.push(['voice', object.userData.figure, v]); }, wear(l) { told.log.push(['wear', object.userData.figure, l]); }, update() {}, fade() {},
                look(at) { told.looks.set(object.userData.figure, at ? { ...at } : null); }, free() { told.freed += 1; }, name,
            };
        },
    };
    const m = createMotion({ stage, cast, motion, onReady: () => { told.ready += 1; } });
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
