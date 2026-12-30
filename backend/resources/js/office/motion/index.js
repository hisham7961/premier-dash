/**
 * Where people go, and what they do there one after the other. The door of this part; see README.md of the office.
 *
 * `crowd.js` walks them (over `ground.js`, on `ways.js`, around each other by `steer.js`, through `doors.js`, into `places.js`),
 * `gaze.js` says where they look. Here they are given their puppets and put into the picture. What is given is the truth: a
 * figure is walked from where it is drawn to where it belongs, and nowhere else.
 */
import { Crowd, Person } from './crowd.js';
import { Errands } from './errands.js';
import { Gaze } from './gaze.js';
import { Habits } from './habits.js';
import { seeded } from './random.js';

const PER_PICTURE = 1300; // cells of the ways worked out at each picture
const UNSEEN = 0.1; // seconds: the step of a floor nobody looks at
const FINEST = 0.05;
const WORKS = new Set(['works_at_desk', 'reads_at_desk']);

/** Somebody comes into the picture or goes out of it: what he is made of lets the light through. */
function veil(object, part) {
    object.traverse?.((o) => {
        const m = o.material;
        if (!m || m.visible === false) return;
        const clear = part < 1;
        if (m.transparent !== clear) { m.transparent = clear; m.needsUpdate = true; }
        m.opacity = part;
    });
}

