/**
 * The light of a floor, reckoned once and kept as a small picture seen from above, which every material of the floor
 * reads: the warm light of the lamps at the height of the floor (red) and of a table (alpha), how open it lies (green,
 * less along the walls) and the daylight below its windows (blue). The light of a lamp falls off with its distance and
 * ends at what is not glass. A lamp that burns only while somebody works or a meeting is held is kept by itself and is
 * added when that is told. Plain numbers, so it can be tested; `mapOf` makes the picture.
 */
import { DataTexture, LinearFilter, NoColorSpace, RGBAFormat, UnsignedByteType } from 'three';
import { FURNITURE, turned, within } from '../plan.js';

const PIXELS = 11; // for a metre
const RIM = 1; // metres around the floor
export const MOST = 2.2; // the light that is written as full
const LAYERS = [0.1, 1.25]; // at these heights

/**
 * What brings light with it: `[x, y, z, how strong, how far, halo]` in the measure of the piece, the halo as its radius in metres (0: none is seen).
 * `when`: always, or only while somebody works at its first place, or while a meeting is held in its room; a seventh word says it of one lamp alone.
 */
const LAMPS = {
    desk: { when: 'work', at: [[0, 1.05, -0.15, 0.75, 1.7, 0]] },
    executive_desk: { when: 'work', at: [[-0.78, 1.18, 0.1, 1.15, 2.4, 0.42]] },
    reception_desk: { at: [[0, 0.95, 0.75, 0.6, 1.9, 0], [0.9, 1.35, 0.15, 0.7, 1.8, 0.34, 'work']] }, // the light under its edge is of the house, the lamp of who sits there
    table_round_6: { when: 'meeting', at: [[0, 2.1, 0, 2.3, 4.2, 0]] }, table_oval_10: { when: 'meeting', at: [[-1, 2.1, 0, 1.7, 4.2, 0], [1, 2.1, 0, 1.7, 4.2, 0]] },
    table_oval_14: { when: 'meeting', at: [[-1.7, 2.1, 0, 1.5, 4.2, 0], [0, 2.1, 0, 1.5, 4.2, 0], [1.7, 2.1, 0, 1.5, 4.2, 0]] },
    table_8: { when: 'meeting', at: [[0, 2.1, 0, 1.9, 3.8, 0]] }, table_12: { when: 'meeting', at: [[-1.3, 2.1, 0, 1.6, 4, 0], [1.3, 2.1, 0, 1.6, 4, 0]] },
    table_round_4: { at: [[0, 2, 0, 0.6, 2.2, 0]] }, model_table: { at: [[0, 1.9, 0, 0.8, 2, 0]] },
    floor_lamp: { at: [[0, 1.42, 0, 1.3, 3.1, 0.62]] }, side_table: { at: [[0, 0.92, 0, 0.95, 2.4, 0.46]] }, credenza: { at: [[0.62, 1.16, 0, 0.8, 2.2, 0.44]] }, ledger_shelf: { at: [[0.66, 1.5, 0, 0.8, 2.2, 0.42]] },
    wall_lamp: { at: [[0, 1.74, 0.1, 0.95, 2.7, 0.5]] }, picture: { at: [[0, 1.75, 0.3, 0.45, 1.7, 0]] }, green_wall: { at: [[0, 1.9, 0.45, 0.55, 2, 0]] }, relief: { at: [[0, 1.8, 0.3, 0.45, 1.7, 0]] }, swatches: { at: [[0, 1.8, 0.35, 0.5, 1.8, 0]] }, plan_board: { at: [[0, 1.8, 0.35, 0.45, 1.8, 0]] },
    wall_screen: { when: 'meeting', at: [[0, 1.4, 0.3, 0.5, 2, 0]] },
    bookshelf: { at: [[0, 1.35, 0.35, 0.65, 1.9, 0]] }, law_shelf: { at: [[0, 1.35, 0.35, 0.65, 1.9, 0]] }, binder_shelf: { at: [[0, 1.35, 0.35, 0.5, 1.8, 0]] }, product_shelf: { at: [[0, 1.35, 0.35, 0.7, 1.9, 0]] },
    coffee_bar: { at: [[0, 1.5, 0.35, 0.8, 2.2, 0]] }, lift: { at: [[0, 2.1, 1.3, 0.8, 2.4, 0]] }, entrance: { at: [[-1.35, 1.75, 0.1, 0.9, 3, 0], [1.35, 1.75, 0.1, 0.9, 3, 0]] },
};
const IN_MEETING = new Set(['wall_lamp', 'picture']); // in a room of glass even these wait for a meeting

