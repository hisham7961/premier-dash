/**
 * What the people of an office do one after the other. Everybody has a goal, the place he was given, and is in one phase of
 * the way there:
 *
 *   rest → back (the chair rolls out) → rise → go (waits for his way) → walk → settle (turns) → lower → in → rest
 *
 * with `wait` beside a place that is still taken, `aside` to let somebody pass, `queue`, `inside` and `ride` at the lift, and
 * `fade` where there is no way at all. What is given anew is followed from where one is. No drawing is done here.
 */
import { BODY } from '../plan.js';
import { Chairs } from './chairs.js';
import { Gate } from './doors.js';
import { Ground } from './ground.js';
import { seeded } from './random.js';
import { besideOf, entranceOf, entriesOf, isChair, liftOf, spotsOf } from './places.js';
import { choose, NEAREST } from './steer.js';
import { taken } from './things.js';
import { Ways } from './ways.js';

const SITTING = { works_at_desk: 'type', reads_at_desk: 'read', waits_at_desk: 'wait', sits_at_desk: 'sit', sits_in_meeting: 'listen', speaks_in_meeting: 'talk_sitting' };
const STANDING = { reviews_standing: 'consider', speaks_in_meeting: 'talk_standing' };
const HEIGHT = { work: 0.48, meet: 0.46, visit: 0.46, rest: 0.42 };
const WAITING = new Set(['wait', 'aside', 'queue']);
const SPEED_UP = 2.4;
const SLOW_DOWN = 3.6;
const BENDS = 230; // degrees a second, walking
const PATIENT = 14; // so many tries of about a second before he is put at his place
const BESIDE = 0.37; // from the middle of the way, for two who go together
const STOREY = 1.4; // seconds from one floor to the next

export const angle = (a) => ((((a + 180) % 360) + 360) % 360) - 180;
const heading = (x, z) => (Math.atan2(x, z) * 180) / Math.PI;
const ease = (t) => t * t * (3 - 2 * t);
const apart = (a, b) => Math.hypot(a.x - b.x, a.z - b.z);

export class Person {
    constructor(id, puppet) {
        Object.assign(this, {
            id, puppet, figure: null, goal: null, errand: null, heeds: false, floor: null, x: 0, z: 0, turn: 0, vx: 0, vz: 0, wantX: 0, wantZ: 0,
            phase: 'new', t: 0, action: null, pace: 1, length: 0, alpha: 1, shown: false, walking: false, settled: false, sitting: false,
            way: null, i: 0, s: 0, leg: null, next: null, asked: null, through: false, openTill: 0, openFrom: Infinity,
            seat: null, claim: null, entry: null, spot: null, gates: new Set(), stamped: null, scripted: false,
            think: 0, jam: 0, jamX: 0, jamZ: 0, jamT: 0, tries: 0, ties: 0, rounds: 0, rank: 0, since: 0, lift: null, slot: -1, role: null, yields: null, moved: true, lost: 0, parked: false, lane: 0.05 + 0.4 * seeded(`${id} walks`)(), slow: 0.1 + 0.9 * seeded(`${id} gets up`)(), tempo: 0.88 + 0.26 * seeded(`${id} moves`)(),
            thing: null, habit: null, mate: null, side: 0, asks: 0, given: 0,
        });
    }
}

