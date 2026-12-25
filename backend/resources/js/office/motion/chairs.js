/** The chairs that are not in their place just now: rolled back for somebody who sits down or gets up, and in again. */
const ease = (t) => t * t * (3 - 2 * t);
const short = (a) => ((((a + 180) % 360) + 360) % 360) - 180;

export class Chairs {
    #out = new Map();

    constructor(stage, ground, blocked) { this.stage = stage; this.ground = ground; this.blocked = blocked; }

    /** To `pose` in `takes` seconds; without a pose back in its place. */
    move(seat, pose, takes = 0.8) {
        let c = this.#out.get(seat.id);
        if (!c) {
            if (!pose) return;
            c = { seat, x: seat.x, z: seat.z, turn: seat.turn, from: { x: 0, z: 0, turn: 0 }, to: { x: seat.x, z: seat.z, turn: seat.turn }, t: 1, takes: 1, home: true, stamped: null };
            this.#out.set(seat.id, c);
        }
        const to = pose ?? seat;
        if (Math.abs(c.to.x - to.x) + Math.abs(c.to.z - to.z) + Math.abs(c.to.turn - to.turn) < 1e-3) return;
        Object.assign(c.from, { x: c.x, z: c.z, turn: c.turn });
        Object.assign(c.to, { x: to.x, z: to.z, turn: to.turn });
        c.t = 0; c.takes = takes; c.home = !pose;
        this.#stamp(c, !c.home);
    }

    /** One does not walk over a chair that stands out. */
    #stamp(c, on) {
        if (c.stamped) { this.ground(c.seat.floor).stand(c.stamped.x, c.stamped.z, -1, 0.34); c.stamped = null; }
        if (on) { c.stamped = { x: c.to.x, z: c.to.z }; this.ground(c.seat.floor).stand(c.stamped.x, c.stamped.z, 1, 0.34); }
    }

    of(seat) { return this.#out.get(seat.id) ?? null; }

    still(seat) { const c = this.#out.get(seat.id); return !c || c.t >= 1; }

    get moving() { for (const c of this.#out.values()) if (c.t < 1) return true; return false; }

    step(dt, floor) {
        for (const [id, c] of this.#out) {
            if (c.seat.floor !== floor || c.t >= 1) continue;
            const t = Math.min(1, c.t + dt / c.takes);
            const u = ease(t);
            const x = c.from.x + (c.to.x - c.from.x) * u;
            const z = c.from.z + (c.to.z - c.from.z) * u;
            if (this.blocked(c.seat, x, z)) continue; // somebody passes behind it
            c.t = t; c.x = x; c.z = z;
            c.turn = c.from.turn + short(c.to.turn - c.from.turn) * u;
            if (c.t >= 1 && c.home) { this.#out.delete(id); this.stage.chair(id, null); } else this.stage.chair(id, c);
        }
    }

    /** Those of these seats are in their places again: the floor they stood on is another. */
    forget(of) { for (const [id, c] of this.#out) if (of(c.seat)) { this.#stamp(c, false); this.#out.delete(id); } }

    /** All in their places at once. */
    clear(tell = true) {
        for (const [id, c] of this.#out) { this.#stamp(c, false); if (tell) this.stage.chair(id, null); }
        this.#out.clear();
    }
}