export function planOf(floor) {
    return { x: -RIM, z: -RIM, w: floor.width + 2 * RIM, d: floor.depth + 2 * RIM };
}

/** Every lamp of a floor: `{x, y, z, strong, far, halo, when, key}`, where `key` is the seat or the room it burns for. */
export function lampsOf(floor) {
    const out = [];
    const meets = new Set(floor.rooms.filter((r) => r.kind === 'meeting').map((r) => r.id));
    for (const p of floor.pieces) {
        const lamp = LAMPS[p.kind];
        if (!lamp) continue;
        const whole = meets.has(p.room) && IN_MEETING.has(p.kind) ? 'meeting' : lamp.when ?? 'always';
        for (const [x, y, z, strong, far, halo, when = whole] of lamp.at) {
            const at = turned(x, z, p.turn);
            out.push({
                x: p.x + at.x, y, z: p.z + at.z, strong, far, halo, when, key: when === 'work' ? `${p.id}:1` : when === 'meeting' ? p.room : null,
                ...(FURNITURE[p.kind].wall && !within(floor.outline, p.x - Math.sin((p.turn * Math.PI) / 180) * 0.6, p.z - Math.cos((p.turn * Math.PI) / 180) * 0.6) ? { hangs: turned(0, 1, p.turn) } : {}),
            });
        }
    }
    // a quiet light from above in the middle of a room, so that no corner of the house is lost in the evening
    for (const r of floor.rooms) if (r.kind !== 'meeting') out.push({ x: r.x + r.w / 2, y: 2.6, z: r.z + r.d * 0.6, strong: 0.5, far: 3, halo: 0, when: 'always', key: null });
    // the ways between the rooms: small lights far enough apart that it is darker between them, where there is no room
    const free = (x, z) => within(floor.outline, x, z, 0.4) && !floor.rooms.some((r) => within(r.outline, x, z, -0.3)) && !floor.blocks.some((b) => x > b.x1 && x < b.x2 && z > b.z1 && z < b.z2);
    const step = 3.1;
    for (let z = floor.depth - 0.9; z > 0; z -= step) for (let x = 0.7 + ((floor.width - 1.4) % step) / 2; x < floor.width; x += step) if (free(x, z)) out.push({ x, y: 2.5, z, strong: 2.1, far: 2.3, tight: true, halo: 0, when: 'always', key: null });
    return out;
}

/** Does the straight line between two points cross this wall? */
function crosses(ax, az, bx, bz, w) {
    const side = (px, pz, qx, qz, rx, rz) => (qx - px) * (rz - pz) - (qz - pz) * (rx - px);
    return side(w.x1, w.z1, w.x2, w.z2, ax, az) * side(w.x1, w.z1, w.x2, w.z2, bx, bz) < 0 && side(ax, az, bx, bz, w.x1, w.z1) * side(ax, az, bx, bz, w.x2, w.z2) < 0;
}