export class Crowd {
    constructor(stage, { gone }) {
        this.stage = stage;
        this.gone = gone;
        this.people = [];
        this.ways = new Ways();
        this.chairs = new Chairs(stage, (floor) => this.grounds.get(floor), (seat, x, z) => { const p = this.holder.get(seat.id); return p?.seat === seat && (p.phase === 'back' || p.phase === 'in') && Boolean(this.#inSomebody(p, x, z)); });
        this.now = 0;
        this.faded = 0;
        this.walked = 0;
        this.near = new Array(24).fill(null);
        this.at = { x: 0, z: 0 };
        this.go = { x: 0, z: 0 };
        this.rank = 0;
    }

    // ------------------------------------------------------------------------------------------------ the office

    setWorld(world) {
        for (const p of this.people) this.#forgetAll(p);
        this.chairs.clear(false);
        this.world = world;
        this.seats = [...world.seats.values()];
        this.grounds = new Map(world.floors.map((f) => [f.id, new Ground(f, this.seats)]));
        this.ways.prepare([...this.grounds.values()]);
        this.gates = new Map(world.floors.map((f) => [f.id, f.doors.map((d) => new Gate(d, this.grounds.get(f.id), this.seats.filter((s) => s.floor === f.id)))]));
        this.byDoor = new Map([...this.gates.values()].flat().map((g) => [g.door, g]));
        this.narrow = new Map(world.floors.map((f) => [f.id, f.doors.filter((d) => this.byDoor.get(d).narrow)]));
        this.lifts = new Map(world.ways.filter((w) => w.kind === 'lift').map((w) => [w.floor, liftOf(w, world, this.grounds.get(w.floor))]));
        this.entrances = new Map(world.ways.filter((w) => w.kind === 'entry').map((w) => [w.floor, entranceOf(w, world)]));
        this.holder = new Map();
        this.entries = new Map();
        this.waits = new Map();
        this.spots = new Map();
        this.riding = [];
    }

    /**
     * The same house, arranged another way. On a floor that is the same nobody notices. On one that is not, whoever sits is
     * taken along with his chair and goes on with what he does, and whoever is on his way goes on from where he is.
     * @returns {Set<Person>} those whose floor is another
     */
    changeWorld(world) {
        const kept = new Set(world.floors.filter((f) => this.world.floors.includes(f)).map((f) => f.id));
        const isKept = (id) => id === null || id === undefined || kept.has(id);
        const touched = this.people.filter((p) => ![p.floor, p.goal?.floor, p.lift?.floor, p.stamped?.floor].every(isKept));
        const were = touched.map((p) => {
            const was = { x: p.x, z: p.z, turn: p.turn, floor: p.floor, key: p.goal?.key, rests: p.phase === 'rest' && !p.errand, walks: p.shown && ['go', 'walk', 'settle', 'wait', 'aside', 'queue'].includes(p.phase), habit: p.habit, since: p.since };
            this.#forgetAll(p);
            this.#freeSpot(p);
            return was;
        });
        this.chairs.forget((seat) => !kept.has(seat.floor));
        const before = { grounds: this.grounds, gates: this.gates, narrow: this.narrow, lifts: this.lifts, entrances: this.entrances };
        const each = (what, make) => new Map(world.floors.map((f) => [f.id, kept.has(f.id) ? before[what].get(f.id) : make(f)]).filter(([, v]) => v));
        this.world = world;
        this.seats = [...world.seats.values()];
        const seatsOf = (f) => this.seats.filter((s) => s.floor === f.id);
        const wayOf = (f, kind) => world.ways.find((w) => w.floor === f.id && w.kind === kind);
        this.grounds = each('grounds', (f) => new Ground(f, seatsOf(f)));
        this.gates = each('gates', (f) => f.doors.map((d) => new Gate(d, this.grounds.get(f.id), seatsOf(f))));
        this.byDoor = new Map([...this.gates.values()].flat().map((g) => [g.door, g]));
        this.narrow = each('narrow', (f) => f.doors.filter((d) => this.byDoor.get(d).narrow));
        this.lifts = each('lifts', (f) => (wayOf(f, 'lift') ? liftOf(wayOf(f, 'lift'), world, this.grounds.get(f.id)) : null));
        this.entrances = each('entrances', (f) => (wayOf(f, 'entry') ? entranceOf(wayOf(f, 'entry'), world) : null));
        const stays = (id) => { const seat = world.seats.get(id); return seat && kept.has(seat.floor); };
        for (const known of [this.holder, this.entries, this.waits]) for (const id of [...known.keys()]) if (!stays(id)) known.delete(id);
        for (const id of [...this.spots.keys()]) { const room = world.rooms.get(id); if (!room || !kept.has(room.floor)) this.spots.delete(id); }
        if (this.ways.grow([...this.grounds.values()])) for (const p of this.people) if (p.asked) { p.asked = null; if (!touched.includes(p)) this.#aim(p); }
        // who keeps his place first, so that nobody else is given it
        const order = touched.map((p, n) => [p, were[n]]).sort((a, b) => b[1].rests - a[1].rests);
        for (const [p, was] of order) {
            p.goal = this.#goalOf(p);
            const ground = this.grounds.get(was.floor);
            const free = was.walks && ground && ground.nearest(was.x, was.z, 0.3) >= 0;
            const gone = was.rests && p.goal.kind === 'stand' && was.key !== p.goal.key && ground && ground.nearest(was.x, was.z, 0.6) >= 0; // his desk was taken away: he gets up from where it was
            if (free || (gone && p.goal.floor === was.floor)) {
                Object.assign(p, { x: was.x, z: was.z, turn: was.turn, floor: was.floor, shown: true, phase: 'go', alpha: 1, moved: true, settled: false, tries: 0, rounds: 0, retry: 0 });
                this.#act(p, 'stand');
                this.#aim(p);
                continue;
            }
            this.#place(p);
            if (was.rests && was.key === p.goal.key) { p.since = was.since; if (was.habit) this.habit(p, was.habit); }
        }
        return new Set(touched);
    }

    #entries(seat) {
        if (!this.entries.has(seat.id)) this.entries.set(seat.id, entriesOf(seat, this.world.pieces.get(seat.piece), this.grounds.get(seat.floor), this.seats));
        return this.entries.get(seat.id);
    }

    /** The place that belongs to a figure. Of a figure without a chair of his own: a free spot of his room. */
    #goalOf(p) {
        if (p.errand) { const { key, floor, x, z, turn } = p.errand; return { key, kind: 'stand', floor, seat: null, action: 'stand', x, z, turn }; }
        const f = p.figure;
        const seat = f.seat ? this.world.seats.get(f.seat) : null;
        const room = this.world.rooms.get(seat?.room ?? f.room);
        if (f.posture === 'away' || (!room && !seat)) { this.#freeSpot(p); return { key: 'out', kind: 'out', action: 'stand' }; }
        const sits = f.posture in SITTING;
        const stands = STANDING[f.posture] ?? 'stand';
        if (seat && isChair(seat) && sits) { this.#freeSpot(p); return { key: `sit ${seat.id}`, kind: 'sit', floor: seat.floor, seat, action: SITTING[f.posture], x: seat.x, z: seat.z, turn: seat.turn }; }
        if (seat && isChair(seat)) {
            this.#freeSpot(p);
            seat.beside ??= besideOf(seat, this.grounds.get(seat.floor), this.seats);
            return { key: `beside ${seat.id}`, kind: 'stand', floor: seat.floor, seat, action: stands, ...seat.beside };
        }
        if (seat && seat.kind !== 'lift') { this.#freeSpot(p); return { key: `stand ${seat.id}`, kind: 'stand', floor: seat.floor, seat, action: stands, x: seat.x, z: seat.z, turn: seat.turn }; }
        if (p.spot?.room !== room.id) {
            this.#freeSpot(p);
            if (!this.spots.has(room.id)) {
                const floor = this.world.floors.find((l) => l.id === room.floor);
                this.spots.set(room.id, spotsOf(room, floor, this.grounds.get(room.floor), this.seats).map((s) => ({ ...s, room: room.id, by: null })));
            }
            const all = this.spots.get(room.id);
            p.spot = all.find((s) => !s.by) ?? { ...(all[0] ?? room.centre), turn: 0, room: room.id };
            p.spot.by = p;
        }
        return { key: `room ${room.id}`, kind: 'stand', floor: room.floor, seat: null, action: stands, x: p.spot.x, z: p.spot.z, turn: p.spot.turn };
    }

    #freeSpot(p) { if (p.spot) { p.spot.by = null; p.spot = null; } }

    // ------------------------------------------------------------------------------------------------ what one is told

    /** At once where he belongs, without a step. */
    put(p, figure) {
        this.#forgetAll(p);
        p.figure = figure;
        p.goal = this.#goalOf(p);
        if (!this.people.includes(p)) this.people.push(p);
        this.#place(p);
    }

    /** Those who are put elsewhere at once get up together: else one whose new chair is still taken would wait beside it, and walk. */
    vacate(list) { for (const p of list) this.#forgetAll(p); }

    /** A new place, reached from where he is. Somebody who was not here comes in by the entrance or the lift. */
    send(p, figure) {
        if (p.errand && (figure.posture === 'away' || figure.seat !== p.figure.seat || figure.room !== p.figure.room || (figure.posture in SITTING) !== (p.figure.posture in SITTING))) p.errand = null;
        p.figure = figure;
        this.#go(p);
    }

    /** To somebody and back: `errand` is a place of its own for as long as it lasts; null: back to where he belongs. */
    carry(p, errand) {
        if (errand) this.#freeSpot(p);
        p.errand = errand;
        this.#go(p);
    }

    /** Whoever is given something leaves off work until he has it. */
    heeds(p, yes) {
        if (p.heeds === yes) return;
        p.heeds = yes;
        if (p.phase === 'rest') this.#act(p, this.#doing(p));
    }

    #doing(p) { const { action } = p.goal; return p.heeds && ['type', 'read', 'wait'].includes(action) ? 'sit' : p.habit && p.goal.kind === 'sit' ? p.habit : action; }

    #go(p) {
        const goal = this.#goalOf(p);
        const same = p.goal?.key === goal.key;
        if (!same || goal.action !== p.goal.action) p.habit = null;
        p.goal = goal;
        if (!this.people.includes(p)) { this.people.push(p); this.#enter(p); return; }
        if (same) { if (p.phase === 'rest') this.#act(p, this.#doing(p)); return; }
        p.settled = false;
        p.tries = 0; p.rounds = 0;
        if (p.claim && p.claim !== p.seat?.id && p.claim !== goal.seat?.id) this.#release(p, p.claim);
        if (p.role) { if (p.role === 'out' && goal.kind !== 'out' && goal.floor === p.floor) this.#aim(p); return; }
        if (p.phase === 'rest') this.#leave(p);
        else if (['outside', 'go', 'walk', 'settle', 'wait', 'aside'].includes(p.phase)) this.#aim(p);
        else if (p.phase === 'queue') { this.#outOfQueue(p); this.#aim(p); } else if (p.phase === 'back' || p.phase === 'rise') this.#aim(p);
    }

    /** He is taken out of the picture at once. */
    drop(p) {
        this.#forgetAll(p);
        this.#freeSpot(p);
        const n = this.people.indexOf(p);
        if (n >= 0) this.people.splice(n, 1);
    }

    #forgetAll(p) {
        this.#unstamp(p);
        this.#dropWay(p);
        this.#outOfQueue(p);
        for (const e of this.entrances?.values() ?? []) { const n = e.queue.indexOf(p); if (n >= 0) e.queue.splice(n, 1); }
        for (const l of this.lifts?.values() ?? []) { l.inside = l.inside.map((o) => (o === p ? null : o)); l.coming = l.coming.filter((o) => o !== p); if (l.moving === p) l.moving = null; }
        if (this.riding) this.riding = this.riding.filter((r) => r.person !== p);
        for (const id of new Set([p.claim, p.seat?.id])) if (id) this.#release(p, id);
        this.#parts(p);
        Object.assign(p, { errand: null, habit: null, claim: null, seat: null, entry: null, lift: null, slot: -1, role: null, yields: null, alpha: 1, through: false, sitting: false, walking: false, vx: 0, vz: 0 });
    }

    #dropWay(p) {
        if (p.asked) { this.ways.forget(p.asked); p.asked = null; }
        this.ways.giveBack(p.way); this.ways.giveBack(p.next?.way);
        p.way = null; p.next = null;
        for (const g of p.gates) g.leave(p);
        p.gates.clear();
    }

    #release(p, id) {
        if (this.holder.get(id) === p) this.holder.delete(id);
        if (p.claim === id) p.claim = null;
        const seat = this.world.seats.get(id);
        if (seat && !this.holder.has(id)) this.chairs.move(seat, null, 0.9);
    }

    /** The chair he sat in is free for the next, unless he is on his way back to it. */
    #gotUp(p) { const { id } = p.seat; p.seat = null; if (p.goal.seat?.id !== id) this.#release(p, id); }

    #claim(p, seat) {
        const by = this.holder.get(seat.id);
        if (by && by !== p) return false;
        this.holder.set(seat.id, p);
        p.claim = seat.id;
        return true;
    }

    #place(p) {
        const g = p.goal;
        p.put = g.key;
        Object.assign(p, { vx: 0, vz: 0, alpha: 1, walking: false, through: false, moved: true });
        if (g.kind === 'out') { this.#leaves(p); return; }
        p.floor = g.floor;
        if (g.seat && !this.#claim(p, g.seat)) {
            const spot = this.#waitSpot(p, g.seat) ?? g;
            Object.assign(p, { x: spot.x, z: spot.z, shown: true });
            this.#stand(p, 'wait');
            return;
        }
        Object.assign(p, { x: g.x, z: g.z, turn: g.turn, shown: true, seat: g.kind === 'sit' ? g.seat : null });
        if (g.kind === 'sit') { p.entry = this.#entries(g.seat)[0]; this.#fits(p); }
        this.has(p, g.seat && ['meet', 'rest'].includes(g.seat.kind) ? taken(p, g) : null);
        this.#rest(p);
    }

    #rest(p) {
        const g = p.goal;
        p.phase = 'rest'; p.since = this.now; p.settled = !p.errand; p.walking = false; p.vx = 0; p.vz = 0; p.tries = 0;
        p.sitting = g.kind === 'sit'; p.scripted = false;
        this.#stamp(p, g.kind === 'sit' ? 0.42 : 0.55); // the next one finds his way around him
        this.#act(p, this.#doing(p));
    }

    #fits(p) {
        const { seat } = p;
        const own = this.world.floors.find((f) => f.id === seat.floor).blocks.filter((k) => k.of === seat.piece); // a round table has several
        const table = seat.kind === 'rest' ? Infinity : Math.min(Infinity, ...own.map((b) => Math.hypot(Math.max(b.x1 - seat.x, 0, seat.x - b.x2), Math.max(b.z1 - seat.z, 0, seat.z - b.z2))));
        p.puppet?.sitting(HEIGHT[seat.kind], table);
    }

    #stamp(p, r = 0.55) { this.#unstamp(p); p.stamped = { x: p.x, z: p.z, r, floor: p.floor }; this.grounds.get(p.floor).stand(p.x, p.z, 1, r); }

    #unstamp(p) { if (p.stamped) { this.grounds.get(p.stamped.floor)?.stand(p.stamped.x, p.stamped.z, -1, p.stamped.r); p.stamped = null; } }

    #stand(p, phase) { p.phase = phase; p.t = 0; p.vx = 0; p.vz = 0; p.walking = false; p.sitting = false; p.scripted = false; p.since = this.now; this.#stamp(p); this.#act(p, 'stand'); }

    #act(p, action, speed = 1, fade = 0.35) {
        if (p.action === action && Math.abs(p.speed - speed) < 0.08) return p.length;
        if (p.action === action && action !== 'walk') return p.length;
        p.action = action; p.speed = speed;
        const told = p.puppet?.act(action, { fade, speed })?.length;
        p.length = told > 0 && told < 6 ? told : 1.2;
        return p.length;
    }

    /** Clips and paces changed under him: tell the puppet again what he is doing. */
    dress(p, puppet) {
        p.puppet = puppet;
        const { action, speed } = p;
        p.action = null;
        if (p.seat) this.#fits(p);
        if (action) this.#act(p, action, speed, 0);
        if (p.thing) puppet.hold?.(p.thing);
        p.moved = true;
    }

    // ------------------------------------------------------------------------------------------------ in and out

    #enter(p) {
        p.rank = ++this.rank;
        const { goal } = p;
        if (goal.kind === 'out') { this.#leaves(p); return; }
        this.#takes(p);
        const entrance = this.entrances.get(goal.floor);
        const lift = this.lifts.get(goal.floor);
        p.floor = goal.floor;
        p.shown = false;
        if (entrance) {
            Object.assign(p, { x: entrance.inside.x, z: entrance.inside.z, turn: entrance.turn, phase: 'outside', since: this.now });
            entrance.queue.push(p);
            this.#aim(p);
        } else if (lift) this.#arrive(p, lift);
        else this.#fade(p, 0);
    }

    #leaves(p) {
        this.drop(p);
        p.shown = false; p.phase = 'gone'; p.moved = true;
        this.gone(p);
    }

    /** There is no way: out of the picture and in again at his place. The only time somebody does not walk. */
    #fade(p, from = 1) {
        if (p.errand) { // nothing is so urgent: he turns back, and only if that fails too is he faded
            p.errand = null;
            p.goal = this.#goalOf(p);
            p.tries = 0; p.ties = 0; p.jam = 0; p.retry = 0;
            if (['go', 'walk', 'settle', 'wait', 'aside'].includes(p.phase)) { this.#aim(p); return; }
        }
        this.#dropWay(p); this.#unstamp(p); this.#outOfQueue(p);
        this.faded += 1;
        Object.assign(p, { phase: 'fade', alpha: from, t: from ? 0 : 1, vx: 0, vz: 0, walking: false });
        this.#act(p, 'stand');
    }

    /** What he takes along to where he goes now. On an errand he has what he brings. */
    #takes(p) { if (!p.errand) this.has(p, taken(p, p.goal)); }

    /** Something in his hand, or on the table before him; `from`: where it was in the hand of another. */
    has(p, thing, from = null) {
        if (p.thing === thing) return;
        p.thing = thing;
        p.puppet?.hold?.(thing, from);
    }

    /** What somebody at rest does for a while instead of what his posture says; null: that again. */
    habit(p, action) {
        if (p.habit === action) return;
        p.habit = action;
        if (p.phase === 'rest') this.#act(p, this.#doing(p));
    }

    // ------------------------------------------------------------------------------------------------ where to next

    #leave(p) {
        this.#unstamp(p);
        p.since = this.now;
        p.rank = ++this.rank;
        if (!p.sitting) { this.#takes(p); p.phase = 'go'; this.#aim(p); return; }
        p.phase = 'back';
        p.t = 0;
        // The side he will go to is the side he gets up to.
        const own = this.#entries(p.seat);
        const to = p.goal.kind === 'out' || p.goal.floor !== p.floor ? this.lifts.get(p.floor)?.front ?? this.entrances.get(p.floor)?.inside ?? p.seat : p.goal;
        p.entry = own.reduce((best, e) => (e.extra + 0.25 * apart(e, to) < best.extra + 0.25 * apart(best, to) ? e : best), own[0]);
        p.x0 = p.entry.stand.x; p.z0 = p.entry.stand.z;
        this.#act(p, 'sit');
        this.#aim(p);
    }

    #from(p) { return p.phase === 'back' || p.phase === 'rise' ? p.entry.stand : p.role === 'ride' || p.role === 'out' ? this.lifts.get(p.floor).front : p; }

    #exitOf(p) {
        const [lift, entrance] = [this.lifts.get(p.floor), this.entrances.get(p.floor)];
        if (!lift || !entrance) return entrance ?? lift ?? null;
        return apart(p, entrance.inside) <= apart(p, lift.front) + 4 ? entrance : lift;
    }

    /** Works out where the next stretch leads and asks for the way. He goes on with the old one until it is there. */
    #aim(p, avoid = null) {
        if (p.role === 'ride') { p.retry = 0; return; } // his place in the lift is given to him: he goes in, or the lift takes it back
        const { goal } = p;
        const ground = this.grounds.get(p.floor);
        const leg = { purpose: 'stand', key: goal.key, goals: [], entries: null, exit: null };
        if (goal.kind === 'out' || goal.floor !== p.floor) {
            const exit = goal.kind === 'out' ? this.#exitOf(p) : this.lifts.get(p.floor);
            if (!exit || (goal.kind !== 'out' && !this.lifts.get(goal.floor))) { this.#noWay(p, true); return; }
            leg.exit = exit;
            if (exit.outside) { leg.purpose = 'out'; leg.goals = [{ ...exit.inside, then: [exit.outside] }]; } else {
                leg.purpose = 'lift';
                const taken = new Set(this.people.filter((o) => o !== p && o.lift === exit).map((o) => o.waits));
                const spot = p.lift === exit && p.waits ? p.waits : exit.waits.find((w) => !taken.has(w));
                if (p.lift && p.lift !== exit) this.#outOfQueue(p);
                if (!spot) { p.retry = this.now + 1.2; return; } // it is full before the lift: he waits where he is
                p.lift = exit; p.waits = spot;
                if (!exit.queue.includes(p)) exit.queue.push(p);
                leg.goals = [{ x: spot.x, z: spot.z }];
            }
        } else {
            if (p.lift && !p.role) this.#outOfQueue(p);
            if (goal.seat && !this.#claim(p, goal.seat)) {
                leg.purpose = 'wait';
                const spot = this.#waitSpot(p, goal.seat);
                if (!spot) { this.#noWay(p); return; }
                p.waits = spot;
                leg.goals = [spot];
            } else if (goal.kind === 'sit') {
                leg.purpose = 'sit';
                leg.entries = this.#entries(goal.seat);
                const beside = this.people.filter((o) => o !== p && o.floor === p.floor && o.phase === 'rest' && apart(o, goal.seat) < 2); // who sits there now leaves no room on his side
                leg.goals = leg.entries.map((e) => ({ x: e.x, z: e.z, extra: e.extra + (avoid && apart(avoid, e) < 0.7 ? 3 : 0) + (beside.some((o) => apart(o, e) < NEAREST + 0.03 || apart(o, e.stand) < NEAREST + 0.03) ? 8 : 0), then: e.then }));
            } else leg.goals = [{ x: goal.x, z: goal.z }];
        }
        if (p.asked) this.ways.forget(p.asked);
        if (p.next) { this.ways.giveBack(p.next.way); p.next = null; }
        const from = this.#from(p);
        const kept = avoid ? { x: avoid.x, z: avoid.z } : null;
        const heavy = 1 + Math.min(24, 2 * p.ties); // each time he stands before the same one the way around him may be longer
        if (kept) ground.stand(kept.x, kept.z, heavy, 0.6);
        p.asked = this.ways.ask({
            undo: kept ? () => ground.stand(kept.x, kept.z, -heavy, 0.6) : undefined, ground, x: from.x, z: from.z, goals: leg.goals, doors: this.narrow.get(p.floor),
            done: (way, n) => {
                p.asked = null;
                if (!way) { this.#noWay(p); return; }
                p.next = { way, leg, entry: leg.entries?.[n] ?? null };
            },
        });
    }

    #noWay(p, never = false) {
        p.tries += 1;
        if (never || p.tries > 4) { if (['back', 'rise', 'inside', 'ride'].includes(p.phase)) p.lostWay = true; else this.#fade(p); return; }
        p.retry = this.now + 0.8 * p.tries;
    }

    #waitSpot(p, seat) {
        if (!this.waits.has(seat.id)) {
            const others = this.seats.filter((s) => s.floor === seat.floor).flatMap((s) => [{ x: s.x, z: s.z, r: 0.85 }, ...s.approach.map((a) => ({ ...a, r: 0.5 }))]);
            const front = this.#entriesOrSelf(seat);
            this.waits.set(seat.id, this.grounds.get(seat.floor).waits(front, { x: 0, z: 1 }, { from: 0.9, to: 3.5, aside: 0, behind: -9, avoid: others }));
        }
        const spots = this.waits.get(seat.id);
        const used = (w) => this.people.some((o) => o !== p && o.floor === seat.floor && (o.waits === w || (o.phase !== 'walk' && apart(o, w) < 0.6)));
        return spots.find((w) => !used(w)) ?? spots[0] ?? null;
    }

    #entriesOrSelf(seat) { return isChair(seat) ? this.#entries(seat)[0] : seat; }

    // ------------------------------------------------------------------------------------------------ one step

    /** One step of a floor. `dt` is small; a floor nobody sees is taken in larger ones. */
    step(floor, dt) {
        for (const g of this.gates.get(floor)) if (g.narrow) g.step(this.now);
        for (const p of this.people) if (p.floor === floor && p.phase !== 'ride' && p.phase !== 'outside') this.#one(p, dt);
        this.chairs.step(dt, floor);
        for (const g of this.gates.get(floor)) this.#leaf(g, dt, floor);
        const lift = this.lifts.get(floor);
        if (lift) this.#lift(lift, dt);
        const entrance = this.entrances.get(floor);
        if (entrance) this.#entrance(entrance);
    }

    /** What belongs to no floor: the clock, the ways, whoever is in a lift between two floors. */
    turn(dt, budget) {
        this.now += dt;
        this.ways.work(budget);
        for (let n = this.riding.length - 1; n >= 0; n--) {
            const r = this.riding[n];
            if (r.until > this.now) continue;
            this.riding.splice(n, 1);
            this.#arrive(r.person, this.lifts.get(r.to));
        }
    }

    #one(p, dt) {
        if (p.retry && this.now >= p.retry) { p.retry = 0; if (!p.asked && !p.next) this.#aim(p); }
        switch (p.phase) {
            case 'rest': return;
            case 'back': this.#back(p); return;
            case 'rise': this.#rise(p, dt); return;
            case 'go': if (p.next) this.#begin(p); else this.#act(p, 'stand'); return;
            case 'walk': this.#walk(p, dt); return;
            case 'settle': this.#settle(p, dt); return;
            case 'lower': this.#lower(p, dt); return;
            case 'in': this.#in(p); return;
            case 'wait': this.#wait(p, dt); return;
            case 'aside': this.#aside(p, dt); return;
            case 'queue': if (p.next) this.#begin(p); else if (p.lift) this.#face(p, heading(p.lift.front.x - p.x, p.lift.front.z - p.z), dt); return;
            case 'inside': this.#face(p, p.lift.turn, dt); return;
            case 'fade': this.#fades(p, dt); return;
            default:
        }
    }

    #back(p) {
        const { entry, seat } = p;
        if (p.goal.key === `sit ${seat.id}` && p.t === 0) { this.#dropWay(p); p.retry = 0; p.phase = 'in'; return; }
        if (p.t === 0) {
            if (this.now - p.since < p.slow) return; // nobody gets up at the same blink as the others
            if (this.#crowded(p, entry) && this.now - p.since < 10) return; // somebody is just passing, or gets up behind him
            p.t = 1;
            if (entry.chair) this.chairs.move(seat, entry.chair, 0.75 / p.tempo);
        }
        if (entry.chair) { this.#onChair(p); if (!this.chairs.still(seat)) return; }
        p.phase = 'rise'; p.t = 0; p.scripted = true;
        p.x0 = p.x; p.z0 = p.z;
        this.#act(p, 'stand_up', p.tempo);
    }

    #onChair(p) {
        const c = this.chairs.of(p.seat);
        const to = c ?? p.seat;
        p.x = to.x; p.z = to.z; p.turn = to.turn; p.moved = true;
    }

    /** Is there no room now to roll back and get up? */
    #crowded(p, { stand, chair }) {
        const at = chair ?? stand;
        return this.people.some((o) => {
            if (o === p || o.floor !== p.floor || !o.shown || Math.abs(o.x - p.x) + Math.abs(o.z - p.z) > 4) return false;
            if (apart(o, at) < 0.52 || (!o.sitting && apart(o, stand) < 0.5)) return true;
            const out = o.entry?.chair && (o.phase === 'rise' || o.phase === 'lower' || o.phase === 'settle' || (o.phase === 'back' && o.t > 0)) ? o.entry : null;
            return out ? apart(out.chair, at) < 0.52 || apart(out.stand, stand) < 0.5 || apart(out.stand, at) < 0.45 : false;
        });
    }

    #rise(p, dt) {
        const t = Math.min(1, p.t + dt / p.length);
        const u = ease(Math.min(1, Math.max(0, (t - 0.15) / 0.75)));
        const { stand } = p.entry;
        if (!this.#move(p, p.x0 + (stand.x - p.x0) * u, p.z0 + (stand.z - p.z0) * u) && this.now - p.since < 9) return;
        if (p.t < 0.6 && t >= 0.6) this.#takes(p);
        p.t = t;
        if (t < 1) return;
        p.sitting = false; p.scripted = false;
        if (p.lostWay) { p.lostWay = false; this.#fade(p); return; }
        if (p.goal.key === `sit ${p.seat.id}`) { this.#dropWay(p); p.phase = 'settle'; p.leg = { purpose: 'sit', key: p.goal.key }; return; }
        p.phase = 'go';
        this.#act(p, 'stand');
    }

    /** The way is there: from the first step on, or from the middle of the old one. */
    #begin(p) {
        const { way, leg, entry } = p.next;
        p.next = null;
        this.ways.giveBack(p.way);
        p.way = way; p.leg = leg; p.i = 0; p.s = 0; p.think = 0; p.lost = 0; p.openTill = 0; p.openFrom = Infinity;
        if (leg.purpose === 'out') p.openFrom = way.length - 0.85;
        if (entry) p.coming = entry;
        for (const g of p.gates) if (!way.gates.some((w) => this.byDoor.get(w.door) === g)) { g.leave(p); p.gates.delete(g); }
        this.#unstamp(p);
        if (p.phase !== 'walk') { p.phase = 'walk'; p.walking = true; p.jamT = 0; p.jamX = p.x; p.jamZ = p.z; }
        p.yields = null;
        p.settled = false;
        this.#parts(p);
    }

    // ------------------------------------------------------------------------------------------------ on the way

    #walk(p, dt) {
        if (p.next) this.#begin(p);
        const { way, leg } = p;
        const ground = this.grounds.get(p.floor);
        this.#along(p);
        const left = way.length - p.s;
        const pace = p.puppet?.pace ?? 1.25;
        const speed = Math.hypot(p.vx, p.vz);
        if (leg.purpose === 'wait' && p.goal.seat && leg.key === p.goal.key && !this.holder.has(p.goal.seat.id) && !p.asked) this.#aim(p);
        p.through = p.s < p.openTill || p.s > p.openFrom;
        p.scripted = p.through;
        if (p.seat && Math.hypot(p.x - p.seat.x, p.z - p.seat.z) > 0.85) this.#gotUp(p);
        if (leg.purpose === 'sit' && left < 1.5 && leg.key === p.goal.key && p.coming?.chair) this.chairs.move(p.goal.seat, p.coming.chair, 0.7);
        if (leg.purpose === 'out') { const a = Math.min(1, Math.max(0, (left - 0.05) / 0.5)); if (a !== p.alpha) { p.alpha = a; p.moved = true; } } else if (p.alpha < 1) { p.alpha = Math.min(1, p.alpha + dt / 0.4); p.moved = true; }

        // Where the next moment should lead.
        const target = this.at;
        let holding = false;
        let want = Math.min(pace, Math.sqrt(2 * 1.5 * Math.max(0, left)) * 0.9 + 0.1);
        if (left < 0.3) way.at(way.length, target, p.i);
        else {
            way.at(p.s + 0.4 + 0.4 * speed, target, p.i);
            if (!p.through && left > 1.6) want *= this.#lane(p, target, ground, left);
            if (!p.through && !ground.straight(p.x, p.z, target.x, target.z, BODY - 0.06)) {
                way.at(p.s + 0.18, target, p.i);
                if (!ground.straight(p.x, p.z, target.x, target.z, BODY - 0.08)) p.lost += dt; else p.lost = 0;
            } else p.lost = 0;
        }
        const gate = this.#gate(p);
        if (gate) {
            const entry = gate.hold;
            holding = true;
            const spot = entry.dir && gate.far < 1.35 ? entry.gate.spot(entry.entry) : null;
            const off = spot ? apart(spot, p) : 0;
            if (spot && off > (p.parked ? 0.45 : 0.12) && ground.straight(p.x, p.z, spot.x, spot.z, BODY - 0.05)) {
                target.x = spot.x; target.z = spot.z; want = Math.min(pace * 0.8, off * 2 + 0.08); p.parked = false;
            } else if (gate.far < 0.95 || spot) { // he stands and waits, his face to the door
                p.parked = true;
                this.#slow(p, dt);
                if (speed < 0.1) { p.vx = 0; p.vz = 0; this.#face(p, heading(entry.gate.door.x - p.x, entry.gate.door.z - p.z), dt); }
                this.#jam(p, dt, true);
                return;
            }
        } else p.parked = false;
        let [dx, dz] = [target.x - p.x, target.z - p.z];
        const far = Math.hypot(dx, dz) || 1;
        dx /= far; dz /= far;

        // From standing one turns first, then goes.
        const turn = want > 0 ? angle(heading(dx, dz) - p.turn) : 0;
        if (speed < 0.2 && Math.abs(turn) > 50 && far > 0.05) {
            this.#slow(p, dt);
            this.#face(p, heading(dx, dz), dt);
            this.#jam(p, dt, true);
            return;
        }
        p.think -= dt;
        if (p.think <= 0 || want === 0) {
            p.think = 0.1;
            if (want === 0) { this.go.x = 0; this.go.z = 0; } else if (p.through || left < 0.35) { this.go.x = dx * want; this.go.z = dz * want; } else if (p.jam > 2.5 && Math.floor(p.jam) % 2) this.#squeeze(p, dx, dz, want * 0.4); else choose(p, dx * want, dz * want, this.near, this.#around(p, 2.8), ground, this.go);
            p.wantX = this.go.x; p.wantZ = this.go.z;
        }
        const [ax, az] = [p.wantX - p.vx, p.wantZ - p.vz];
        const change = Math.hypot(ax, az);
        const most = (Math.hypot(p.wantX, p.wantZ) < speed ? SLOW_DOWN : SPEED_UP) * dt;
        const part = change > most ? most / change : 1;
        p.vx += ax * part; p.vz += az * part;
        if (left < 0.25 && p.s > 0 && !holding) { // the last steps lead exactly to the spot
            const v = Math.hypot(p.vx, p.vz);
            p.vx = dx * Math.min(v, far / dt); p.vz = dz * Math.min(v, far / dt);
        }
        const [ox, oz] = [p.x, p.z];
        if (!this.#step(p, p.vx * dt, p.vz * dt, ground)) { p.vx = 0; p.vz = 0; p.think = 0; }
        this.walked += Math.hypot(p.x - ox, p.z - oz);
        const v = Math.hypot(p.vx, p.vz);
        if (v > 0.14) this.#follow(p, heading(p.vx, p.vz), dt);
        if (v > 0.2) this.#act(p, 'walk', Math.max(0.45, Math.round((v / pace) * 10) / 10), 0.25);
        else if (v < 0.08) { p.quiet = (p.quiet ?? 0) + dt; if (p.quiet > 0.12) this.#act(p, 'stand', 1, 0.25); }
        if (v > 0.14) p.quiet = 0;

        if (left < 0.6 && Math.hypot(way.x[way.n - 1] - p.x, way.z[way.n - 1] - p.z) < 0.03) { this.#there(p); return; }
        if (leg.purpose === 'lift' && left < 1.7 && this.#boards(p)) return;
        if (p.lost > 0.6) { p.lost = 0; this.#aim(p); }
        this.#jam(p, dt, holding);
    }

    /** In the open everybody keeps a little to the right of the shortest line, each by his own measure: nobody walks in a row of ducks. */
    #lane(p, target, ground, left) {
        for (const g of p.way.gates) if (Math.abs(g.s - p.s) < 1.7) return 1;
        const [dx, dz] = [target.x - p.x, target.z - p.z];
        const far = Math.hypot(dx, dz) || 1;
        const mate = this.#beside(p, dx / far, dz / far, left);
        const gap = mate ? apart(mate, p) : 0;
        if (gap > 1.7) return this.#isAhead(p, mate) ? 1.08 : 0.74; // who is in front goes easy until the other has come up
        if (mate) {
            const [x, z] = [target.x - (dz / far) * p.side * BESIDE, target.z + (dx / far) * p.side * BESIDE];
            if (ground.clearance(x, z) > 0.46 && ground.chair(x, z) === 0) {
                target.x = x; target.z = z;
                const ahead = ((mate.x - p.x) * dx + (mate.z - p.z) * dz) / far;
                return Math.min(1.08, Math.max(0.74, 1 + ahead * 0.9));
            }
        }
        for (const part of [1, 0.5, -0.7]) {
            const [x, z] = [target.x - (dz / far) * p.lane * part, target.z + (dx / far) * p.lane * part];
            if (ground.clearance(x, z) > 0.5 && ground.chair(x, z) === 0) { target.x = x; target.z = z; return 1; }
        }
        return 1;
    }

    /** Whoever goes to the same room at the same time goes beside him while there is room for two. */
    #beside(p, ux, uz, left) {
        const o = p.mate;
        if (o) {
            if (o.mate === p && o.phase === 'walk' && !o.through && o.floor === p.floor && left > 2 && apart(o, p) < 5.6) return o;
            this.#parts(p);
        }
        if (this.now < p.asks || left < 4 || p.errand) return null;
        p.asks = this.now + 0.4;
        const v = Math.hypot(p.vx, p.vz);
        if (v < 0.5) return null;
        for (const q of this.people) {
            if (q === p || q.mate || q.floor !== p.floor || q.phase !== 'walk' || q.through || q.errand || !this.#sameWay(p, q) || apart(p, q) > 4.5 || q.way.length - q.s < 4) continue;
            if (q.vx * p.vx + q.vz * p.vz < -0.1) continue;
            // each keeps the side he is on
            const side = (q.x - p.x) * -uz + (q.z - p.z) * ux > 0 ? -1 : 1;
            Object.assign(p, { mate: q, side }); Object.assign(q, { mate: p, side: -side });
            return q;
        }
        return null;
    }

    #sameWay(p, q) { return p.leg.purpose === q.leg.purpose && (p.leg.purpose === 'lift' || p.leg.purpose === 'out' ? p.leg.exit === q.leg.exit : Boolean(p.goal.seat?.room) && p.goal.seat.room === q.goal.seat?.room); }

    /** Is the other one further on? By what each has left to the last door both go through, for around a corner nobody is in front. */
    #isAhead(p, o) {
        const [g, h] = [p.way.gates.at(-1), o.way.gates.at(-1)];
        const both = g && h && g.door === h.door;
        return (both ? h.s : o.way.length) - o.s < (both ? g.s : p.way.length) - p.s;
    }

    #parts(p) { const o = p.mate; if (o?.mate === p) o.mate = null; p.mate = null; }

    /** Stuck: slowly past a shoulder, as near as two may come, a little away from whoever is in the way. */
    #squeeze(p, dx, dz, pace) {
        const count = this.#around(p, 0.66);
        for (let n = 0; n < count; n++) {
            const o = this.near[n];
            const far = apart(o, p) || 1;
            const part = (0.66 - far) * 5;
            dx += ((p.x - o.x) / far) * part; dz += ((p.z - o.z) / far) * part;
        }
        const all = Math.hypot(dx, dz) || 1;
        this.go.x = (dx / all) * pace; this.go.z = (dz / all) * pace;
    }

    /** How far along he is: the nearest point of the way a little ahead. */
    #along(p) {
        const { way } = p;
        let best = Infinity;
        let [at, s] = [p.i, p.s];
        for (let i = p.i; i < way.n - 1 && way.s[i] < p.s + 0.9; i++) {
            const [ax, az] = [way.x[i], way.z[i]];
            const [bx, bz] = [way.x[i + 1] - ax, way.z[i + 1] - az];
            const long = bx * bx + bz * bz || 1;
            const u = Math.min(1, Math.max(0, ((p.x - ax) * bx + (p.z - az) * bz) / long));
            const far = Math.hypot(p.x - ax - bx * u, p.z - az - bz * u);
            if (far < best - 1e-4) { best = far; at = i; s = way.s[i] + (way.s[i + 1] - way.s[i]) * u; }
        }
        if (s > p.s) { p.s = s; p.i = at; }
    }

    /** The next narrow door, when he may not go through yet. */
    #gate(p) {
        for (const g of p.way.gates) {
            const gate = this.byDoor.get(g.door);
            if (g.s < p.s - 0.75) { if (p.gates.has(gate) && !p.way.gates.some((o) => o !== g && o.door === g.door && o.s > p.s)) { gate.leave(p); p.gates.delete(gate); } continue; }
            if (g.s < p.s - 0.05) continue;
            const far = g.s - p.s;
            if (far > 2.4) return null;
            p.gates.add(gate);
            if (gate.holds(p)) { if (g.door.leaf && gate.open < 0.55 && far < 0.5) { this.hold.gate = gate; this.hold.dir = 0; this.held.far = far; return this.held; } continue; }
            const entry = gate.ask(p, g.dir, this.now);
            Object.assign(this.hold, { gate, dir: g.dir, entry });
            this.held.far = far;
            return this.held;
        }
        return null;
    }

    hold = { gate: null, dir: 0, entry: null };

    held = { hold: this.hold, far: 0 };

    #around(p, within) {
        let n = 0;
        for (const o of this.people) {
            if (o === p || o.floor !== p.floor || !o.shown || o.alpha < 0.4 || n >= this.near.length) continue;
            const [dx, dz] = [o.x - p.x, o.z - p.z];
            if (dx * dx + dz * dz < within * within) this.near[n++] = o;
        }
        return n;
    }

    /** Would he stand in somebody there, and come nearer to him by it? */
    #inSomebody(p, x, z) {
        for (const o of this.people) {
            if (o === p || o.floor !== p.floor || !o.shown || o.alpha < 0.4) continue;
            const now = (o.x - x) ** 2 + (o.z - z) ** 2;
            if (now < NEAREST * NEAREST && now < (o.x - p.x) ** 2 + (o.z - p.z) ** 2 - 1e-9) return o;
        }
        return null;
    }

    #move(p, x, z) {
        if (this.#inSomebody(p, x, z)) return false;
        p.x = x; p.z = z; p.moved = true;
        return true;
    }

    /** One step; along the wall or past a shoulder where the straight one is not free. */
    #step(p, dx, dz, ground) {
        if (!dx && !dz) return true;
        for (const [mx, mz] of [[dx, dz], [dx, 0], [0, dz]]) {
            if (!mx && !mz) continue;
            const [x, z] = [p.x + mx, p.z + mz];
            if (!p.through) { const c = ground.clearance(x, z); if (c < BODY - 0.045 && c < ground.clearance(p.x, p.z)) continue; }
            if (this.#move(p, x, z)) return true;
        }
        return false;
    }

    #slow(p, dt) {
        const v = Math.hypot(p.vx, p.vz);
        const to = Math.max(0, v - SLOW_DOWN * dt);
        const part = v ? to / v : 0;
        p.vx *= part; p.vz *= part;
        if (to > 0.01 && !this.#step(p, p.vx * dt, p.vz * dt, this.grounds.get(p.floor))) { p.vx = 0; p.vz = 0; }
    }

    /** While he walks the body follows the way. */
    #follow(p, to, dt) {
        const off = angle(to - p.turn);
        p.turn = angle(p.turn + Math.max(-BENDS * dt, Math.min(BENDS * dt, off * Math.min(1, dt * 9))));
        if (Math.abs(off) > 0.2) p.moved = true;
    }

