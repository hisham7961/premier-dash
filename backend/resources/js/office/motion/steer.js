/**
 * Around each other. Whoever walks looks a moment ahead: of the directions and paces open to him he takes the one that
 * brings him on and meets nobody and no wall. Two who come towards each other both give a little, each to his right.
 */
import { BODY } from '../plan.js';

export const NEAREST = 0.42; // two bodies are never closer than this, whatever happens
const APART = 2 * BODY + 0.1;
const BESIDE = 0.46; // past somebody who stands or sits one goes closer
const AHEAD = 2.4; // seconds
const ANGLES = [0, 12, -12, 26, -26, 42, -42, 62, -62, 88, -88].map((a) => (a * Math.PI) / 180);
const PACES = [1, 0.6, 0.3];

/** Seconds until two circles touch, Infinity when they do not. */
function meets(px, pz, vx, vz, apart) {
    const c = px * px + pz * pz - apart * apart;
    const b = px * vx + pz * vz; // p: from me to him, v: how I move towards him
    if (c < 0) return b > 0 ? 0 : Infinity;
    if (b <= 0) return Infinity;
    const a = vx * vx + vz * vz;
    const d = b * b - a * c;
    return d <= 0 ? Infinity : (b - Math.sqrt(d)) / a;
}

/**
 * @param {object} me `{x, z, vx, vz}`; `wantX, wantZ` the velocity that would bring him on if he were alone
 * @param {object[]} near who is near: `near[i]` for `i < count`
 * @param {{x: number, z: number}} out the velocity to take
 */
export function choose(me, wantX, wantZ, near, count, ground, out) {
    const pace = Math.hypot(wantX, wantZ);
    out.x = 0; out.z = 0;
    if (pace < 1e-3) return out;
    const [dx, dz] = [wantX / pace, wantZ / pace];
    let least = weigh(me, 0, 0, wantX, wantZ, pace, 0, near, count, ground) + 0.35;
    for (const angle of ANGLES) {
        const [c, s] = [Math.cos(angle), Math.sin(angle)];
        const [ux, uz] = [dx * c + dz * s, dz * c - dx * s]; // a positive angle goes to the left
        for (const part of PACES) {
            const cost = weigh(me, ux * pace * part, uz * pace * part, wantX, wantZ, pace, angle, near, count, ground);
            if (cost < least) { least = cost; out.x = ux * pace * part; out.z = uz * pace * part; }
        }
    }
    return out;
}

function weigh(me, vx, vz, wantX, wantZ, pace, angle, near, count, ground) {
    let cost = (1.6 * Math.hypot(vx - wantX, vz - wantZ)) / pace + (0.7 * Math.hypot(vx - me.vx, vz - me.vz)) / pace;
    const still = vx === 0 && vz === 0;
    if (!still && !me.through) {
        const a = ground.clearance(me.x + vx * 0.22, me.z + vz * 0.22);
        const b = ground.clearance(me.x + vx * 0.5, me.z + vz * 0.5);
        if (a < BODY || b < BODY - 0.02) return Infinity;
        cost += Math.max(0, 0.42 - b) * 2.2 + ground.chair(me.x + vx * 0.5, me.z + vz * 0.5) * 0.08;
    }
    let soonest = Infinity;
    for (let i = 0; i < count; i++) {
        const o = near[i];
        const [px, pz] = [o.x - me.x, o.z - me.z];
        const moves = o.vx * o.vx + o.vz * o.vz > 0.01;
        // Both give way: each takes half of what is needed.
        const [rx, rz] = moves && !o.scripted ? [2 * vx - me.vx - o.vx, 2 * vz - me.vz - o.vz] : [vx - o.vx, vz - o.vz];
        const t = meets(px, pz, rx, rz, Math.min(moves ? APART : o.sitting ? BESIDE : BESIDE + 0.06, Math.max(NEAREST + 0.02, Math.hypot(px, pz) - 0.02)));
        if (t < soonest) soonest = t;
        if (moves && angle > 0 && o.vx * wantX + o.vz * wantZ < 0) cost += 0.22; // towards each other: to the right
    }
    if (soonest < AHEAD) cost += 1.5 / (0.12 + soonest) - 1.5 / (0.12 + AHEAD);
    return cost;
}
