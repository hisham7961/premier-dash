/**
 * Offices nobody has thought of, drawn: two hundred made-up lives of an office, each from its own number and so the same
 * at every run. 200 lives of six steps are looked at after every step without walking (every tenth with 60 to 300 people,
 * the others with nobody to 40), and 24 smaller ones of four steps are walked through at each picture. A step hires, lets
 * go, moves some, empties the house, opens and closes departments (and with them floors), pushes furniture by hand, or puts
 * the house back as it was. The same lives on the side that plans them: `tests/Feature/Workforce/Office/AnyOfficeInAnyOrderTest.php`.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { changePieces } from './arrange/change.js';
import { Ground } from './motion/ground.js';
import { seeded } from './motion/random.js';
import { clear, openMotion, settle, watch } from './motion/stand-in.mjs';
import { Ways } from './motion/ways.js';
import { BODY, problemsOfLayout, readPlan } from './plan.js';
import { layHouse } from './samples.js';

const TRADES = ['finance', 'law', 'strategy', 'commerce', 'marketing', 'operations', 'products', 'data', 'audit', 'people', 'direction'];
const setFor = (n) => `dept_${[1, 2, 3, 4, 6, 8].find((size) => size >= n)}`;

/** A house for these departments (`[{id, trade, many}]`): rooms of eight at most, the large ones at the back, and as many floors as it takes. */
function houseFor(departments) {
    const rooms = departments.flatMap(({ id, trade, many }) => Array.from({ length: Math.ceil(many / 8) }, (_, n) => ({ id: `${id}.${n}`, label: id, trade, set: setFor(Math.min(8, many - n * 8)) })));
    const [large, small] = [rooms.filter((r) => /[68]$/.test(r.set)), rooms.filter((r) => !/[68]$/.test(r.set))];
    const floors = [];
    do {
        const id = `f${floors.length + 1}`;
        const floor = { id, label: id, back: [large.shift() ?? small.shift() ?? { id: `${id}.quiet`, label: 'Quiet', set: 'executive_small', trade: 'direction' }] };
        const second = large.shift() ?? small.shift();
        floor.back.push(second ?? { id: `${id}.lead`, label: 'Lead', set: 'executive_small', trade: 'direction' });
        for (const slot of ['west', 'east', ...(floors.length ? ['left', 'right'] : ['left'])]) { const r = small.shift(); if (r) floor[slot] = r; }
        if (!floors.length) floor.right = { id: `${id}.r`, label: 'Reception', set: 'reception' };
        floors.push(floor);
    } while (large.length || small.length);
    return layHouse({ id: 'life', lantern: 'lantern_10', floors });
}

