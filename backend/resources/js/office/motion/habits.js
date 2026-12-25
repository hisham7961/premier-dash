/**
 * What somebody does with what he has once he has come: what he brought back to his desk is put away, what was handed to him
 * is read for a moment, and at a table one of those who listen writes now and then. It is the life of a body at rest and
 * changes nothing: nobody leaves his place for it, and without small gestures (`calm`) nobody writes.
 */
const EVERY = 0.25; // seconds between two looks

export class Habits {
    constructor(crowd) { this.crowd = crowd; this.next = 0; }

    /** @param {Iterable<{person: object, group: object|null, random: () => number}>} people */
    step(people, calm) {
        const { crowd } = this;
        const { now } = crowd;
        if (now < this.next) return;
        this.next = now + EVERY;
        for (const one of people) {
            const p = one.person;
            if (p.phase !== 'rest' || p.goal.kind !== 'sit' || p.errand) continue;
            if (p.goal.seat.kind !== 'meet') {
                if (p.goal.seat.kind === 'rest' || p.heeds) continue;
                const reads = p.given > now;
                crowd.habit(p, reads && p.goal.seat.kind === 'work' ? 'read' : null);
                if (!reads && p.thing && now - p.since > 1 + p.slow) crowd.has(p, null);
                continue;
            }
            if (calm || one.group?.people.find((o) => o !== one.group.speaker) !== p || one.group.people.length < 3) { crowd.habit(p, null); continue; }
            if (now < (p.turns ?? 0)) continue;
            const writes = p.turns !== undefined && p.habit !== 'write' && now - p.since > 4;
            p.turns = now + (writes ? 7 + one.random() * 8 : 5 + one.random() * 9);
            crowd.habit(p, writes ? 'write' : null);
        }
    }
}