    /** Turns on the spot. @returns {boolean} does he face there? */
    #face(p, to, dt) {
        const off = angle(to - p.turn);
        if (Math.abs(off) < 2) { if (Math.abs(off) > 0) { p.turn = angle(to); p.moved = true; } if (p.action !== 'stand') this.#act(p, 'stand'); return true; }
        if (Math.abs(off) > 40) this.#act(p, off > 0 ? 'turn_left' : 'turn_right', 1, 0.2);
        const v = Math.min(p.puppet?.turnPace ?? 110, Math.abs(off) * 4 + 25);
        p.turn = angle(p.turn + Math.sign(off) * Math.min(Math.abs(off), v * dt));
        p.moved = true;
        return false;
    }

    // ------------------------------------------------------------------------------------------------ when nobody gets on

    #jam(p, dt, allowed) {
        p.jamT += dt;
        if (p.jamT < 0.9) return;
        const moved = Math.hypot(p.x - p.jamX, p.z - p.jamZ);
        p.jamT = 0; p.jamX = p.x; p.jamZ = p.z;
        if (moved > 0.18) { p.jam = Math.max(0, p.jam - 0.34); return; }
        if (p.role) { // into the lift: whoever stands in between steps aside
            const count = this.#around(p, 1);
            for (let n = 0; n < count; n++) if (WAITING.has(this.near[n].phase) || (this.near[n].phase === 'walk' && !this.near[n].role && this.near[n].leg.purpose === 'lift')) this.#makeWay(this.near[n], p, this.grounds.get(p.floor));
            return;
        }
        p.jam += allowed ? 0.12 : 1;
        if (allowed && p.jam < 4) return;
        if (p.jam > PATIENT) { p.jam = 0; this.#fade(p); return; }
        this.#untie(p);
    }

