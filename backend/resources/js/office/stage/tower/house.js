/**
 * The house around the floors, in numbers: outline, slabs, the blade of stone, the roof, the way in, the garden. From a
 * pavilion of one floor to twelve. No graphics here, so it can be tested.
 */
import { STOREY } from '../../plan.js';
import { seedOf } from '../dress.js';

export const MOST = 12; // floors a house can have
export const OUT = { glass: 0.34, slab: 1.0, roof: 1.9, plinth: 3.6 }; // metres beyond the outline of the floors
export const CEILING = 2.7; // over the floor; the walls inside end at 2.6
export const SLAB = 0.42;
export const GROUND = -1.02; // the street; the ground floor lies three steps above it

export const STONES = ['warm', 'grey', 'white'];
export const WOODS = ['walnut', 'oak'];
export const ACCENTS = ['brass', 'teal', 'navy'];

/** What a building is made of: what is said of it, and the rest from the seed of its name, the same every day. */
export function characterOf(id, said = {}) {
    const seed = seedOf(`${id}/house`);
    const one = (list, value, shift) => (list.includes(value) ? value : list[(seed >>> shift) % list.length]);
    return { stone: one(STONES, said?.stone, 3), wood: one(WOODS, said?.wood, 11), accent: one(ACCENTS, said?.accent, 19) };
}

/** The radius of the round corners that go around corners cut by `cut` metres. */
export const roundOf = (cut) => (cut > 0 ? cut * 1.35 : 0.3);

/** The outline of the house `out` metres beyond the floors, counter-clockwise seen from above: points, where they look, and how far along the line they are. */
export function outline({ width, depth, cut }, out, steps = 8) {
    const r = roundOf(cut) + out;
    const [x1, z1, x2, z2] = [-out, -out, width + out, depth + out];
    const points = [];
    for (const [cx, cz, from] of [[x2 - r, z2 - r, 0], [x2 - r, z1 + r, 90], [x1 + r, z1 + r, 180], [x1 + r, z2 - r, 270]]) {
        for (let k = 0; k <= steps; k++) {
            const a = ((from + (90 * k) / steps) * Math.PI) / 180;
            const [nx, nz] = [Math.sin(a), Math.cos(a)];
            points.push({ x: cx + nx * r, z: cz + nz * r, nx, nz });
        }
    }
    let s = 0;
    points.forEach((p, n) => { const before = points[n - 1]; if (before) s += Math.hypot(p.x - before.x, p.z - before.z); p.s = s; });
    return points;
}

/** How far a point is beyond the outline of the floors; inside it is negative. */
export function beyond({ width, depth, cut }, x, z) {
    const r = roundOf(cut);
    const dx = Math.abs(x - width / 2) - width / 2 + r;
    const dz = Math.abs(z - depth / 2) - depth / 2 + r;
    return Math.hypot(Math.max(dx, 0), Math.max(dz, 0)) + Math.min(Math.max(dx, dz), 0) - r;
}

/** Points in even steps along a closed outline, for posts: `{x, z, nx, nz}`. */
export function along(points, each, from = 0) {
    const first = points[0];
    const line = [...points, { ...first, s: points.at(-1).s + Math.hypot(first.x - points.at(-1).x, first.z - points.at(-1).z) }];
    const long = line.at(-1).s;
    const count = Math.max(4, Math.round(long / each));
    const out = [];
    let i = 0;
    for (let k = 0; k < count; k++) {
        const s = ((k + from) * long) / count;
        while (i < line.length - 2 && line[i + 1].s < s) i += 1;
        const [a, b] = [line[i], line[i + 1]];
        const t = b.s > a.s ? (s - a.s) / (b.s - a.s) : 0;
        const [nx, nz] = [a.nx + (b.nx - a.nx) * t, a.nz + (b.nz - a.nz) * t];
        const n = Math.hypot(nx, nz) || 1;
        out.push({ x: a.x + (b.x - a.x) * t, z: a.z + (b.z - a.z) * t, nx: nx / n, nz: nz / n });
    }
    return out;
}

/** So high that it is seen from the street over the edge of the roof. */
export const crownOf = (house) => 1.7 + Math.min(4, house.floors * 0.42);

/** The glass room that stands at one place on every floor: where most meeting rooms lie one above the other, nearest the middle. */
export function lanternOf(world) {
    const tables = world.floors.flatMap((f) => f.rooms.filter((r) => r.kind === 'meeting' || r.kind === 'board').map((r) => ({ floor: f.index, room: r.id, x: r.x + r.w / 2, z: r.z + r.d / 2, w: r.w, d: r.d, cut: r.cut ?? 0 })));
    if (!tables.length) return null;
    const [mx, mz] = [Math.max(...world.floors.map((f) => f.width)) / 2, Math.max(...world.floors.map((f) => f.depth)) / 2];
    const one = (a, b) => Math.abs(a.x - b.x) < 1 && Math.abs(a.z - b.z) < 1;
    const worth = (t) => tables.filter((o) => one(o, t)).length * 10 + (t.cut ? 5 : 0) - Math.hypot(t.x - mx, t.z - mz) * 0.5;
    const best = tables.reduce((a, b) => (worth(b) > worth(a) + 1e-9 ? b : a));
    if (Math.hypot(best.x - mx, best.z - mz) > Math.min(mx, mz) * 0.75) return null; // not the heart of the house
    return { x: best.x, z: best.z, w: best.w, d: best.d, cut: best.cut || Math.min(best.w, best.d) * 0.29, rooms: tables.filter((t) => one(t, best)).map((t) => ({ floor: t.floor, room: t.room })) };
}

