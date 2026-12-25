/**
 * From the turns of the bones to where they are: a body in the measure of its own height, its hands laid on this table, its
 * feet on this floor, its head turned to what it looks at. Everything in metres of the figure as it was made; no graphics.
 */
import { BONES } from './movements.js';
import { aside, between, clamp, fromTo, turnedOnto, turnOf, turnTimes } from './turns.js';

const N = BONES.length;
const at = (name) => BONES.indexOf(name);
const [PELVIS, SPINE2, NECK, HEAD] = ['Pelvis', 'Spine2', 'Neck', 'Head'].map(at);
const LIMB = (s, names) => names.map((b) => at(`${s}_${b}`));
const ARMS = ['L', 'R'].map((s) => LIMB(s, ['UpperArm', 'Forearm', 'Hand']));
const LEGS = ['L', 'R'].map((s) => LIMB(s, ['Thigh', 'Calf', 'Foot']));
export const PARENTS = BONES.map((b) => {
    if (b === 'Pelvis') return -1;
    const chain = ['Pelvis', 'Spine', 'Spine1', 'Spine2', 'Neck', 'Head'];
    if (chain.includes(b)) return at(chain[chain.indexOf(b) - 1]);
    const [s, own] = [b[0], b.slice(2)];
    const before = { Clavicle: 'Neck', UpperArm: `${s}_Clavicle`, Forearm: `${s}_UpperArm`, Hand: `${s}_Forearm`, Thigh: 'Spine', Calf: `${s}_Thigh`, Foot: `${s}_Calf`, Toe0: `${s}_Foot` }[own];
    if (before) return at(before);
    return at(own.length === 8 ? `${s}_${own.slice(0, 7)}` : own.length === 7 ? `${s}_Hand` : own);
});
const under = (roots) => { const set = new Set(roots); BONES.forEach((_, i) => { if (set.has(PARENTS[i])) set.add(i); }); return [...set].sort((a, b) => a - b); };
const AFTER_HAND = ARMS.map((a) => under([a[2]]).filter((i) => i !== a[2]));
const AFTER_FOOT = LEGS.map((a) => under([a[2]]).filter((i) => i !== a[2]));

/** Heights of the recordings: where the seat and the table stood, how far the edge was. */
export const RECORDED = { women: { seat: 0.475, hips: 0.61, standing: 0.92, edge: 0.14, table: 0.75 }, men: { seat: 0.45, hips: 0.585, standing: 0.895, edge: 0.26, table: 0.75 } };
const OVER_TABLE = 0.028; // the middle of a wrist lies this much above what the hand rests on

const angle = (v) => (v * Math.PI) / 180;
/**
 * How each thing is carried: which hand, where the wrist is against the hips, where the fingers point (`x`) and the palm
 * looks (`y`), how far the fingers close, and where the middle of the thing is in the axes of the hand.
 */
export const HOLDS = {
    folder: { side: 0, at: [0.232, 0.03, 0.075], x: [0.03, -0.36, 0.93], y: [-1, 0, 0.04], curl: [9, 10, 5], mid: [0.06, 0.042, -0.07], swing: 0.22, thick: 0.02 },
    tablet: { side: 0, at: [0.15, 0.155, 0.235], x: [-0.62, 0.12, 0.78], y: [0.05, 0.86, -0.5], curl: [10, 14, 8], mid: [0.085, 0.022, 0], swing: 0.1, thick: 0.008 },
    cup: { side: 1, at: [-0.2, 0.15, 0.235], x: [0.3, 0.08, 0.95], y: [0.95, 0, -0.3], curl: [34, 44, 30], mid: [0.082, 0.046, 0.012], swing: 0.1, thick: 0.1 },
};
for (const h of Object.values(HOLDS)) h.turn = turnOf(h.x, h.y);
const FINGER = ARMS.map((a) => new Map(under([a[2]]).filter((i) => /Finger[1-4]/.test(BONES[i])).map((i) => [i, BONES[i].length === 9 ? 0 : Number(BONES[i].at(-1))])));

export class Bones {
    /** @param {Float32Array} places of the bones against their parents, in the order of BONES */
    constructor(places, kind) {
        this.places = places;
        this.kind = RECORDED[kind];
        this.turn = new Float32Array(N * 4);
        this.place = new Float32Array(N * 3);
        this.fit = { seat: 0, on: false, high: 0, far: 0 };
        this.head = { yaw: 0, up: 0 };
        this.shift = new Float32Array(3);
        this.t = new Float32Array(12);
        this.low = 0;
        this.hold = null; // how something is carried, and how far the arm has come to it
        this.held = 0;
        this.gives = 0; // how far he holds it out to somebody
    }

    /** The seat and the table in the measure of this figure (its height taken out already); no table: null. */
    sitting(seat, table) {
        this.fit.seat = clamp((seat ?? this.kind.seat) - this.kind.seat, -0.12, 0.16);
        this.fit.on = Boolean(table);
        this.fit.high = table ? table.high - this.kind.table : 0;
        this.fit.far = table ? table.far : 0;
    }