const WIDE = [[-0.05, -0.2], [0.2, -0.05], [0.05, 0.2], [-0.2, 0.05]];
/** The walls that can throw a shade in the light of a lamp. */
const beside = (lamp, floor) => floor.walls.filter((o) => o.kind !== 'glass' && lamp.y < o.high + 0.2 && Math.max(o.x1, o.x2) > lamp.x - lamp.far && Math.min(o.x1, o.x2) < lamp.x + lamp.far && Math.max(o.z1, o.z2) > lamp.z - lamp.far && Math.min(o.z1, o.z2) < lamp.z + lamp.far);
/** All that the light of a lamp depends on, as a word. */
const sameLight = (lamp, floor) => [lamp.x, lamp.y, lamp.z, lamp.strong, lamp.far, lamp.tight ? 1 : 0, ...beside(lamp, floor).flatMap((o) => [o.x1, o.z1, o.x2, o.z2])].join();
/** The light of one lamp on its part of the floor, at both heights. */
export function patchOf(lamp, floor, plan, wide, deep) {
    const [px, pz] = [(lamp.x - plan.x) * (wide / plan.w), (lamp.z - plan.z) * (deep / plan.d)];
    const reach = Math.ceil(lamp.far * PIXELS);
    const [i1, j1] = [Math.max(0, Math.floor(px) - reach), Math.max(0, Math.floor(pz) - reach)];
    const [i2, j2] = [Math.min(wide, Math.ceil(px) + reach), Math.min(deep, Math.ceil(pz) + reach)];
    const w = Math.max(0, i2 - i1);
    const light = new Float32Array(w * Math.max(0, j2 - j1) * 2);
    const walls = beside(lamp, floor);
    for (let j = j1; j < j2; j++) for (let i = i1; i < i2; i++) {
        const [x, z] = [plan.x + ((i + 0.5) / wide) * plan.w, plan.z + ((j + 0.5) / deep) * plan.d];
        const flat = Math.hypot(x - lamp.x, z - lamp.z);
        if (flat >= lamp.far) continue;
        // a lamp is as large as a hand is wide, so the edge of a shade is soft
        const open = walls.length ? WIDE.reduce((n, [a, b]) => n + (walls.some((o) => crosses(lamp.x + a, lamp.z + b, x, z, o)) ? 0 : 0.25), 0) : 1;
        if (!open) continue;
        const end = (1 - (flat / lamp.far) ** (lamp.tight ? 1.6 : 4)) ** 2; // tight: a small light in the ceiling, a round patch below it
        LAYERS.forEach((y, k) => { light[((j - j1) * w + i - i1) * 2 + k] = (lamp.strong * end * open) / (0.75 + 0.55 * (flat * flat + (lamp.y - y) ** 2)) ** 1.35; });
    }
    return { i: i1, j: j1, w, light };
}

/**
 * The whole light of a floor in numbers. `before`: the same of the floor as it was, from which every lamp is taken that shines as
 * it did, and the shade along the walls where they stand as they stood.
 */
export function reckon(floor, windows, before = null) {
    const plan = planOf(floor);
    const [wide, deep] = [Math.ceil(plan.w * PIXELS), Math.ceil(plan.d * PIXELS)];
    const same = before && before.wide === wide && before.deep === deep ? before : null;
    const base = new Float32Array(wide * deep * 2);
    const lamps = lampsOf(floor);
    const add = (to, patch) => {
        const { light, w } = patch;
        for (let n = 0, j = patch.j; n < light.length; j++) for (let at = (j * wide + patch.i) * 2, end = n + w * 2; n < end; n++, at++) to[at] += light[n];
    };
    const own = [];
    const patches = new Map();
    for (const lamp of lamps) {
        const key = sameLight(lamp, floor);
        const patch = patches.get(key) ?? same?.patches.get(key) ?? patchOf(lamp, floor, plan, wide, deep);
        patches.set(key, patch);
        if (lamp.when === 'always') add(base, patch); else own.push({ ...patch, when: lamp.when, key: lamp.key });
    }
    const stands = JSON.stringify([floor.walls.map((o) => [o.kind, o.x1, o.z1, o.x2, o.z2]), floor.slants.map((o) => [o.kind, o.x1, o.z1, o.x2, o.z2]), windows.map((w) => [w.axis, w.at, w.from, w.to, w.inward, w.x1, w.z1, w.x2, w.z2])]);
    return { plan, wide, deep, base, rest: same?.stands === stands ? same.rest : openAndDay(floor, windows, plan, wide, deep), own, add, lamps, patches, stands };
}