/**
 * @param {{id: string, floors: {id: string, width: number, depth: number, cut?: number, index: number}[]}} world a reading of `plan.js`
 * @returns the house: `{width, depth, cut, floors, top, roof, core, sign, door, trees, hedges, pool, character, lantern}`
 */
export function houseOf(world, character) {
    const floors = world.floors.length;
    const width = Math.max(...world.floors.map((f) => f.width));
    const depth = Math.max(...world.floors.map((f) => f.depth));
    const cut = Math.min(...world.floors.map((f) => f.cut ?? 0));
    const top = floors * STOREY; // the upper face of the roof
    const house = { width, depth, cut, floors, top, character: characterOf(world.id, character) };
    // One or two floors: a long wall the house leans against. From three on: a blade that stands above the roof.
    const flat = floors <= 2;
    house.core = flat
        ? { x1: -6.9, x2: -0.75, z1: depth - 1.4, z2: depth + 0.5, top: top + (floors === 1 ? 0.95 : 0.7), flat }
        : { x1: -5.1, x2: -0.75, z1: depth * 0.42, z2: depth + 2.9, top: top + 1.5 + floors * 0.12, flat };
    const core = house.core;
    const wide = core.x2 - core.x1;
    house.sign = flat
        ? { x: core.x1 + 0.7, y: Math.min(core.top - 1.9, 1.6 + (floors - 1) * 1.7), z: core.z2, w: wide - 1.3, mark: 1.35, flat }
        : { x: (core.x1 + core.x2) / 2, y: core.top - 2.6 - floors * 0.16, z: core.z2, w: wide - 1.1, mark: Math.min(2.3, 1.35 + floors * 0.12), flat };
    // The way in: where the plan has it. A door on the front gets the portal and the wide steps, another its own.
    const ground = world.floors[0];
    const entry = (ground.pieces ?? []).find((p) => p.kind === 'entrance');
    const gap = entry ? { n: entry.z, s: depth - entry.z, w: entry.x, e: width - entry.x } : { s: 0 };
    const side = Object.keys(gap).reduce((a, b) => (gap[b] < gap[a] ? b : a));
    house.door = { side, at: entry ? (side === 'n' || side === 's' ? entry.x : entry.z) : width / 2, width: Math.max(2.4, (entry?.w ?? 1.8) + 0.8) };
    house.lantern = lanternOf(world);
    const front = depth + OUT.plinth;
    const way = side === 's' ? house.door.at : width / 2;
    const pool = { x1: way + 4.6, x2: width + 1.2, z1: front + 1.5, z2: front + 6.2 };
    house.pool = pool.x2 - pool.x1 > 5 ? pool : null;
    house.trees = [
        flat ? { x: core.x1 - 2.2, z: depth - 3.2, high: 5.4 } : { x: -7.4, z: front + 2.4, high: 5.6 }, { x: width + 6.4, z: front + 0.4, high: 6.6 }, { x: width + 8.2, z: depth * 0.42, high: 5.8 }, { x: -12.6, z: depth * 0.6, high: 6.4 },
        // before a low house nothing stands between the street and the name: its trees look over the stone from behind
        ...(flat ? [{ x: core.x1 + 1.9, z: depth - 4.8, high: core.top + 2.3 }] : way > 9 ? [{ x: Math.max(1.5, way - 9.4), z: front + 3, high: 4.5 }] : []),
    ].map((t, n) => ({ ...t, seed: seedOf(`${world.id}/tree${n}`) }));
    house.hedges = [
        { x1: -0.2, x2: way - 3.6, z1: front + 1.1, z2: front + 1.8 }, { x1: -11.5, x2: -6.6, z1: front - 1.4, z2: front - 0.6 }, { x1: width + 4.5, x2: width + 5.3, z1: depth * 0.2, z2: front - 1 },
    ].filter((h) => h.x2 - h.x1 > 0.6);
    return house;
}

/** The floor a height belongs to, from the ceiling below it to its own; outside of all: null. */
export function floorAt(house, y) {
    const k = Math.floor((y + SLAB) / STOREY);
    return k >= 0 && k < house.floors && y >= -SLAB ? k : null;
}

/** Which floor a look meets, from `from` along `way`: where it first enters the body of glass. `null`: it passes by. */
export function floorUnder(house, from, way) {
    const o = OUT.slab;
    let [near, far] = [0, Infinity];
    for (const [key, low, high] of [['x', -o, house.width + o], ['y', -SLAB, house.top], ['z', -o, house.depth + o]]) {
        if (Math.abs(way[key]) < 1e-9) { if (from[key] < low || from[key] > high) return null; continue; }
        const [a, b] = [(low - from[key]) / way[key], (high - from[key]) / way[key]];
        near = Math.max(near, Math.min(a, b));
        far = Math.min(far, Math.max(a, b));
    }
    if (near > far) return null;
    return floorAt(house, Math.min(house.top - SLAB - 0.01, Math.max(-SLAB + 0.01, from.y + way.y * near)));
}