export function createMotion({ stage, cast, motion = 'full', onReady, onLoading }) {
    const people = new Map(); // everybody who was given, loaded or not
    const drawn = new Map(); // who is in the picture now: what places() gives
    const groups = new Map(); // id → the gathering he is in
    const voices = new Map();
    let gatherings = [];
    let carried = null; // piece → how whoever sits at it is moved along, while somebody arranges
    let world = null;
    let anew = true;
    let ready = false;
    let closed = false;
    let round = 0;
    let beat = 0;
    const loading = new Set();
    const late = new Map(); // floor → seconds not yet worked out

    const crowd = new Crowd(stage, {
        gone(person) {
            drawn.delete(person.id);
            stage.mark(person.id, null);
            if (!person.puppet) return;
            if (people.get(person.id)?.person === person) people.delete(person.id);
            person.puppet.free();
            person.puppet = null;
        },
    });

    const errands = new Errands(crowd, (id) => people.get(id));
    const habits = new Habits(crowd);
    const lit = { work: new Set(), meeting: new Set() }; // what was told to the stage

    /** Screens and lamps where somebody works, light over the table once somebody of a meeting sits at it: only what changed is told. */
    const light = (what, now) => {
        const before = lit[what];
        if (now.size === before.size && [...now].every((id) => before.has(id))) return;
        for (const id of before) if (!now.has(id)) stage[what]?.(id, false);
        for (const id of now) if (!before.has(id)) stage[what]?.(id, true);
        lit[what] = now;
    };
    const lightWork = () => {
        const now = new Set();
        for (const { person: p } of people.values()) if (p.phase === 'rest' && p.goal?.kind === 'sit' && WORKS.has(p.figure.posture)) now.add(p.goal.seat.id);
        light('work', now);
    };
    const sitsIn = (id, room) => { const p = people.get(id)?.person; return p?.phase === 'rest' && p.goal?.kind === 'sit' && p.goal.seat.room === room; };
    const lightMeetings = () => light('meeting', new Set(gatherings.filter((g) => g.figures.some((id) => sitsIn(id, g.room))).map((g) => g.room)));

    const remove = (id) => {
        const one = people.get(id);
        people.delete(id);
        drawn.delete(id);
        stage.mark(id, null);
        crowd.drop(one.person);
        one.person.puppet?.free();
        one.person.puppet = null;
    };

    /** Puts what is worked out into the picture. */
    const show = (one, floor, dt) => {
        const { person: p, place } = one;
        const { puppet } = p;
        if (!puppet) return;
        if (!p.shown || p.floor !== floor) { if (p.moved) { puppet.object.visible = p.shown; if (!p.shown) { stage.mark(p.id, null); one.marked = null; } } }
        if (!p.shown) { drawn.delete(p.id); p.moved = false; return; }
        const at = (carried && p.phase === 'rest' && p.goal?.seat && carried(p.goal.seat.piece)?.(p)) || p;
        if (p.moved || one.floor !== p.floor) {
            if (one.floor !== p.floor) { stage.group(p.floor).add(puppet.object); one.floor = p.floor; }
            puppet.object.visible = p.alpha > 0.02;
            puppet.object.position.set(at.x, 0, at.z);
            puppet.object.rotation.y = (at.turn * Math.PI) / 180;
            if (one.alpha !== p.alpha) { one.alpha = p.alpha; if (puppet.fade) puppet.fade(p.alpha); else veil(puppet.object, p.alpha); }
        }
        const mark = p.alpha < 0.5 ? 'none' : p.figure.mark ?? 'none';
        if (p.moved || one.marked !== mark) { one.marked = mark; stage.mark(p.id, { floor: p.floor, x: at.x, z: at.z, mark, ...(at !== p && p.sitting ? { high: 1.5 } : {}) }); }
        p.moved = false;
        Object.assign(place, { floor: p.floor, x: at.x, z: at.z, turn: at.turn, walking: p.walking, sitting: p.sitting, settled: p.settled });
        if (p.alpha < 0.4) drawn.delete(p.id); else if (!drawn.has(p.id)) drawn.set(p.id, place);
        if (!(p.floor === floor || floors.has(p.floor)) || !dt) return; // from outside everybody is seen, on every floor
        if ((beat + one.n) % 8 === 0 || !one.view) one.view = stage.seen(p.floor, p.x, p.z);
        one.sight.seen = one.view.seen; one.sight.px = one.view.px; one.sight.calm = motion !== 'full';
        one.gaze.step(crowd.now, one.level, one.group, motion !== 'full');
        puppet.update(dt, one.sight);
    };

    let floors = new Set();
    const showAll = (dt) => { const floor = current(); floors = new Set(stage.shown?.() ?? []); beat += 1; for (const one of people.values()) show(one, floor, dt); };
    const current = () => stage.view?.floor?.() ?? world?.floors[0]?.id;

    /** Who sits together, as somebody looks at it. */
    const gather = () => {
        for (const one of people.values()) one.group = null;
        for (const g of gatherings) {
            const group = { people: g.figures.map((id) => people.get(id)?.person).filter(Boolean), speaker: people.get(g.speaking)?.person ?? null };
            for (const id of g.figures) if (people.has(id)) people.get(id).group = group;
        }
    };

    /** `walks` beside `motion` tells that it is more than breathing: the picture may rest between two of those that only breathe. */
    const tellBusy = () => {
        const walks = Boolean(world) && Boolean(crowd.busy || errands.busy);
        stage.busy('walks', walks);
        stage.busy('motion', walks || (Boolean(world) && motion === 'full' && drawn.size > 0));
    };

    const load = async (one, figure) => {
        const puppet = await cast.puppet(figure.look, figure.being, figure.id);
        if (closed || people.get(figure.id) !== one) { puppet.free(); return false; }
        puppet.object.userData.figure = figure.id;
        puppet.object.visible = false;
        if (voices.has(figure.id)) puppet.voice(voices.get(figure.id));
        crowd.dress(one.person, puppet);
        return true;
    };

    const levelOf = (one) => { one.level = world.floors.find((f) => f.id === (one.person.goal?.floor ?? one.person.floor))?.level ?? 0; };

    const lay = (one, figure) => {
        one.figure = figure;
        one.gaze.wake();
        if (motion === 'still' || one.first) { one.first = false; crowd.put(one.person, figure); } else crowd.send(one.person, figure);
        if (people.has(figure.id)) levelOf(one);
    };

    return {
        setWorld(next) {
            errands.clear();
            light('work', new Set());
            light('meeting', new Set());
            for (const [id, one] of [...people]) if (one.leaves) remove(id); // whoever was on the way out has left with the old house
            world = next;
            anew = true;
            crowd.setWorld(next);
            crowd.people.length = 0;
            late.clear();
            for (const one of people.values()) { one.floor = null; one.marked = null; }
        },

        /** The same house, arranged another way: people go on with what they do, and who sits is taken along with his chair. */
        changeWorld(next) {
            if (!world || anew) { this.setWorld(next); return; }
            world = next;
            carried = null;
            const touched = crowd.changeWorld(next);
            if (touched.size) errands.drop(touched);
            for (const one of people.values()) { if (touched.has(one.person)) { one.marked = null; one.view = null; } levelOf(one); }
            showAll(0);
            lightWork();
            lightMeetings();
            tellBusy();
        },

        /** Somebody holds furniture in his hand: `where(pieceId)` gives how a pose at that piece is moved, or null. In the picture only. */
        carry(where) {
            carried = where;
            for (const one of people.values()) if (one.person.goal?.seat) one.person.moved = true;
            showAll(0);
        },

        /** The whole list each time. What is the same goes on; what is new is walked to. */
        async setFigures(list) {
            if (!world) return;
            const mine = ++round;
            const here = list.filter((f) => f.posture !== 'away' && ((f.room && world.rooms.has(f.room)) || (f.seat && world.seats.has(f.seat))));
            const ids = new Set(here.map((f) => f.id));
            const at = anew;
            for (const [id, one] of people) {
                if (ids.has(id)) continue;
                if (at || !one.person.puppet || motion === 'still' || !crowd.people.includes(one.person)) remove(id);
                else { one.leaves = true; crowd.send(one.person, { ...one.figure, room: null, seat: null, posture: 'away', mark: 'none' }); } // a state is only of whom is given
            }
            if (motion === 'still') crowd.vacate(here.map((figure) => [people.get(figure.id), figure]).filter(([one, figure]) => one?.person.puppet && one.figure.seat !== figure.seat).map(([one]) => one.person));
            const loads = [];
            for (const figure of here) {
                let one = people.get(figure.id);
                if (!one) {
                    const person = new Person(figure.id, null);
                    const random = seeded(figure.id);
                    one = { person, figure, random, n: people.size, floor: null, alpha: 1, marked: null, place: { floor: null, x: 0, y: 0, z: 0, turn: 0, walking: false, sitting: false, settled: false }, view: null, sight: { seen: true, px: 100, calm: false }, gaze: new Gaze(person, random), group: null, level: 0, first: false };
                    people.set(figure.id, one);
                    if (at) { one.first = true; lay(one, figure); loads.push(load(one, figure)); } else loads.push(load(one, figure).then((is) => { if (is) { one.first = motion === 'still'; lay(one, one.figure); gather(); tellBusy(); stage.invalidate(); } }));
                    continue;
                }
                const { look } = one.figure;
                one.leaves = false;
                if (at) one.first = true;
                if (one.person.puppet || at) lay(one, figure);
                else one.figure = figure; // still loading: he begins with the latest
                if (one.person.puppet && JSON.stringify(look) !== JSON.stringify(figure.look)) {
                    if ((look?.cast ?? null) === (figure.look?.cast ?? null)) one.person.puppet.wear(figure.look);
                    else { const old = one.person.puppet; load(one, figure).then((came) => { if (came) { old.free(); one.floor = null; one.person.moved = true; stage.invalidate(); } }); } // another person was chosen for him: he stands there as soon as he has come
                }
            }
            gather();
            showAll(0);
            lightWork();
            lightMeetings();
            tellBusy();
            stage.invalidate();
            let done = 0;
            for (const l of loads) { loading.add(l); l.finally(() => { loading.delete(l); done += 1; if (!ready) onLoading?.(done / loads.length); }).catch(() => {}); }
            while (loading.size) await Promise.all(loading);
            if (closed || mine !== round) return;
            showAll(0);
            tellBusy();
            stage.invalidate();
            if (!ready) { ready = true; onReady?.(); }
        },

        setGatherings(list) {
            const before = new Map(gatherings.map((g) => [g.id, g.speaking]));
            gatherings = list ?? [];
            gather();
            lightMeetings();
            for (const g of gatherings) if (before.get(g.id) !== g.speaking) for (const id of g.figures) people.get(id)?.gaze.wake();
            stage.invalidate();
        },

        /** What happened once is shown once. Without movement it is only remembered as played. */
        bring(what) {
            errands.add(what, motion !== 'still');
            stage.invalidate();
        },

        setMotion(next) {
            if (next === motion) return;
            motion = next;
            if (next === 'still') errands.clear();
            if (next === 'still' && world) { for (const one of [...people.values()]) if (one.leaves) remove(one.person.id); else if (one.person.puppet) crowd.put(one.person, one.figure); crowd.chairs.clear(); showAll(0); }
            tellBusy();
            stage.invalidate();
        },

        setVoice(id, voice) {
            if (voice) voices.set(id, voice); else voices.delete(id);
            people.get(id)?.person.puppet?.voice(voice ?? null);
            stage.busy('voice', voices.size > 0);
        },

        select() {}, // the ring is drawn by the stage; nobody stops because somebody looked at him

        /** Once before each picture. A long pause is no long step: time goes on from where it stood. */
        update(dt) {
            if (!world || !(dt > 0)) return;
            anew = false;
            let left = Math.min(dt, 0.1);
            const whole = left;
            const seen = current();
            crowd.turn(left, PER_PICTURE);
            for (; left > 1e-6; left -= FINEST) for (const floor of world.floors) if (floor.id === seen || floors.has(floor.id)) crowd.step(floor.id, Math.min(left, FINEST));
            for (const floor of world.floors) {
                if (floor.id === seen || floors.has(floor.id)) { late.set(floor.id, 0); continue; }
                const due = (late.get(floor.id) ?? 0) + whole;
                if (due >= UNSEEN) { crowd.step(floor.id, due); late.set(floor.id, 0); } else late.set(floor.id, due);
            }
            errands.step();
            habits.step(people.values(), motion !== 'full');
            if ((beat & 7) === 0) { lightWork(); lightMeetings(); }
            showAll(whole);
            tellBusy();
        },

        places: () => drawn,
        stats: () => ({ faded: crowd.faded, walking: crowd.people.reduce((n, p) => n + (p.walking ? 1 : 0), 0) }),

        close() {
            closed = true;
            errands.clear();
            light('work', new Set());
            light('meeting', new Set());
            stage.busy('motion', false);
            stage.busy('walks', false);
            stage.busy('voice', false);
            for (const id of [...people.keys()]) remove(id);
        },
        crowd, // for the tests of this folder only
    };
}
