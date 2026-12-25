/**
 * Where somebody looks. Whoever works looks at the screen; who sits together looks at whoever speaks and now and then at
 * another; who stands before the wall looks along it. A glance aside is decoration, comes from a seed and means nothing.
 */
import { turned } from '../plan.js';

const HEAD = { sit: 1.2, stand: 1.6 };

export class Gaze {
    constructor(person, random) {
        this.meets = null; // somebody who is with him now, before everything else
        this.person = person;
        this.random = random;
        this.at = { x: 0, y: 0, z: 0 };
        this.told = { x: 0, y: -99, z: 0 };
        this.free = true;
        this.until = 0;
        this.to = null; // somebody, or 'speaker', 'screen', 'paper', 'away'
        this.side = 0;
    }

    /**
     * @param {number} now seconds
     * @param {number} level of the floor
     * @param {{people: object[], speaker: object|null}|null} group who sits together with him
     * @param {boolean} calm without glances
     */
    step(now, level, group, calm) {
        const p = this.person;
        if (!p.puppet) return;
        if (now >= this.until) this.#choose(now, group, calm);
        const { at } = this;
        const { goal } = p;
        if (p.phase !== 'rest' && this.#ahead(p, level)) return;
        if ((p.phase !== 'rest' && typeof this.to !== 'object') || this.to === 'away' || !this.to) { this.#nowhere(); return; }
        if (typeof this.to === 'object') {
            const o = this.to;
            if (!o.shown || o.floor !== p.floor) { this.until = 0; this.#nowhere(); return; }
            at.x = o.x; at.z = o.z; at.y = level + (o.sitting ? HEAD.sit : HEAD.stand);
        } else {
            const [far, high] = { screen: [0.85, 1.12], paper: [0.6, 0.78], wall: [1.0, 1.45] }[this.to];
            const d = turned(this.side, far, p.turn);
            at.x = p.x + d.x; at.z = p.z + d.z; at.y = level + high;
        }
        if (goal && Math.abs(at.x - this.told.x) + Math.abs(at.y - this.told.y) + Math.abs(at.z - this.told.z) > 0.04) {
            this.told.x = at.x; this.told.y = at.y; this.told.z = at.z;
            this.free = false;
            p.puppet.look(at);
        }
    }

    /** Whoever turns to go looks there first, and the body follows. */
    #ahead(p, level) {
        if (p.phase !== 'walk' || !p.way || !(p.action === 'turn_left' || p.action === 'turn_right')) return false;
        p.way.at(Math.min(p.way.length, p.s + 1.4), this.at, p.i);
        this.at.y = level + 1.45;
        this.free = false;
        this.told.y = -99;
        p.puppet.look(this.at);
        return true;
    }

    /** Somebody else speaks, or he has just sat down: look now, not at the end of the last glance. */
    wake() { this.until = 0; }

    #nowhere() {
        if (this.free) return;
        this.free = true;
        this.told.y = -99;
        this.person.puppet.look(null);
    }

    #choose(now, group, calm) {
        const p = this.person;
        const r = this.random;
        this.side = 0;
        const stay = (from, to) => { this.until = now + from + r() * (to - from); };
        if (p.phase !== 'rest') { // two who go together look at each other now and then
            this.to = !calm && p.mate && this.to !== p.mate && r() < 0.5 ? p.mate : null;
            stay(0.9, 1.7);
            return;
        }
        if (this.meets) { this.to = this.meets; stay(1, 2); return; }
        const others = group ? group.people.filter((o) => o !== p && o.phase === 'rest') : [];
        if (others.length) {
            const speaker = group.speaker && group.speaker !== p && others.includes(group.speaker) ? group.speaker : null;
            if (speaker && (calm || this.to !== speaker || r() < 0.35)) { this.to = speaker; stay(3.5, 8); return; }
            this.to = others[Math.floor(r() * others.length)];
            if (speaker) stay(0.9, 1.8); else stay(2, 4.5);
            return;
        }
        switch (p.figure.posture) {
            case 'works_at_desk': this.to = !calm && r() < 0.22 ? 'paper' : 'screen'; this.side = calm ? 0 : (r() - 0.5) * 0.3 + (this.to === 'paper' ? 0.3 : 0); stay(this.to === 'paper' ? 1 : 3, this.to === 'paper' ? 2.4 : 8); return;
            case 'reads_at_desk': this.to = 'screen'; this.side = calm ? 0 : (r() - 0.5) * 0.4; stay(2, 5); return;
            case 'reviews_standing': this.to = 'wall'; this.side = calm ? 0 : (r() - 0.5) * 1.3; stay(2, 5); return;
            default: this.to = 'away'; stay(4, 9);
        }
    }
}