    #untie(p) {
        if (++p.ties > PATIENT + 8) { p.ties = 0; this.#fade(p); return; }
        const ground = this.grounds.get(p.floor);
        p.way.at(p.s + 0.5, this.at, p.i);
        const [dx, dz] = [this.at.x - p.x, this.at.z - p.z];
        let [by, least] = [null, 1.15];
        const count = this.#around(p, 1.15);
        for (let n = 0; n < count; n++) {
            const o = this.near[n];
            const far = apart(o, p) - (dx * (o.x - p.x) + dz * (o.z - p.z) > 0 ? 0.4 : 0);
            if (far < least) { least = far; by = o; }
        }
        if (!by) { this.#aim(p); return; }
        if (WAITING.has(by.phase) || (by.phase === 'walk' && !by.through && by.rank > p.rank)) { if (this.#makeWay(by, p, ground)) return; }
        if (p.jam > 5 && by.phase === 'rest' && by.goal.kind === 'stand' && !by.errand && this.#makeWay(by, p, ground)) { by.settled = false; return; } // nobody gets past him: a step aside, and back
        if (['rest', 'settle', 'go'].includes(by.phase)) { if (p.rounds++ < 3 || by.phase !== 'rest') this.#aim(p, by); return; } // around him; but not to and fro between two who sit: then he squeezes past
        if (!this.#makeWay(p, by, ground)) this.#aim(p, by);
    }

    /** Somebody steps aside: to the nearest spot the other does not need. @returns {boolean} is there one? */
    #makeWay(p, other, ground) {
        if (p.through || p.role || (p.yields && this.now - p.since < 1)) return false;
        const start = ground.nearest(p.x, p.z, 0.4);
        if (start < 0) return false;
        const needs = [];
        if (other.way && other.phase === 'walk') for (let i = other.i; i < other.way.n && other.way.s[i] < other.s + 4; i += 2) needs.push({ x: other.way.x[i], z: other.way.z[i] });
        else needs.push(other.entry?.stand ?? other, other);
        const [from, order] = [new Map([[start, -1]]), [start]];
        let end = -1;
        for (let n = 0; n < order.length && n < 1400; n++) {
            const cell = order[n];
            const [x, z] = [ground.x(cell), ground.z(cell)];
            if (n && ground.crowd[cell] === 0 && ground.chairs[cell] < 2 && !needs.some((q) => Math.hypot(q.x - x, q.z - z) < 0.66)
                && !this.narrow.get(p.floor).some((d) => Math.hypot(d.x - x, d.z - z) < 0.8)
                && !this.people.some((o) => o !== p && o.floor === p.floor && o.shown && Math.hypot(o.x - x, o.z - z) < 0.6)) { end = cell; break; }
            for (const d of [1, -1, ground.cols, -ground.cols]) {
                const next = cell + d;
                if (next < 0 || next >= ground.cells || from.has(next) || ground.cost[next] === Infinity) continue;
                if (this.people.some((o) => o !== p && o.floor === p.floor && o.shown && Math.hypot(o.x - ground.x(next), o.z - ground.z(next)) < NEAREST)) continue;
                from.set(next, cell);
                order.push(next);
            }
        }
        if (end < 0) return false;
        const cells = [];
        for (let c = end; c >= 0; c = from.get(c)) cells.unshift(c);
        if (p.asked) { this.ways.forget(p.asked); p.asked = null; }
        this.ways.giveBack(p.next?.way);
        const way = this.ways.way().to(p.x, p.z);
        for (const c of cells.slice(1)) way.to(ground.x(c), ground.z(c));
        way.measure();
        p.next = { way, leg: { purpose: 'aside', key: '' }, entry: null };
        for (const g of p.gates) g.leave(p);
        p.gates.clear();
        this.#begin(p);
        p.yields = other;
        p.since = this.now;
        return true;
    }

    #aside(p, dt) {
        const o = p.yields;
        const waited = this.now - p.since;
        if (o) this.#face(p, heading(o.x - p.x, o.z - p.z), dt);
        const passed = !o || !o.shown || o.floor !== p.floor || o.phase !== 'walk' || (apart(o, p) > 1.2 && (o.x - p.x) * o.vx + (o.z - p.z) * o.vz > 0) || apart(o, p) > 3;
        if (p.next) { if (waited > 0.3) this.#begin(p); return; }
        if (((passed && waited > 0.4) || waited > 5) && !p.asked && !p.retry) this.#aim(p);
    }

    // ------------------------------------------------------------------------------------------------ at the place

    #there(p) {
        const { purpose } = p.leg;
        p.vx = 0; p.vz = 0; p.walking = false; p.through = false; p.scripted = false;
        for (const g of p.gates) g.leave(p);
        p.gates.clear();
        p.jam = 0;
        if (purpose !== 'aside') { p.ties = 0; p.rounds = 0; }
        if (purpose === 'aside') { const { yields } = p; this.#stand(p, 'aside'); p.yields = yields; return; }
        if (purpose === 'board') { p.phase = 'inside'; p.role = 'ride'; this.#act(p, 'stand'); if (p.lift.moving === p) p.lift.moving = null; return; }
        if (p.asked) { this.#stand(p, 'aside'); p.yields = null; return; } // a new way is being worked out
        if (p.leg.key !== p.goal.key) { this.#stand(p, 'aside'); p.yields = null; this.#aim(p); return; }
        if (purpose === 'out') { this.#leaves(p); return; }
        if (purpose === 'lift') { this.#stand(p, 'queue'); return; }
        if (purpose === 'wait') { this.#stand(p, 'wait'); return; }
        p.entry = purpose === 'sit' ? p.coming : null;
        p.phase = 'settle';
    }

    #settle(p, dt) {
        if (p.next) { this.#begin(p); return; }
        if (p.asked || p.retry) { this.#act(p, 'stand'); return; }
        const g = p.goal;
        if (!this.#face(p, g.kind === 'sit' ? p.entry.turn : g.turn, dt)) return;
        if (g.kind !== 'sit') { if (p.seat) this.#gotUp(p); this.#rest(p); return; }
        if (p.seat && p.seat.id !== g.seat.id) this.#gotUp(p);
        p.seat = g.seat;
        if (p.entry.chair) { this.chairs.move(g.seat, p.entry.chair, 0.5); if (!this.chairs.still(g.seat)) return; }
        this.#fits(p);
        p.phase = 'lower'; p.t = 0; p.x0 = p.x; p.z0 = p.z; p.scripted = true;
        this.#act(p, 'sit_down', p.tempo);
    }

    #lower(p, dt) {
        const t = Math.min(1, p.t + dt / p.length);
        const u = ease(Math.min(1, Math.max(0, (t - 0.1) / 0.75)));
        const to = p.entry.chair ?? p.seat;
        if (!this.#move(p, p.x0 + (to.x - p.x0) * u, p.z0 + (to.z - p.z0) * u)) return;
        p.t = t;
        p.sitting = t > 0.5;
        if (t < 1) return;
        p.scripted = false;
        this.#act(p, p.goal.key === `sit ${p.seat.id}` && !p.entry.chair ? this.#doing(p) : 'sit');
        if (p.goal.key !== `sit ${p.seat.id}`) { this.#leave(p); return; }
        p.phase = 'in'; p.t = 0;
    }

    #in(p) {
        if (p.goal.key !== `sit ${p.seat.id}`) { this.#leave(p); return; }
        if (p.entry.chair) {
            this.chairs.move(p.seat, null, 0.85 / p.tempo);
            this.#onChair(p);
            if (!this.chairs.still(p.seat)) return;
        }
        p.x = p.seat.x; p.z = p.seat.z; p.turn = p.seat.turn; p.moved = true;
        this.#rest(p);
    }

    #wait(p, dt) {
        const { seat } = p.goal;
        if (!seat) { this.#aim(p); return; }
        this.#face(p, heading(seat.x - p.x, seat.z - p.z), dt);
        if (p.next) { this.#begin(p); return; }
        const by = this.holder.get(seat.id);
        if ((!by || by === p) && !p.asked && !p.retry) this.#aim(p);
    }

    #fades(p, dt) {
        if (p.t === 0) {
            p.alpha = Math.max(0, p.alpha - dt / 0.35);
            p.moved = true;
            if (p.alpha > 0) return;
            const { faded } = this;
            this.#forgetAll(p);
            this.#place(p);
            this.faded = faded;
            if (p.phase === 'gone') return;
            p.alpha = 0; p.after = p.phase; p.phase = 'fade'; p.t = 1; p.settled = false; p.since = this.now;
            return;
        }
        if (!p.after) { this.#place(p); if (p.phase === 'gone') return; p.after = p.phase; p.phase = 'fade'; p.alpha = 0; p.settled = false; p.since = this.now; }
        if (this.now - p.since < 0.12) return;
        p.shown = true;
        p.alpha = Math.min(1, p.alpha + dt / 0.35);
        p.moved = true;
        if (p.alpha < 1) return;
        p.phase = p.after; p.after = null; p.t = 0;
        p.settled = p.phase === 'rest';
        if (p.phase === 'rest' && p.goal.key !== p.put) this.#leave(p);
    }

    // ------------------------------------------------------------------------------------------------ doors, entrance, lift

    #leaf(g, dt, floor) {
        if (!g.door.leaf) return;
        let near = false;
        for (const p of this.people) {
            if (p.floor !== floor || p.phase !== 'walk') continue;
            const far = Math.hypot(p.x - g.door.x, p.z - g.door.z);
            if (far < 0.75 || (far < 1.6 && (g.narrow ? g.holds(p) : true) && (g.door.x - p.x) * p.vx + (g.door.z - p.z) * p.vz > 0)) { near = true; break; }
        }
        if (g.swing(dt, near, this.now)) this.stage.door(g.id, g.open);
        g.moving = g.open > 0;
    }

    #entrance(e) {
        const p = e.queue[0];
        if (!p) return;
        if (p.lostWay) { p.lostWay = false; e.queue.shift(); this.#fade(p, 0); return; }
        if (!p.next || this.people.some((o) => o !== p && o.floor === p.floor && o.shown && (apart(o, e.outside) < 0.8 || apart(o, e.inside) < 0.7))) return;
        e.queue.shift();
        this.#comesFrom(p, [e.outside, e.inside]);
        p.alpha = 0;
        p.turn = e.turn;
    }

    /** His way with a beginning before it, through a door that is a wall to all others. */
    #comesFrom(p, points) {
        const { way } = p.next;
        const whole = this.ways.way();
        for (const q of points) whole.to(q.x, q.z);
        for (let i = 0; i < way.n; i++) whole.to(way.x[i], way.z[i]);
        whole.measure();
        const before = points.reduce((sum, q, n) => (n ? sum + apart(points[n - 1], q) : 0), 0);
        for (const g of way.gates) whole.gates.push({ ...g, s: g.s + before });
        this.ways.giveBack(way);
        p.next.way = whole;
        p.x = points[0].x; p.z = points[0].z; p.shown = true; p.moved = true;
        p.phase = 'go';
        this.#begin(p);
        p.openTill = before + 0.02;
        p.role = null;
    }

    #outOfQueue(p) {
        if (!p.lift) return;
        const { lift } = p;
        const n = lift.queue.indexOf(p);
        if (n >= 0) lift.queue.splice(n, 1);
        if (!p.role) { p.lift = null; p.waits = null; }
    }

    /** May he go straight on into the open lift? */
    #boards(p) {
        const { lift } = p;
        if (!lift || lift.state !== 'open' || lift.moving || p.leg.purpose !== 'lift' || p.leg.key !== p.goal.key) return false;
        if (lift.inside.some((o) => o?.role === 'out') || lift.queue.some((o) => o !== p && o.phase === 'queue')) return false;
        const slot = lift.inside.indexOf(null);
        if (slot < 0 || !this.grounds.get(p.floor).straight(p.x, p.z, lift.front.x, lift.front.z, BODY - 0.06)) return false;
        this.#board(p, lift, slot);
        return true;
    }

    #board(p, lift, slot) {
        const way = this.ways.way().to(p.x, p.z);
        const door = { x: lift.front.x - lift.dir.x * 0.12, z: lift.front.z - lift.dir.z * 0.12 };
        way.to(door.x, door.z).to(lift.slots[slot].x, lift.slots[slot].z);
        round(way);
        way.measure();
        lift.queue.splice(lift.queue.indexOf(p), 1);
        lift.inside[slot] = p; lift.moving = p; lift.since = this.now;
        if (p.asked) { this.ways.forget(p.asked); p.asked = null; }
        this.ways.giveBack(p.next?.way);
        p.next = { way, leg: { purpose: 'board', key: p.goal.key }, entry: null };
        p.slot = slot; p.role = 'ride'; p.waits = null; p.retry = 0;
        const before = apart(p, door);
        this.#begin(p);
        p.openFrom = Math.max(0, before - 0.2);
    }

    #arrive(p, lift) {
        Object.assign(p, { floor: lift.floor, x: lift.front.x, z: lift.front.z, phase: 'ride', role: 'out', lift, shown: false, moved: true });
        lift.coming.push(p);
        if (p.goal.kind === 'out' || p.goal.floor !== p.floor) return; // changed on the way: he goes on from here
        this.#aim(p);
    }

    #lift(lift, dt) {
        const told = lift.open;
        const ready = lift.queue.filter((p) => p.phase === 'queue' || (p.phase === 'walk' && p.leg?.purpose === 'lift' && p.way.length - p.s < 3));
        switch (lift.state) {
            case 'shut':
                if (this.now - lift.since < 0.5) break;
                for (let n = lift.coming.length - 1; n >= 0; n--) { // changed his mind on the way
                    const p = lift.coming[n];
                    if (p.goal.kind !== 'out' && p.goal.floor === lift.floor) { if (!p.asked && !p.next && !p.retry && !p.lostWay) this.#aim(p); continue; }
                    lift.coming.splice(n, 1);
                    this.#ride(p, lift);
                }
                for (const slot of [2, 3, 0, 1]) {
                    if (lift.inside[slot] || !lift.coming.length) continue;
                    const p = lift.coming.shift();
                    lift.inside[slot] = p;
                    Object.assign(p, { slot, x: lift.slots[slot].x, z: lift.slots[slot].z, turn: lift.turn, shown: true, phase: 'inside', role: 'out', moved: true, vx: 0, vz: 0 });
                    this.#act(p, 'stand', 1, 0);
                }
                if (ready.length || lift.inside.some(Boolean)) { lift.state = 'opens'; }
                break;
            case 'opens':
                lift.open = Math.min(1, lift.open + dt / 0.8);
                if (lift.open >= 1) { lift.state = 'open'; lift.since = this.now; }
                break;
            case 'open': this.#served(lift, ready); break;
            case 'shuts':
                lift.open = Math.max(0, lift.open - dt / 0.8);
                if (lift.open > 0) break;
                lift.state = 'shut'; lift.since = this.now;
                lift.inside.forEach((p, slot) => {
                    if (!p) return;
                    if (p.goal.kind !== 'out' && p.goal.floor === lift.floor) { p.role = 'out'; if (!p.asked && !p.next) this.#aim(p); return; } // called back
                    lift.inside[slot] = null;
                    this.#ride(p, lift);
                });
                break;
            default:
        }
        if (told !== lift.open) this.stage.lift(lift.floor, lift.open);
    }

    #ride(p, lift) {
        if (p.goal.kind === 'out') { this.#leaves(p); return; }
        const floors = this.world.floors;
        const far = Math.abs(floors.findIndex((f) => f.id === p.goal.floor) - floors.findIndex((f) => f.id === lift.floor));
        if (p.asked) { this.ways.forget(p.asked); p.asked = null; }
        this.ways.giveBack(p.next?.way);
        Object.assign(p, { phase: 'ride', shown: false, moved: true, slot: -1, next: null, retry: 0, lostWay: false });
        if (!this.lifts.has(p.goal.floor)) { p.role = null; p.lift = null; this.#fade(p, 0); return; }
        this.riding.push({ person: p, to: p.goal.floor, until: this.now + 0.8 + STOREY * far });
    }

    /** The doors stand open: first out, then in, one after another. */
    #served(lift, ready) {
        if (lift.moving) {
            const p = lift.moving;
            const inside = lift.inside.includes(p);
            const done = inside ? p.phase === 'inside' || (p.way && p.way.length - p.s < 0.8) : (p.x - lift.front.x) * lift.dir.x + (p.z - lift.front.z) * lift.dir.z > -0.05 || apart(p, lift.front) > 0.75 || p.phase !== 'walk';
            if (!done) {
                if (this.now - lift.since <= 8) return;
                lift.moving = null;
                if (inside && (p.x - lift.front.x) * lift.dir.x + (p.z - lift.front.z) * lift.dir.z < -0.5) { // through the door already: he stands there and not at the very spot
                    this.#dropWay(p);
                    Object.assign(p, { phase: 'inside', walking: false, through: false, vx: 0, vz: 0 });
                    this.#act(p, 'stand');
                } else if (inside && p.phase !== 'inside') { lift.inside[p.slot] = null; Object.assign(p, { slot: -1, role: null, lift: null, waits: null, phase: 'go', walking: false, vx: 0, vz: 0 }); this.#aim(p); } // he did not get in: the place is free again, and he comes once more
                return;
            }
            lift.moving = null; lift.since = this.now;
        }
        const free = !this.people.some((o) => o.floor === lift.floor && o.shown && !lift.inside.includes(o) && apart(o, lift.front) < 0.55);
        const out = [2, 3, 0, 1].map((n) => lift.inside[n]).filter((p) => p?.role === 'out');
        if (out.length) {
            for (const p of out) if (p.goal.kind === 'out' || p.goal.floor !== lift.floor) p.role = 'ride'; // changed before he was out
            const p = out.find((o) => o.role === 'out' && (o.next || o.lostWay));
            if (!p) { if (!out.some((o) => o.role === 'out')) return; for (const o of out) if (!o.asked && !o.next && !o.retry && !o.lostWay) this.#aim(o); return; }
            if (!free) { this.#clearFront(lift); return; }
            lift.inside[p.slot] = null; p.lift = null; p.slot = -1; p.role = null;
            if (p.lostWay) { p.lostWay = false; this.#fade(p); return; }
            lift.moving = p; lift.since = this.now;
            const { x, z } = p;
            this.#comesFrom(p, [{ x, z }, lift.front]);
            return;
        }
        for (const p of lift.inside) if (p && p.role === 'ride' && p.goal.kind !== 'out' && p.goal.floor === lift.floor && p.phase === 'inside') { p.role = 'out'; this.#aim(p); return; }
        const slot = lift.inside.indexOf(null);
        const next = slot < 0 ? null : ready.find((p) => p.phase === 'queue');
        if (next) { if (free || apart(next, lift.front) < 0.55) this.#board(next, lift, slot); else this.#clearFront(lift); return; }
        const comes = slot >= 0 && ready.length && this.now - lift.since < 3;
        if (!comes && this.now - lift.since > 0.7) lift.state = 'shuts';
    }

    /** Whoever stands before the open door steps aside. */
    #clearFront(lift) {
        const o = this.people.find((q) => q.floor === lift.floor && q.shown && WAITING.has(q.phase) && apart(q, lift.front) < 0.55);
        if (o && this.now - o.since > 0.5) this.#makeWay(o, lift.front, this.grounds.get(lift.floor));
    }

    // ------------------------------------------------------------------------------------------------ what is told outside

    /** Is anybody on his way, does a door move? As long as this is so, a picture follows the next. */
    get busy() {
        if (this.ways.left || this.riding.length || this.chairs.moving) return true;
        for (const p of this.people) if (!(p.phase === 'rest' || (p.phase === 'wait' && !p.moved && this.holder.get(p.goal.seat?.id)))) return true;
        for (const gates of this.gates.values()) for (const g of gates) if (g.moving) return true;
        for (const l of this.lifts.values()) if (l.state !== 'shut' || l.coming.length) return true;
        return false;
    }
}

/** The corner before the lift door, taken in a bow. */
function round(way) {
    for (let turn = 0; turn < 4; turn++) for (let i = 1; i < way.n - 1; i++) {
        way.x[i] = way.x[i] * 0.5 + (way.x[i - 1] + way.x[i + 1]) * 0.25;
        way.z[i] = way.z[i] * 0.5 + (way.z[i - 1] + way.z[i + 1]) * 0.25;
    }
}
