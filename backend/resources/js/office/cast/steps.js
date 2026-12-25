/**
 * Feet that stand where they stand. What was recorded brings the feet on in the measure of its own pace; whoever slows down,
 * turns, sits down or is rolled back with his chair goes another way than that. So a foot that has come down is kept at its
 * place on the floor until the recording lifts it, and what is too far from the body then is brought after it by a step.
 * No graphics here: the body after `Bones.reckon`, and where its figure stands in the room.
 */
import { clamp } from './turns.js';

const NEAR = { stand: 0.02, turn: 0.011, walk: 0.034, sit: 0.03 }; // a foot whose toes are no higher stands, in metres
const TAKES = 0.26; // seconds of a step that only brings a foot after
const LIFTS = 0.045;
const LEAP = 0.6; // metres: whoever is put somewhere else at once begins there
const LIMIT = { stand: { far: 0.12, turn: 0.45 }, turn: { far: 0.16, turn: 0.6 }, walk: { far: 0.24, turn: 0.75 }, sit: { far: 0.26, turn: 0.7 } };
const ease = (t) => t * t * (3 - 2 * t);
const foot = new Float32Array(4);
const short = (a) => Math.atan2(Math.sin(a), Math.cos(a));

class Foot {
    constructor() { Object.assign(this, { stands: false, x: 0, z: 0, yaw: 0, dx: 0, dz: 0, turn: 0, t: 1, fx: 0, fz: 0, fturn: 0, was: 0 }); }
}

export class Steps {
    constructor() { this.feet = [new Foot(), new Foot()]; this.knows = false; this.x = 0; this.z = 0; this.stride = 1; }

    /** Nobody has seen his feet for a while: he begins where he is. */
    forget() { this.knows = false; }

    /**
     * @param {import('./skeleton.js').Bones} body
     * @param {{x: number, z: number, yaw: number, scale: number}} at where the figure stands; `yaw` in radians
     * @param {'stand'|'turn'|'walk'|'sit'} how
     * @param {number} stride the part of a whole step, for whoever goes slowly
     */
    hold(body, at, dt, how, stride = 1) {
        const [s, c] = [Math.sin(at.yaw), Math.cos(at.yaw)];
        const { scale } = at;
        const far = this.knows ? Math.hypot(at.x - this.x, at.z - this.z) : Infinity;
        this.knows = true; this.x = at.x; this.z = at.z;
        const limit = LIMIT[how];
        this.stride += (stride - this.stride) * Math.min(1, dt / 0.15);
        const short_ = how === 'walk' && this.stride < 0.995 ? this.stride : 1;
        for (let n = 0; n < 2; n++) {
            const f = this.feet[n];
            const other = this.feet[1 - n];
            body.footOf(n, foot);
            const lx = foot[0], ly = foot[1], z0 = foot[2], yaw = foot[3];
            const lz = z0 * short_;
            const ahead = dt > 0 ? (lz - f.was) / dt : 0;
            f.was = lz;
            const x = at.x + (lx * c + lz * s) * scale, z = at.z + (lz * c - lx * s) * scale, turn = at.yaw + yaw;
            const down = how === 'walk' ? ly < NEAR.walk && ahead < 0.12 : ly < NEAR[how];
            if (far > LEAP) { Object.assign(f, { stands: down, x, z, yaw: turn, dx: 0, dz: 0, turn: 0, t: 1 }); continue; }
            if (f.t < 1) { // a step after the body, over the floor and not along it
                f.t = Math.min(1, f.t + dt / TAKES);
                const left = 1 - ease(f.t);
                f.dx = f.fx * left; f.dz = f.fz * left; f.turn = f.fturn * left;
                if (f.t >= 1) f.stands = false;
            } else if (down) {
                if (!f.stands) { f.stands = true; f.x = x + f.dx; f.z = z + f.dz; f.yaw = turn + f.turn; }
                f.dx = f.x - x; f.dz = f.z - z; f.turn = short(f.yaw - turn);
                const off = Math.hypot(f.dx, f.dz);
                if (off > limit.far || Math.abs(f.turn) > limit.turn) {
                    if (how !== 'walk' && other.t >= 1) { f.t = 0; f.fx = f.dx; f.fz = f.dz; f.fturn = f.turn; } else if (off > limit.far * 1.5 || Math.abs(f.turn) > limit.turn * 1.5 || how === 'walk') {
                        const part = Math.min(1, limit.far * (how === 'walk' ? 1 : 1.5) / (off || 1));
                        f.dx *= part; f.dz *= part; f.turn = clamp(f.turn, -limit.turn * 1.5, limit.turn * 1.5);
                        f.x = x + f.dx; f.z = z + f.dz; f.yaw = turn + f.turn;
                    }
                }
            } else {
                f.stands = false;
                const left = Math.exp(-dt / 0.07);
                f.dx *= left; f.dz *= left; f.turn *= left;
            }
            const up = f.t < 1 ? LIFTS * Math.sin(Math.PI * f.t) * Math.min(1, 0.4 + Math.hypot(f.fx, f.fz) * 4) : 0;
            if (Math.abs(f.dx) + Math.abs(f.dz) + Math.abs(f.turn) + up < 0.002 && short_ === 1) continue;
            body.putFoot(n, (f.dx * c - f.dz * s) / scale, up / scale, (f.dz * c + f.dx * s) / scale + (lz - z0), f.turn);
        }
    }

    /** Is a foot still on its way after the body? */
    get going() { return this.feet[0].t < 1 || this.feet[1].t < 1; }
}