    one(i, pose) {
        const p = PARENTS[i];
        turnTimes(this.turn, i * 4, this.turn, p * 4, pose.turns, i * 4);
        turnedOnto(this.place, i * 3, this.place, p * 3, this.turn, p * 4, this.places, i * 3);
    }

    reckon(pose) {
        const { turn, place, shift, fit, kind } = this;
        const low = this.low = clamp((kind.standing - pose.hips[1]) / (kind.standing - kind.hips), 0, 1);
        // on the seat; a little further to the front of it where the table is far
        shift[1] = fit.seat * low;
        shift[2] = fit.on ? clamp((fit.far - kind.edge) * 0.6, 0, 0.12) * low : 0;
        for (let k = 0; k < 4; k++) turn[k] = pose.turns[k];
        for (let k = 0; k < 3; k++) place[k] = pose.hips[k] + shift[k];
        for (let i = 1; i < N; i++) {
            this.one(i, pose);
            if ((i === NECK || i === HEAD) && (this.head.yaw || this.head.up)) {
                aside(this.t, 0, this.head.yaw * (i === NECK ? 0.35 : 0.65), this.head.up * (i === NECK ? 0.3 : 0.7));
                turnTimes(turn, i * 4, this.t, 0, turn, i * 4);
            }
        }
        if (low > 0.02 && (Math.abs(shift[1]) > 0.002 || shift[2] > 0.002)) this.feet(pose);
        if (low > 0.5) this.hands(pose, low);
        if (this.hold && this.held > 0.002) this.carry(pose);
    }

    /** The feet stay where the recording has them, however high the seat is. */
    feet(pose) {
        for (let s = 0; s < 2; s++) {
            const f = LEGS[s][2] * 3;
            this.reach(LEGS[s], this.place[f] - this.shift[0], this.place[f + 1] - this.shift[1], this.place[f + 2] - this.shift[2]);
            for (const i of AFTER_FOOT[s]) this.one(i, pose);
        }
    }

    /** The toes of a foot on the floor, how high they are, and where it points: x, y, z, yaw into `out`. */
    footOf(n, out) {
        const { place } = this, toe = AFTER_FOOT[n][0] * 3, heel = LEGS[n][2] * 3;
        out[0] = place[toe]; out[1] = place[toe + 1]; out[2] = place[toe + 2]; out[3] = Math.atan2(place[toe] - place[heel], place[toe + 2] - place[heel + 2]);
        return out;
    }

    /** Moves a foot by so much and turns it about its toes; the leg follows. */
    putFoot(n, x, y, z, yaw) {
        const { place, turn, t } = this, toe = AFTER_FOOT[n][0], f = LEGS[n][2];
        const [tx, tz] = [place[toe * 3], place[toe * 3 + 2]];
        const [hx, hz] = [place[f * 3] - tx, place[f * 3 + 2] - tz];
        const [s, c] = [Math.sin(yaw), Math.cos(yaw)];
        this.reach(LEGS[n], tx + x + hx * c + hz * s, place[f * 3 + 1] + y, tz + z + hz * c - hx * s);
        t[0] = t[2] = 0; t[1] = Math.sin(yaw / 2); t[3] = Math.cos(yaw / 2);
        turnTimes(turn, f * 4, t, 0, turn, f * 4);
        for (const i of AFTER_FOOT[n]) {
            // the toes keep their bend against the foot
            turnTimes(turn, i * 4, t, 0, turn, i * 4);
            turnedOnto(place, i * 3, place, f * 3, turn, f * 4, this.places, i * 3);
        }
    }

    /** An arm that carries something: the wrist at its place by the hips, half of the turn of the hand in the forearm. */
    carry(pose) {
        const { place, turn, t, hold } = this;
        const arm = ARMS[hold.side], h = arm[2] * 3, w = this.held;
        const sway = (place[h + 2] - place[2]) * hold.swing;
        const g = this.gives, side = hold.side ? -1 : 1;
        const to = [place[0] + hold.at[0] + (side * 0.13 - hold.at[0]) * g, place[1] + hold.at[1] + Math.abs(sway) * 0.1 + (0.2 - hold.at[1]) * g, place[2] + (hold.at[2] + sway) * (1 - g) + 0.45 * g];
        this.reach(arm, place[h] + (to[0] - place[h]) * w, place[h + 1] + (to[1] - place[h + 1]) * w, place[h + 2] + (to[2] - place[h + 2]) * w);
        const f = arm[1] * 4, k = arm[2] * 4;
        between(turn, k, turn, k, hold.turn, 0, w);
        // the roll of the hand against the forearm, about the long axis both share
        const [ax, ay, az, aw] = [-turn[f], -turn[f + 1], -turn[f + 2], turn[f + 3]];
        const rx = aw * turn[k] + ax * turn[k + 3] + ay * turn[k + 2] - az * turn[k + 1];
        const rw = aw * turn[k + 3] - ax * turn[k] - ay * turn[k + 1] - az * turn[k + 2];
        const half = Math.atan2(rw < 0 ? -rx : rx, Math.abs(rw)) * 0.55;
        t[0] = Math.sin(half); t[1] = t[2] = 0; t[3] = Math.cos(half);
        turnTimes(turn, f, turn, f, t, 0);
        for (const i of AFTER_HAND[hold.side]) {
            const joint = FINGER[hold.side].get(i);
            if (joint === undefined) { this.one(i, pose); continue; }
            const p = PARENTS[i], bend = angle(hold.curl[joint]) / 2;
            t[0] = t[1] = 0; t[2] = Math.sin(bend); t[3] = Math.cos(bend);
            between(t, 4, pose.turns, i * 4, t, 0, w);
            turnTimes(turn, i * 4, turn, p * 4, t, 4);
            turnedOnto(place, i * 3, place, p * 3, turn, p * 4, this.places, i * 3);
        }
    }