/** One office from its number: `step()` gives the next house and its people, and what was done. */
function lifeOf(seed, most) {
    const random = seeded(`life ${seed}`);
    const int = (a, b) => a + Math.floor(random() * (b - a + 1));
    const some = (list, part) => list.filter(() => random() < part);
    const departments = new Map(TRADES.slice(0, int(1, 5)).map((trade) => [trade, new Map()])); // who sits at which desk of the house, by department
    let [next, first, layout, byHand, earlier] = [0, true, null, null, null];
    const people = () => [...departments].flatMap(([trade, who]) => [...who.keys()].map((id) => ({ id, trade })));

    return (forced = null) => {
        const open = [...departments.keys()];
        const count = people().length;
        let what = first ? 'hire' : forced ?? ['hire', 'hire', 'let_go', 'let_go', 'move', 'open', 'close', 'furniture', 'furniture', 'put_back', 'everybody_leaves'][int(0, 10)];
        if (what === 'close' && open.length < 2) what = 'open';
        if (what === 'put_back' && !byHand) what = 'furniture';
        const join = (id, trade) => departments.get(trade).set(id, null);
        if (what === 'hire') for (let n = int(first ? 0 : 1, Math.max(1, first ? most : most >> 2)); n > 0 && people().length < most; n--) join(`d${(next += 1)}`, open[int(0, open.length - 1)]);
        if (what === 'let_go') for (const { id, trade } of some(people(), 0.3)) departments.get(trade).delete(id);
        if (what === 'everybody_leaves') for (const who of departments.values()) who.clear();
        if (what === 'move') for (const { id, trade } of some(people(), 0.3)) { departments.get(trade).delete(id); join(id, open[int(0, open.length - 1)]); }
        if (what === 'open') { const trade = TRADES.find((t) => !departments.has(t)); if (trade) { departments.set(trade, new Map()); for (let n = int(1, 6); n > 0 && people().length < most; n--) join(`d${(next += 1)}`, trade); } }
        if (what === 'close') { const gone = open[int(0, open.length - 1)]; const who = [...departments.get(gone).keys()]; departments.delete(gone); const left = [...departments.keys()]; for (const id of who) join(id, left[int(0, left.length - 1)]); }

        const before = layout;
        const pushed = [];
        if (what === 'furniture') {
            // by hand, and only where the law allows it: as in the workshop
            for (let tries = 0; tries < 12 && pushed.length < 2; tries++) {
                const floor = layout.floors[int(0, layout.floors.length - 1)];
                const room = floor.rooms[int(0, floor.rooms.length - 1)];
                const piece = room.pieces[int(0, room.pieces.length - 1)];
                if (!piece) continue;
                const [dx, dz] = [int(-5, 5) / 10, int(-5, 5) / 10];
                const changed = changePieces(layout, floor.id, (one) => (one.id === piece.id ? { x: one.x + dx, z: one.z + dz } : null));
                if (problemsOfLayout(changed).length) continue;
                earlier ??= layout;
                layout = changed;
                pushed.push(piece.id);
            }
            if (pushed.length) byHand = earlier;
        } else if (what === 'put_back') { layout = byHand; byHand = earlier = null; } else { layout = houseFor([...departments].map(([id, who]) => ({ id, trade: id, many: who.size }))); byHand = earlier = null; }
        first = false;

        // whoever has a desk keeps it as long as it is there and his department's
        const world = readPlan(layout);
        const figures = [];
        for (const [trade, who] of departments) {
            const desks = [...world.seats.values()].filter((s) => s.kind === 'work' && s.room?.replace(/\.\d+$/, '') === trade).map((s) => s.id);
            const taken = new Set([...who.values()].filter((seat) => desks.includes(seat)));
            for (const [id, seat] of who) if (!desks.includes(seat)) { const free = desks.find((d) => !taken.has(d)); taken.add(free); who.set(id, free); }
            for (const [id, seat] of who) figures.push({ id, being: 'ai', room: world.seats.get(seat)?.room, seat, posture: random() < 0.6 ? 'works_at_desk' : 'sits_at_desk', mark: 'busy' });
        }
        return { what, layout, world, figures, before, pushed, count };
    };
}

const right = (at, { layout, figures }) => {
    assert.deepEqual(problemsOfLayout(layout), [], `${at}: what stands there can be built, and every place is reached`);
    assert.equal(new Set(figures.map((f) => f.seat)).size, figures.length, `${at}: a desk for each`);
    assert.ok(figures.every((f) => f.seat), at);
};
/** Those who are drawn are those who were given, each at his own place. */
const drawn = (at, o, world, figures) => {
    const places = o.m.places();
    assert.deepEqual([...places.keys()].sort(), figures.map((f) => f.id).sort(), `${at}: nobody else is there, and nobody is missing`);
    for (const f of figures) {
        const [is, seat] = [places.get(f.id), world.seats.get(f.seat)];
        assert.ok(is.floor === seat.floor && Math.hypot(is.x - seat.x, is.z - seat.z) < 0.3, `${at}: ${f.id} is not at ${f.seat}`);
    }
};

