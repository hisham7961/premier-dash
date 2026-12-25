/**
 * Somebody brings something to somebody and goes back: once, for something that happened. What is told here has happened
 * already; the picture only follows, so it may be late, and it may be left out, but it is never shown twice.
 *
 * Whoever sits in a meeting does not leave it for this, and one errand at a time leads to a person or away from one. The place
 * a figure was given comes first: with another place the errand is over.
 */
import { spotBy } from './places.js';

const GIVES = 2.3; // seconds beside each other: he holds it out, the other has it, a look at each other
const HANDS = 0.95; // after so many it changes hands
const READS = 5; // so long the other looks into it before he puts it away
const LATEST = 180; // seconds: what could not be shown by then is not shown any more
const KEPT = 2000; // so many are remembered as played
const MEETS = new Set(['sits_in_meeting', 'speaks_in_meeting']);

export class Errands {
    /** @param {import('./crowd.js').Crowd} crowd  @param {(id: string) => object|undefined} of the one with this id: `{person, gaze}` */
    constructor(crowd, of) {
        this.crowd = crowd;
        this.of = of;
        this.played = new Set();
        this.waiting = [];
        this.under = []; // way
    }

    /** @param {{id: string, from: string, to: string, thing?: 'folder'|'tablet'}} what */
    add({ id, from, to, thing = 'folder' }, shown = true) {
        if (this.played.has(id)) return;
        this.played.add(id);
        if (this.played.size > KEPT) this.played.delete(this.played.values().next().value);
        if (shown && from !== to) this.waiting.push({ id, from, to, thing, since: this.crowd.now, till: 0, by: null, at: null, key: null });
    }

    get busy() { return this.under.length > 0; }

    clear() {
        for (const e of this.under) this.#end(e);
        this.under.length = 0;
        this.waiting.length = 0;
    }

    /** Not for these any more: their floor was arranged anew under them. */
    drop(persons) {
        for (let n = 0; n < this.under.length; n++) { const e = this.under[n]; if (persons.has(e.by.person) || persons.has(e.at.person)) { this.#end(e); this.under.splice(n--, 1); } }
    }

    step() {
        const { crowd } = this;
        for (let n = 0; n < this.under.length; n++) if (this.#goes(this.under[n])) this.under.splice(n--, 1);
        for (let n = 0; n < this.waiting.length; n++) {
            const e = this.waiting[n];
            if (crowd.now - e.since > LATEST) { this.waiting.splice(n--, 1); continue; }
            if (this.#starts(e)) { this.waiting.splice(n--, 1); this.under.push(e); }
        }
    }

    #taken(person) { return this.under.some((e) => e.by.person === person || e.at.person === person); }

    #starts(e) {
        const [by, at] = [this.of(e.from), this.of(e.to)];
        if (!by?.person.puppet || !at?.person.puppet) return false;
        const [p, q] = [by.person, at.person];
        if (p.phase !== 'rest' || q.phase !== 'rest' || MEETS.has(p.figure.posture) || this.#taken(p) || this.#taken(q)) return false;
        if (!this.#send(e, by, at)) return false;
        Object.assign(e, { by, at });
        this.crowd.has(p, e.thing);
        return true;
    }

    #send(e, by, at) {
        const { goal } = at.person;
        const spot = spotBy(goal, this.crowd.grounds.get(goal.floor), this.crowd.people.filter((o) => o !== by.person && o !== at.person && o.floor === goal.floor), by.person);
        if (!spot) return false;
        e.key = goal.key;
        this.crowd.carry(by.person, { key: `bring ${e.id} ${goal.key}`, floor: goal.floor, ...spot });
        return true;
    }

    /** @returns {boolean} is it over? */
    #goes(e) {
        const [p, q] = [e.by.person, e.at.person];
        if (!p.puppet) { this.#end(e); return true; }
        if (!p.errand) { // done, or called to another place, or no way: he goes where he belongs and puts it down there
            if (p.phase !== 'rest') return false;
            this.#end(e);
            return true;
        }
        if (!q.puppet || q.goal.kind === 'out') { this.crowd.carry(p, null); return false; }
        if (q.goal.key !== e.key) { e.till = 0; p.puppet.offer?.(false); this.#look(e, false); if (!this.#send(e, e.by, e.at)) this.crowd.carry(p, null); return false; }
        if (p.phase !== 'rest' || p.goal.key !== p.errand.key || q.phase !== 'rest') return false;
        if (!e.till) { e.till = this.crowd.now + GIVES; this.#look(e, true); p.puppet.offer?.(true); return false; }
        if (p.thing && this.crowd.now > e.till - GIVES + HANDS) this.#gives(e);
        if (this.crowd.now < e.till) return false;
        this.#look(e, false);
        this.crowd.carry(p, null);
        return false;
    }

    /** From hand to hand: what the one has no more the other has. */
    #gives(e) {
        const [p, q] = [e.by.person, e.at.person];
        const from = p.puppet.thingAt?.() ?? null;
        p.puppet.offer?.(false);
        this.crowd.has(p, null);
        this.crowd.has(q, e.thing, from);
        q.given = this.crowd.now + GIVES + READS;
        if (q.goal.seat?.kind === 'work') q.habit = 'read'; // as soon as the other turns to go
    }

    /** They turn to each other while it changes hands; whoever sits at work leaves off for that long. */
    #look(e, yes) {
        for (const [one, other] of [[e.by, e.at], [e.at, e.by]]) { one.gaze.meets = yes ? other.person : null; one.gaze.wake(); }
        this.crowd.heeds(e.at.person, yes);
    }

    #end(e) {
        this.#look(e, false);
        e.by.person.puppet?.offer?.(false);
        this.crowd.has(e.by.person, null);
        e.by.person.errand = null;
    }
}
