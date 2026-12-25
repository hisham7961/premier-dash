/**
 * Doors one passes one after another. Who comes near asks; one direction goes at a time, the next as soon as the one before
 * is in the frame; whoever has to wait stands beside the opening and leaves it free. The leaf opens before somebody and
 * closes after the last.
 */
export const NARROW = 1.45; // wider than this two pass each other

const LEAF = 0.55; // seconds

export class Gate {
    constructor(door, ground, seats) {
        this.door = door;
        this.id = door.id;
        this.narrow = door.width < NARROW;
        this.axis = door.axis;
        this.open = 0;
        this.shown = 0;
        this.last = -9; // when somebody was near
        this.queue = []; // {person, dir, since}
        this.inside = []; // {person, dir}
        this.passed = 0; // how many went in this direction one after another
        this.dir = 0;
        const n = door.axis === 'x' ? { x: 0, z: 1 } : { x: 1, z: 0 };
        this.normal = n;
        const avoid = seats.flatMap((s) => [{ x: s.x, z: s.z, r: 0.75 }]);
        // Who goes in direction 1 comes from the negative side.
        this.waits = new Map([1, -1].map((dir) => {
            const front = { x: door.x - n.x * dir * 0.55, z: door.z - n.z * dir * 0.55 };
            return [dir, this.narrow && ground ? ground.waits(front, { x: -n.x * dir, z: -n.z * dir }, { from: 0.62, to: 2.8, aside: 0.6, behind: 0.2, avoid }) : []];
        }));
    }

    /** How far beyond the frame somebody is who goes in this direction; negative before it. */
    past(person, dir) { return ((person.x - this.door.x) * this.normal.x + (person.z - this.door.z) * this.normal.z) * dir; }

    holds(person) { return this.inside.some((i) => i.person === person); }

    ask(person, dir, now) {
        const mine = this.queue.find((q) => q.person === person);
        if (mine) { mine.dir = dir; return mine; }
        const next = { person, dir, since: now, spot: null };
        this.queue.push(next);
        return next;
    }

    /** Who turned back or is through. */
    leave(person) {
        const q = this.queue.findIndex((e) => e.person === person);
        if (q >= 0) this.queue.splice(q, 1);
        const i = this.inside.findIndex((e) => e.person === person);
        if (i >= 0) this.inside.splice(i, 1);
    }

    /** The free spot nearest to him who waits; it stays his until he goes. */
    spot(entry) {
        if (entry.spot) return entry.spot;
        const { person } = entry;
        const taken = new Set(this.queue.map((q) => q.spot).filter(Boolean));
        let best = Infinity;
        this.waits.get(entry.dir).forEach((w, n) => {
            const far = Math.hypot(w.x - person.x, w.z - person.z) + n * 0.12;
            if (!taken.has(w) && far < best) { best = far; entry.spot = w; }
        });
        return entry.spot;
    }

    step(now) {
        for (let n = this.inside.length - 1; n >= 0; n--) if (this.past(this.inside[n].person, this.inside[n].dir) > 0.7) this.inside.splice(n, 1);
        if (!this.inside.length && !this.queue.length) { this.passed = 0; this.dir = 0; return; }
        const going = this.inside.length ? this.inside[0].dir : 0;
        const oldest = this.queue[0];
        if (!oldest) return;
        const first = going ? this.inside.find((i) => this.past(i.person, going) < -0.1) : null;
        if (first) { // one after another; whoever stands in front of him goes before him
            const far = this.#far(first.person) - 0.25;
            const q = this.queue.find((e) => e.dir === going && this.#far(e.person) < far);
            if (q) { this.queue.splice(this.queue.indexOf(q), 1, { person: first.person, dir: going, since: first.since, spot: null }); Object.assign(first, { person: q.person, since: q.since }); }
            return;
        }
        const other = this.queue.some((q) => q.dir !== going && now - q.since > 2);
        let next = null;
        if (going) next = other && this.passed >= 3 ? null : this.#nearest(going, now);
        else next = this.#nearest(this.passed >= 3 && this.queue.some((q) => q.dir === -this.dir) ? -this.dir : oldest.dir, now);
        if (!next) return;
        this.passed = next.dir === this.dir ? this.passed + 1 : 1;
        this.dir = next.dir;
        this.queue.splice(this.queue.indexOf(next), 1);
        this.inside.push({ person: next.person, dir: next.dir, since: now });
    }

    #far(person) { return Math.hypot(person.x - this.door.x, person.z - this.door.z); }

    #nearest(dir, now) {
        let best = null;
        let least = Infinity;
        for (const q of this.queue) {
            if (q.dir !== dir) continue;
            const far = this.#far(q.person) - Math.min(4, (now - q.since) * 0.25); // who has waited long counts as nearer
            if (far < least) { least = far; best = q; }
        }
        return best;
    }

    /** The leaf. @returns {boolean} does it move? */
    swing(dt, near, now) {
        if (near) this.last = now;
        const to = now - this.last < 0.5 ? 1 : 0;
        if (this.open === to) return false;
        this.open = to > this.open ? Math.min(1, this.open + dt / LEAF) : Math.max(0, this.open - dt / (LEAF * 1.6));
        return true;
    }
}