    /** Where a point of a hand is: its middle, in the axes of the hand. */
    inHand(out, side, mid) {
        const h = ARMS[side][2];
        turnedOnto(out, 0, this.place, h * 3, this.turn, h * 4, mid, 0);
        return h * 4;
    }

    hands(pose, low) {
        const { fit, kind, place } = this;
        const edge = fit.far;
        for (let s = 0; s < 2; s++) {
            const h = ARMS[s][2] * 3;
            let x = place[h], y = place[h + 1], z = place[h + 2];
            const table = kind.table + fit.high;
            if (fit.on) {
                const want = pose.hands[s];
                // a hand at the chin is not at the table: only what is near its height is moved with it
                const w = pose.laid[s] * clamp((kind.table + 0.17 - want[1]) / 0.08, 0, 1) * clamp((low - 0.5) * 4, 0, 1);
                x += (want[0] - x) * w;
                y += (want[1] + fit.high - y) * w;
                z += (want[2] + clamp(edge - kind.edge, -0.1, 0.24) - z) * w;
            }
            // nothing goes through the table
            if (fit.on && z > edge - 0.06) y = Math.max(y, table + OVER_TABLE + clamp((edge - z) / 0.06, 0, 1) * -0.05);
            if (Math.abs(x - place[h]) + Math.abs(y - place[h + 1]) + Math.abs(z - place[h + 2]) < 0.002) continue;
            this.reach(ARMS[s], x, y, z);
            for (const i of AFTER_HAND[s]) this.one(i, pose);
        }
    }

    /** Three joints: the last one goes to a place and keeps its turn, the middle one stays on its own side. */
    reach([a, b, c], x, y, z) {
        const { place: p, turn: q, t } = this;
        const [A, B, C] = [a * 3, b * 3, c * 3];
        const l1 = Math.hypot(p[B] - p[A], p[B + 1] - p[A + 1], p[B + 2] - p[A + 2]);
        const l2 = Math.hypot(p[C] - p[B], p[C + 1] - p[B + 1], p[C + 2] - p[B + 2]);
        let dx = x - p[A], dy = y - p[A + 1], dz = z - p[A + 2];
        const raw = Math.hypot(dx, dy, dz) || 1e-6;
        const d = clamp(raw, Math.abs(l1 - l2) + 0.01, (l1 + l2) * 0.998);
        dx /= raw; dy /= raw; dz /= raw;
        const along = (l1 * l1 - l2 * l2 + d * d) / (2 * d), off = Math.sqrt(Math.max(l1 * l1 - along * along, 0));
        let ex = p[B] - p[A], ey = p[B + 1] - p[A + 1], ez = p[B + 2] - p[A + 2];
        const lies = ex * dx + ey * dy + ez * dz;
        ex -= dx * lies; ey -= dy * lies; ez -= dz * lies;
        const n = Math.hypot(ex, ey, ez) || 1;
        const mx = p[A] + dx * along + (ex / n) * off, my = p[A + 1] + dy * along + (ey / n) * off, mz = p[A + 2] + dz * along + (ez / n) * off;
        fromTo(t, 0, p[B] - p[A], p[B + 1] - p[A + 1], p[B + 2] - p[A + 2], mx - p[A], my - p[A + 1], mz - p[A + 2]);
        turnTimes(q, a * 4, t, 0, q, a * 4);
        turnTimes(q, b * 4, t, 0, q, b * 4);
        t[8] = p[C] - p[B]; t[9] = p[C + 1] - p[B + 1]; t[10] = p[C + 2] - p[B + 2]; t[4] = t[5] = t[6] = 0;
        turnedOnto(t, 4, t, 4, t, 0, t, 8);
        const tx = p[A] + dx * d - mx, ty = p[A + 1] + dy * d - my, tz = p[A + 2] + dz * d - mz;
        const [ux, uy, uz] = [t[4], t[5], t[6]];
        fromTo(t, 0, ux, uy, uz, tx, ty, tz);
        turnTimes(q, b * 4, t, 0, q, b * 4);
        p[B] = mx; p[B + 1] = my; p[B + 2] = mz;
        p[C] = mx + tx; p[C + 1] = my + ty; p[C + 2] = mz + tz;
    }

    placeOf(name) { const i = at(name) * 3; return [this.place[i], this.place[i + 1], this.place[i + 2]]; }
}
export { HEAD, NECK, PELVIS, SPINE2 };