test('two hundred lives of an office: after every step everybody who has a desk is drawn at it, alone, and comes there on foot', async () => {
    const tried = {};
    let [largest, walked] = [0, 0];
    for (let seed = 1; seed <= 200; seed++) {
        const step = lifeOf(seed, seed % 50 === 0 ? 300 : seed % 10 === 0 ? 60 : 40);
        let o = null;
        for (let n = 0; n < 6; n++) {
            const now = step();
            const at = `life ${seed}, step ${n} (${now.what})`;
            right(at, now);
            if (!o) { o = openMotion(now.layout, { motion: 'still' }); } else o.m.changeWorld(now.world);
            o.m.setFigures(now.figures); await settle(); o.run(0.2, null, 0.1);
            drawn(at, o, now.world, now.figures);
            // what stands where it was put by hand stands there, and what was not touched is the very same thing
            if (now.what === 'furniture') {
                const [was, is] = [now.before, now.layout].map((l) => new Map(l.floors.flatMap((f) => f.rooms.flatMap((r) => r.pieces)).map((p) => [p.id, p])));
                for (const [id, piece] of was) if (!now.pushed.includes(id)) assert.equal(is.get(id), piece, at);
            }
            // a way from the way in to somebody's desk, held against the plan at each point
            const f = now.figures[(seed * 7 + n) % Math.max(1, now.figures.length)];
            if (f && n % 3 === 2) {
                const seat = now.world.seats.get(f.seat);
                const floor = now.world.floors.find((one) => one.id === seat.floor);
                const from = [...now.world.seats.values()].find((s) => s.floor === floor.id && s.kind === (floor.index ? 'lift' : 'entry')).approach[0];
                const ways = new Ways();
                const ground = new Ground(floor, [...now.world.seats.values()]);
                ways.prepare([ground]);
                let way = null;
                ways.ask({ ground, ...from, goals: seat.approach, doors: floor.doors, done: (found) => { way = found; } });
                ways.work(1e7);
                assert.ok(way?.n > 1, `${at}: no way to ${f.seat}`);
                for (let k = 1; k < way.n - 1; k++) assert.ok(clear(floor, way.x[k], way.z[k], BODY - 0.08), `${at}: through something on the way to ${f.seat}`);
                walked += 1;
            }
            tried[now.what] = (tried[now.what] ?? 0) + 1;
            if (!now.figures.length) tried.nobody = (tried.nobody ?? 0) + 1;
            const floors = now.before ? now.layout.floors.length - now.before.floors.length : 0;
            if (floors) tried[floors > 0 ? 'floor_more' : 'floor_less'] = (tried[floors > 0 ? 'floor_more' : 'floor_less'] ?? 0) + 1;
            largest = Math.max(largest, now.figures.length);
        }
        o.m.close();
    }
    for (const what of ['hire', 'let_go', 'move', 'open', 'close', 'furniture', 'put_back', 'everybody_leaves', 'nobody', 'floor_more', 'floor_less']) assert.ok(tried[what] >= 20, `${what} was hardly tried: ${JSON.stringify(tried)}`);
    assert.ok(largest > 250 && walked > 250, `${largest} people, ${walked} ways`);
});

test('twenty-four lives walked through: into no wall, into nobody, and whoever was let go is gone', async () => {
    let [faded, asked] = [0, 0];
    for (let seed = 501; seed <= 524; seed++) {
        const step = lifeOf(seed, 14);
        let [o, now] = [null, step()];
        o = openMotion(now.layout);
        await o.figures(now.figures);
        for (let n = 1; n < 4; n++) {
            now = step(['move', 'let_go', 'open', 'furniture'][(seed + n) % 4]);
            const at = `life ${seed}, step ${n} (${now.what})`;
            right(at, now);
            o.m.changeWorld(now.world);
            const seen = watch({ world: now.world, get now() { return o.now; }, get shown() { return o.shown; } });
            await o.figures(now.figures);
            const here = () => o.m.places().size === now.figures.length && now.figures.every((f) => o.m.places().get(f.id)?.settled);
            for (let s = 0; s < 150 && !here(); s++) o.run(1, seen.each, 1 / 30);
            assert.deepEqual([seen.wall.slice(0, 2), seen.together.slice(0, 2)], [[], []], at);
            drawn(at, o, now.world, now.figures);
            asked += now.figures.length;
        }
        faded += o.m.stats().faded;
        o.m.close();
    }
    assert.ok(faded <= asked * 0.02, `${faded} of ${asked} did not walk`);
});