/** How open the floor lies (less along its walls), and the daylight below its windows. */
function openAndDay(floor, windows, plan, wide, deep) {
    const rest = new Uint8Array(wide * deep * 2);
    const open = new Float32Array(wide * deep).fill(1);
    const day = new Float32Array(wide * deep);
    /** Every point of the picture within a box. */
    const within_ = (x1, z1, x2, z2, fn) => {
        const [i1, i2] = [Math.max(0, Math.floor(((x1 - plan.x) / plan.w) * wide - 1)), Math.min(wide, Math.ceil(((x2 - plan.x) / plan.w) * wide + 1))];
        const [j1, j2] = [Math.max(0, Math.floor(((z1 - plan.z) / plan.d) * deep - 1)), Math.min(deep, Math.ceil(((z2 - plan.z) / plan.d) * deep + 1))];
        for (let j = j1; j < j2; j++) for (let i = i1; i < i2; i++) fn(j * wide + i, plan.x + ((i + 0.5) / wide) * plan.w, plan.z + ((j + 0.5) / deep) * plan.d);
    };
    for (const o of [...floor.walls, ...floor.slants]) {
        const [far_, deep_] = [{ solid: 0.95, half: 0.5, glass: 0.22 }[o.kind], { solid: 0.52, half: 0.35, glass: 0.16 }[o.kind]];
        const [dx, dz] = [o.x2 - o.x1, o.z2 - o.z1];
        const long = dx * dx + dz * dz || 1;
        within_(Math.min(o.x1, o.x2) - far_, Math.min(o.z1, o.z2) - far_, Math.max(o.x1, o.x2) + far_, Math.max(o.z1, o.z2) + far_, (n, x, z) => {
            const t = Math.min(1, Math.max(0, ((x - o.x1) * dx + (z - o.z1) * dz) / long));
            const far = Math.hypot(x - o.x1 - dx * t, z - o.z1 - dz * t);
            if (far < far_) open[n] *= 1 - deep_ * (1 - far / far_) ** 1.6;
        });
    }
    for (const w of windows) { // no further than its light goes, and as far aside as it widens
        const xs = w.axis === 'x' ? [w.from, w.to] : w.axis === 'd' ? [w.x1, w.x2] : [w.at, w.at];
        const zs = w.axis === 'x' ? [w.at, w.at] : w.axis === 'd' ? [w.z1, w.z2] : [w.from, w.to];
        within_(Math.min(...xs) - 3.5, Math.min(...zs) - 3.5, Math.max(...xs) + 3.5, Math.max(...zs) + 3.5, (n, x, z) => { day[n] += dayAt(w, x, z); });
    }
    for (let n = 0; n < wide * deep; n++) { rest[n * 2] = Math.round(open[n] * 255); rest[n * 2 + 1] = Math.round(Math.min(1, day[n]) * 255); }
    return rest;
}

/** Daylight behind a window: strong below it, gone after three metres, wider with each. */
function dayAt(w, x, z) {
    let [along, into, long] = [0, 0, 0];
    if (w.axis === 'd') {
        long = Math.hypot(w.x2 - w.x1, w.z2 - w.z1);
        along = ((x - w.x1) * (w.x2 - w.x1) + (z - w.z1) * (w.z2 - w.z1)) / long;
        into = -((x - w.x1) * w.nx + (z - w.z1) * w.nz);
    } else {
        long = w.to - w.from;
        along = (w.axis === 'x' ? x : z) - w.from;
        into = ((w.axis === 'x' ? z : x) - w.at) * w.inward;
    }
    if (into < 0 || into > 3.2) return 0;
    const spread = 0.25 + into * 0.4;
    const beside = Math.max(0, -along, along - long);
    return Math.max(0, 1 - beside / spread) * (1 - into / 3.2) ** 1.5;
}

/** The picture of a floor's light. `light(lit)` writes it anew after something was switched on or off. `before`: that of the same floor as it was. */
export function mapOf(floor, windows, lit = () => false, before = null) {
    const seen = reckon(floor, windows, before?.seen);
    const { wide, deep, rest } = seen;
    const bytes = new Uint8Array(wide * deep * 4);
    const texture = new DataTexture(bytes, wide, deep, RGBAFormat, UnsignedByteType);
    texture.colorSpace = NoColorSpace;
    texture.minFilter = texture.magFilter = LinearFilter;
    const sum = new Float32Array(wide * deep * 2);
    const own = {
        seen, texture, plan: seen.plan, lamps: seen.lamps,
        light(is) {
            sum.set(seen.base);
            for (const patch of seen.own) if (is(patch.when, patch.key)) seen.add(sum, patch);
            for (let n = 0; n < wide * deep; n++) {
                bytes[n * 4] = Math.min(255, Math.sqrt(sum[n * 2] / MOST) * 255);
                bytes[n * 4 + 1] = rest[n * 2];
                bytes[n * 4 + 2] = rest[n * 2 + 1];
                bytes[n * 4 + 3] = Math.min(255, Math.sqrt(sum[n * 2 + 1] / MOST) * 255);
            }
            texture.needsUpdate = true;
        },
    };
    own.light(lit);
    return own;
}
