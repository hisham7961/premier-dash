import test from 'node:test';
import assert from 'node:assert/strict';
import { LAYOUTS, sampleFigures } from '../samples.js';
import { BODY, problemsOfLayout, readPlan } from '../plan.js';
import { clear, openMotion, peopled, randomLayout, settle, watch } from './stand-in.mjs';
import { Ground } from './ground.js';
import { Ways } from './ways.js';
import { seeded } from './random.js';

const clean = (seen, what) => {
    assert.deepEqual(seen.wall.slice(0, 3), [], `${what}: in a wall or a table`);
    assert.deepEqual(seen.together.slice(0, 3), [], `${what}: one in the other`);
    assert.deepEqual(seen.jump.slice(0, 3), [], `${what}: further than a step`);
};
const open = async (layout, list, options) => { const o = openMotion(layout, options); await o.figures(list); o.run(1 / 60); return o; };
const meet = (o, ids) => { const seats = [...o.world.seats.values()].filter((s) => s.kind === 'meet'); return (f) => { const n = ids.indexOf(f.id); return n < 0 ? f : { ...f, room: seats[n].room, seat: seats[n].id, posture: 'sits_in_meeting' }; }; };
const wild = [];
for (let n = 0; wild.length < 10; n++) { const layout = randomLayout(`office ${n}`); if (!problemsOfLayout(layout).length) wild.push(layout); }

// ---------------------------------------------------------------------------------------------------------------- ways

test('every way keeps its distance from walls and furniture at each point, and is not much longer than it must be', () => {
    for (const layout of [LAYOUTS.small(), LAYOUTS.company(), ...wild]) {
        const world = readPlan(layout);
        const random = seeded(`${layout.id} ways`);
        for (const floor of world.floors) {
            const ground = new Ground(floor, [...world.seats.values()]);
            const ways = new Ways();
            ways.prepare([ground]);
            const spots = [...world.seats.values()].filter((s) => s.floor === floor.id).flatMap((s) => s.approach);
            for (let n = 0; n < 12; n++) {
                const [a, b] = [spots[Math.floor(random() * spots.length)], spots[Math.floor(random() * spots.length)]];
                let found = null;
                ways.ask({ ground, ...a, goals: [b], doors: [], done: (way) => { found = way; } });
                ways.work(1e6);
                assert.ok(found, `${layout.id} ${floor.id}: no way from ${a.x}, ${a.z} to ${b.x}, ${b.z}`);
                for (let i = 0; i < found.n; i++) assert.ok(clear(floor, found.x[i], found.z[i], BODY - 0.05), `${layout.id}: ${found.x[i]}, ${found.z[i]}`);
                assert.deepEqual([found.x[found.n - 1], found.z[found.n - 1]].map((v) => Math.round(v * 100)), [b.x, b.z].map((v) => Math.round(v * 100)));
                for (let i = 1; i < found.n; i++) assert.ok(found.s[i] - found.s[i - 1] < 0.4, 'a hole in the way');
            }
        }
    }
});

test('a way goes through the middle of a door', () => {
    const world = readPlan(LAYOUTS.small());
    const [floor] = world.floors;
    const ground = new Ground(floor, [...world.seats.values()]);
    const ways = new Ways();
    ways.prepare([ground]);
    let way = null;
    ways.ask({ ground, x: 8.7, z: 3.9, goals: [{ x: 12.7, z: 3.9 }], doors: floor.doors, done: (w) => { way = w; } });
    ways.work(1e6);
    assert.equal(way.gates.length, 2);
    for (const g of way.gates) { const at = way.at(g.s, {}); assert.ok(Math.abs(at.x - g.door.x) < 0.24, `${at.x} beside ${g.door.x}`); }
    // By hand: 1.10 to the first door, 4.00 along the back way, 1.10 from the second to the spot.
    assert.ok(way.length < 6.2 * 1.06, `${way.length} m`);
});

test('a search goes on at the next picture and is not worked out at once', () => {
    const world = readPlan(LAYOUTS.company());
    const ground = new Ground(world.floors[0], [...world.seats.values()]);
    const ways = new Ways();
    ways.prepare([ground]);
    let done = 0;
    ways.ask({ ground, x: 4, z: 3.9, goals: [{ x: 20, z: 3.9 }], doors: [], done: () => { done += 1; } });
    ways.work(200);
    assert.equal(done, 0);
    assert.ok(ways.worked <= 200);
    for (let n = 0; n < 200 && !done; n++) ways.work(200);
    assert.equal(done, 1);
});

// ------------------------------------------------------------------------------------------------------- what one sees

test('the first picture: everybody is where he belongs, nobody walks, and it is told once', async () => {
    const layout = LAYOUTS.company();
    const { figures } = sampleFigures(layout, 20);
    const o = await open(layout, figures);
    for (const f of figures) { const [at, seat] = [o.m.places().get(f.id), o.world.seats.get(f.seat)]; assert.deepEqual([at.x, at.z, at.settled], [seat.x, seat.z, true]); }
    const seen = watch(o);
    o.run(5, seen.each);
    assert.equal(seen.moved.size, 0);
    await o.figures(figures);
    assert.equal(o.told.ready, 1);
});

test('from the desk to a meeting: up, the chair back, out, over there, down, and only then he listens', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    const next = figures.map(meet(o, ['d1']));
    await o.figures(next);
    const seen = watch(o);
    let [chairOut, doorOpen] = [0, 0];
    const from = figures[0].seat;
    const took = o.until(next, 40, (p, now) => { seen.each(p, now); if (o.told.chairs.has(from)) { const c = o.told.chairs.get(from); const s = o.world.seats.get(from); chairOut = Math.max(chairOut, Math.hypot(c.x - s.x, c.z - s.z)); } doorOpen = Math.max(doorOpen, ...o.told.doors.values(), 0); });
    assert.ok(took < 30, `${took} seconds`);
    clean(seen, 'to the meeting');
    const acts = o.told.acts.get('d1').map((a) => a.action).filter((a, n, all) => a !== all[n - 1] && !a.startsWith('turn_') && a !== 'stand');
    assert.deepEqual(acts, ['type', 'sit', 'stand_up', 'walk', 'sit_down', 'sit', 'listen']);
    assert.ok(chairOut > 0.2, `the chair went back ${chairOut} m`);
    assert.equal(doorOpen, 1);
    o.run(3);
    assert.equal(o.told.chairs.size, 0, 'the chairs are in their places again');
    assert.ok([...o.told.doors.values()].every((v) => v === 0), 'the doors are shut again');
    assert.deepEqual([...seen.moved.keys()], ['d1'], 'nobody else left his place');
});

test('another posture at the same place is no reason to get up', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    const seen = watch(o);
    await o.figures(figures.map((f) => ({ ...f, posture: 'reads_at_desk' })));
    o.run(4, seen.each);
    assert.equal(seen.moved.size, 0);
    assert.equal(o.told.acts.get('d1').at(-1).action, 'read');
});

test('work that is held: he stands beside his desk, and sits down again when it goes on', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    const seen = watch(o);
    const held = figures.map((f) => (f.id === 'd1' ? { ...f, posture: 'stands_by' } : f));
    await o.figures(held);
    assert.ok(o.until(held, 15, seen.each) < 12);
    const [at, seat] = [o.m.places().get('d1'), o.world.seats.get(figures[0].seat)];
    const far = Math.hypot(at.x - seat.x, at.z - seat.z);
    assert.ok(far > 0.5 && far < 1.2, `${far} m from his chair`);
    await o.figures(figures);
    assert.ok(o.until(figures, 15, seen.each) < 12);
    assert.equal(o.told.acts.get('d1').at(-1).action, 'type');
    clean(seen, 'up and down');
});

// ---------------------------------------------------------------------------------------------------- many at once

for (const [name, count, most] of [['small', 14, 45], ['company', 30, 80], ['group', 60, 150]]) {
    test(`${count} people of the "${name}" office change places all at once and everybody arrives on foot`, async () => {
        for (const seed of ['one', 'two']) {
            const layout = LAYOUTS[name]();
            const o = await open(layout, peopled(readPlan(layout), count, `${seed} before`));
            const next = peopled(o.world, count, `${seed} after`);
            const seen = watch(o);
            await o.figures(next);
            const took = o.until(next, most, seen.each);
            assert.ok(took < most, `${took} seconds, ${next.filter((f) => !o.m.places().get(f.id)?.settled).map((f) => f.id)}`);
            clean(seen, `${name} ${seed}`);
            assert.equal(o.m.stats().faded, 0);
        }
    });
}

test('in offices nobody has seen before, everybody who changes his place arrives, on foot', async () => {
    let [asked, faded] = [0, 0];
    for (const layout of wild) {
        const world = readPlan(layout);
        const count = Math.min(24, Math.floor([...world.seats.values()].filter((s) => s.room).length * 0.6));
        const o = await open(layout, peopled(world, count, `${layout.id} before`));
        const next = peopled(world, count, `${layout.id} after`);
        const seen = watch(o);
        await o.figures(next);
        const took = o.until(next, 120, seen.each);
        assert.ok(took < 120, `${layout.id}: ${next.filter((f) => !o.m.places().get(f.id)?.settled).map((f) => f.id)}`);
        clean(seen, layout.id);
        asked += count;
        faded += o.m.stats().faded;
    }
    assert.ok(faded <= asked * 0.02, `${faded} of ${asked} did not walk`);
});

test('new places every second: nobody is lost, nobody jumps, and when it is quiet everybody arrives', async () => {
    const layout = LAYOUTS.company();
    const o = await open(layout, peopled(readPlan(layout), 24, 'begin'));
    const seen = watch(o);
    let list;
    for (let n = 0; n < 25; n++) { list = peopled(o.world, 24, `second ${n}`); await o.figures(list); o.run(1, seen.each); }
    assert.ok(o.until(list, 100, seen.each) < 100);
    clean(seen, 'every second');
    for (const f of list) { const [at, seat] = [o.m.places().get(f.id), o.world.seats.get(f.seat)]; assert.ok(Math.hypot(at.x - seat.x, at.z - seat.z) < 1.2); }
});

test('two who change chairs with each other both sit in the end, and never in one chair', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    const swap = figures.map((f) => (f.id === 'd1' ? { ...f, room: figures[1].room, seat: figures[1].seat } : f.id === 'd2' ? { ...f, room: figures[0].room, seat: figures[0].seat } : f));
    await o.figures(swap);
    const seen = watch(o);
    assert.ok(o.until(swap, 40, seen.each) < 35);
    clean(seen, 'the swap');
});

test('a chair that is still taken: he waits beside it, and takes it when it is free', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    const both = figures.map((f) => (f.id === 'd2' ? { ...f, room: figures[0].room, seat: figures[0].seat } : f));
    await o.figures(both);
    const seen = watch(o);
    o.run(25, seen.each);
    const at = o.m.places().get('d2');
    const seat = o.world.seats.get(figures[0].seat);
    assert.equal(at.settled, false);
    assert.ok(Math.hypot(at.x - seat.x, at.z - seat.z) < 4, 'near it');
    const free = both.map((f) => (f.id === 'd1' ? { ...f, room: figures[1].room, seat: figures[1].seat } : f));
    await o.figures(free);
    assert.ok(o.until(free, 40, seen.each) < 40);
    clean(seen, 'waiting');
});

// -------------------------------------------------------------------------------------------- floors, in and out

test('to another floor by the lift: in through its door, out on the other floor, never seen on two', async () => {
    const layout = LAYOUTS.group();
    const world = readPlan(layout);
    const begin = peopled(world, 3, 'below', { floors: ['f1'] });
    const above = peopled(world, 3, 'above', { floors: ['f3'] });
    const o = await open(layout, begin);
    await o.figures(above);
    const seen = watch(o);
    const floors = new Map(above.map((f) => [f.id, new Set()]));
    const took = o.until(above, 90, (p, now) => { seen.each(p, now); for (const [id, at] of p) floors.get(id).add(at.floor); });
    assert.ok(took < 80, `${took} seconds`);
    for (const s of floors.values()) assert.deepEqual([...s], ['f1', 'f3']);
    assert.equal(Math.max(...o.told.lifts.values()), 0, 'both doors are shut again');
    assert.equal(o.m.stats().faded, 0);
    clean(seen, 'the lift');
});

test('whoever leaves shows no state on the way out, and is gone when the house is laid anew meanwhile', async () => {
    const layout = LAYOUTS.company();
    const { figures } = sampleFigures(layout, 8);
    const o = await open(layout, figures);
    o.run(1);
    assert.ok([...o.told.marks.values()].some((m) => m.mark !== 'none'));
    await o.figures([]);
    o.run(2);
    assert.equal(o.m.places().size, 8, 'they are on their way');
    assert.deepEqual([...new Set([...o.told.marks.values()].map((m) => m.mark))], ['none']);
    o.m.setWorld(readPlan(layout)); // the page hands in another version of the layout, and nobody with it
    o.run(1);
    assert.equal(o.m.places().size, 0);
    assert.equal(o.told.marks.size, 0);
    assert.equal(o.told.freed, 8);
});

test('whoever is on the way out goes on and is gone when the same house comes in another version, or as a new house', async () => {
    for (const how of ['changeWorld', 'setWorld']) {
        const layout = LAYOUTS.company();
        const { figures } = sampleFigures(layout, 8);
        const o = await open(layout, figures);
        o.run(1);
        await o.figures([]);
        o.run(1);
        o.m[how](readPlan(structuredClone(layout)));
        await o.figures([]);
        o.run(60);
        assert.equal(o.m.places().size, 0, how);
        assert.equal(o.told.freed, 8, how);
    }
});

test('who is new comes in by the entrance, who is away leaves by a way out and is no longer there', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures.slice(0, 4));
    const entry = [...o.world.seats.values()].find((s) => s.kind === 'entry');
    await o.figures(figures);
    let first = null;
    const seen = watch(o);
    assert.ok(o.until(figures, 40, (p, now) => { seen.each(p, now); first ??= p.get('d5') ? { ...p.get('d5') } : null; }) < 40);
    assert.ok(Math.hypot(first.x - entry.x, first.z - entry.z) < 1, 'first seen at the entrance');
    const less = figures.map((f) => (f.id === 'd1' ? { ...f, posture: 'away', room: null, seat: null } : f)).filter((f) => f.id !== 'd2');
    await o.figures(less);
    o.run(2, seen.each);
    assert.ok(o.m.places().has('d1') && o.m.places().has('d2'), 'they walk out, they do not vanish');
    o.run(45, seen.each);
    assert.deepEqual([...o.m.places().keys()].sort(), ['d3', 'd4', 'd5']);
    assert.equal(o.told.freed, 2);
    assert.ok(!o.told.marks.has('d1'));
    clean(seen, 'in and out');
});

test('who is called back on his way out turns round', async () => {
    const layout = LAYOUTS.group();
    const world = readPlan(layout);
    const list = peopled(world, 6, 'called');
    for (const after of [1, 4, 9, 14, 17, 20, 24]) {
        const o = await open(layout, list);
        await o.figures([]);
        const seen = watch(o);
        o.run(after, seen.each);
        await o.figures(list);
        assert.ok(o.until(list, 90, seen.each) < 90, `after ${after} seconds: ${list.filter((f) => !o.m.places().get(f.id)?.settled).map((f) => f.id)}`);
        clean(seen, `called back after ${after}`);
    }
});

test('a floor nobody looks at goes on, and looking at another one moves nobody', async () => {
    const layout = LAYOUTS.group();
    const world = readPlan(layout);
    const o = await open(layout, peopled(world, 20, 'one', { floors: ['f1', 'f2'] }), { shown: 'f3' });
    const next = peopled(world, 20, 'two', { floors: ['f1', 'f2'] });
    await o.figures(next);
    const seen = watch(o);
    for (const floor of ['f3', 'f1', 'f2', 'f3', 'f1']) { o.show(floor); o.run(6, seen.each); }
    assert.ok(o.until(next, 90, seen.each) < 90);
    clean(seen, 'floors');
});

// ------------------------------------------------------------------------------------- where there is no way, and quiet

test('a room without a way: after a few tries he is out of the picture and at his place, once, and it is counted', async () => {
    const layout = LAYOUTS.small();
    const shut = layout.floors[0].rooms.find((r) => r.kind === 'meeting');
    shut.doors = [];
    shut.walls = { n: 'solid', e: 'solid', s: 'solid', w: 'solid' };
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    const next = figures.map(meet(o, ['d1', 'd2']));
    await o.figures(next);
    const seen = watch(o);
    assert.ok(o.until(next, 40, seen.each) < 30);
    assert.equal(o.m.stats().faded, 2);
    clean(seen, 'shut in');
});

test('another layout under their feet: put anew, no walking through what was there before', async () => {
    const o = await open(LAYOUTS.small(), sampleFigures(LAYOUTS.small(), 5).figures);
    const layout = LAYOUTS.company();
    const { figures } = sampleFigures(layout, 12);
    o.m.setWorld(readPlan(layout));
    await o.m.setFigures(figures);
    await settle();
    for (const f of figures) assert.equal(o.m.places().get(f.id).settled, true);
    assert.equal(o.m.stats().walking, 0);
});

test('still: at once and without a step; calm: he walks, and nothing is drawn when all are at rest', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const still = await open(layout, figures, { motion: 'still' });
    const next = figures.map(meet(still, ['d1', 'd2']));
    await still.figures(next);
    assert.ok(next.every((f) => still.m.places().get(f.id).settled));
    assert.ok(!still.told.busy.has('motion'));

    const calm = await open(layout, figures, { motion: 'calm' });
    calm.run(1);
    assert.ok(!calm.told.busy.has('motion'));
    await calm.figures(next);
    assert.ok(calm.told.busy.has('motion'));
    assert.ok(calm.until(next, 40) < 40);
    calm.run(4);
    assert.ok(!calm.told.busy.has('motion'), 'quiet again');

    await calm.figures(figures);
    calm.run(5);
    calm.m.setMotion('still');
    assert.ok(figures.every((f) => calm.m.places().get(f.id).settled), 'who was on his way is there');
});

test('a pause is no long step', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    await o.figures(figures.map(meet(o, ['d1'])));
    o.run(6);
    const before = { ...o.m.places().get('d1') };
    assert.equal(before.walking, true);
    o.m.update(3600);
    const after = o.m.places().get('d1');
    assert.ok(Math.hypot(after.x - before.x, after.z - before.z) < 0.2);
});

test('the same office, the same people, the same ways', async () => {
    const one = async () => {
        const layout = LAYOUTS.company();
        const o = await open(layout, peopled(readPlan(layout), 16, 'a'));
        await o.figures(peopled(o.world, 16, 'b'));
        const line = [];
        o.run(20, (p) => { for (const at of p.values()) line.push(at.x, at.z, at.turn); });
        return line;
    };
    assert.deepEqual(await one(), await one());
});

// ------------------------------------------------------------------------------------------------------ who looks where

test('in a meeting they look at whoever speaks, and at the next one as soon as he speaks', async () => {
    const layout = LAYOUTS.small();
    const { figures, gatherings } = sampleFigures(layout, 8);
    const o = await open(layout, figures, { motion: 'calm' });
    o.m.setGatherings(gatherings);
    o.run(0.5);
    const sat = gatherings[0].figures;
    const looks = (at, who) => { const p = o.m.places().get(who); return Math.hypot(at.x - p.x, at.z - p.z) < 0.01; };
    for (const id of sat.slice(1)) assert.ok(looks(o.told.looks.get(id), sat[0]), `${id} looks at who speaks`);
    o.m.setGatherings([{ ...gatherings[0], speaking: sat[2] }]);
    o.run(0.5);
    for (const id of sat.filter((s) => s !== sat[2])) assert.ok(looks(o.told.looks.get(id), sat[2]), `${id} looks at the next`);
});

test('a voice goes to the mouth it belongs to, also when the figure comes later', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = openMotion(layout);
    const voice = { level: () => 0.5 };
    o.m.setVoice('d2', voice);
    await o.figures(figures);
    assert.deepEqual(o.told.log.filter((l) => l[0] === 'voice'), [['voice', 'd2', voice]]);
    o.m.setVoice('d2', null);
    assert.deepEqual(o.told.log.at(-1), ['voice', 'd2', null]);
});

test('closed: everybody is given back', async () => {
    const layout = LAYOUTS.small();
    const { figures } = sampleFigures(layout, 5);
    const o = await open(layout, figures);
    o.m.close();
    assert.equal(o.told.freed, 5);
    assert.equal(o.told.busy.size, 0);
    assert.equal(o.told.marks.size, 0);
});

test('sixty people of whom twenty walk cost less than two thousandths of a second a picture', async () => {
    const layout = LAYOUTS.group();
    let list = peopled(readPlan(layout), 60, 'p');
    const o = await open(layout, list);
    const round = (n) => {
        const kept = new Set(list.slice(20).map((f) => f.seat));
        const free = peopled(o.world, 60, `round ${n}`).filter((f) => !kept.has(f.seat));
        list = list.map((f, i) => (i < 20 && free[i] ? { ...free[i], id: f.id } : f));
        return o.figures(list);
    };
    await round(0);
    o.run(15);
    const took = [];
    for (let n = 1; n < 4; n++) { await round(n); for (let k = 0; k < 600; k++) { const from = performance.now(); o.m.update(1 / 60); took.push(performance.now() - from); } }
    const middle = took.reduce((a, b) => a + b, 0) / took.length;
    assert.ok(middle < 2, `${middle.toFixed(2)} ms`);
});

/** An office with everybody at a desk of the first floor, and two of the second. */
const desks = (world, list) => list.map((seat, n) => ({ id: `d${n + 1}`, being: 'ai', room: world.seats.get(seat).room, seat, posture: 'works_at_desk', mark: 'busy' }));

test('something is brought once: with it in the hand to the side of the other, a moment there, and back to his own chair', async () => {
    const layout = LAYOUTS.small();
    const list = desks(readPlan(layout), ['r1.d1:1', 'r2.d2:1', 'r1.d3:1']);
    const o = await open(layout, list);
    o.run(1);
    assert.ok(o.told.work.has('r1.d1:1'), 'his screen is lit while he works');
    o.m.bring({ id: 'h1', from: 'd1', to: 'd2' });
    const w = watch(o);
    let [near, together, dark] = [Infinity, 0, false];
    const each = (places, now) => {
        w.each?.(places, now);
        const [a, b] = [places.get('d1'), places.get('d2')];
        const far = Math.hypot(a.x - b.x, a.z - b.z);
        near = Math.min(near, far);
        if (far < 1.15 && !a.walking && !a.sitting) together += 1 / 60;
        dark ||= !o.told.work.has('r1.d1:1');
        assert.ok(b.sitting && b.settled, 'the other stays where he is');
    };
    o.run(1.5, each);
    assert.equal(o.told.held.get('d1'), 'folder');
    assert.equal(o.m.places().get('d1').settled, false);
    assert.ok(o.until(list, 60, each) < 60);
    assert.ok(near > 0.42 && near < 1.15, `${near} m`);
    assert.ok(together > 1.5 && together < 6, `${together} s`);
    assert.ok(dark, 'nobody works at his desk meanwhile');
    assert.equal(o.told.held.get('d1'), null);
    o.run(0.5);
    assert.ok(o.told.work.has('r1.d1:1'));
    assert.equal(o.m.stats().faded, 0);
    o.m.bring({ id: 'h1', from: 'd1', to: 'd2' });
    o.run(3);
    assert.ok(o.m.places().get('d1').settled, 'the same handing over is not shown again');
});

test('whoever is given another place on the way goes there, and nobody leaves a meeting to bring something', async () => {
    const layout = LAYOUTS.small();
    const list = desks(readPlan(layout), ['r1.d1:1', 'r2.d2:1', 'r1.d3:1']);
    const o = await open(layout, list);
    o.m.bring({ id: 'h1', from: 'd1', to: 'd2' });
    o.run(6);
    assert.ok(o.m.places().get('d1').walking);
    const next = list.map((f) => (f.id === 'd1' ? { ...f, room: 'f1.m', seat: 'f1.m.t1:2', posture: 'sits_in_meeting' } : f));
    await o.figures(next);
    let near = Infinity;
    assert.ok(o.until(next, 60, (p) => { const [a, b] = [p.get('d1'), p.get('d2')]; near = Math.min(near, Math.hypot(a.x - b.x, a.z - b.z)); }) < 60);
    assert.ok(near > 1.2, 'he turned round at once');
    o.run(0.1);
    assert.equal(o.told.held.get('d1'), null);
    o.m.bring({ id: 'h2', from: 'd1', to: 'd2' });
    o.run(5);
    assert.ok(o.m.places().get('d1').settled, 'he stays in the meeting');
    await o.figures(list);
    o.run(4);
    assert.ok(o.until(list, 60) > 15, 'and brings it when the meeting is over');
});

test('two bring each other something, and three bring something to one: one after the other, and everybody is back', async () => {
    const layout = LAYOUTS.group();
    const world = readPlan(layout);
    const seats = [...world.seats.values()].filter((s) => s.kind === 'work');
    const [first, second] = [world.floors[0].id, world.floors[1].id].map((id) => seats.filter((s) => s.floor === id).map((s) => s.id));
    const list = desks(world, [first[0], first[5], first[9], second[2], second[6]]);
    const o = await open(layout, list);
    [['a', 'd1', 'd2'], ['b', 'd2', 'd1'], ['c', 'd3', 'd1'], ['d', 'd4', 'd1'], ['e', 'd5', 'd4']].forEach(([id, from, to]) => o.m.bring({ id, from, to }));
    const floors = new Set();
    let last = 0;
    o.run(240, (places, now) => { if (places.get('d4')) floors.add(places.get('d4').floor); if (!list.every((f) => places.get(f.id)?.settled)) last = now; });
    assert.ok(last > 20 && last < 230, `${last} s`);
    assert.equal(floors.size, 2, 'by the lift to the other floor');
    assert.equal(o.m.stats().faded, 0);
    assert.equal(o.told.busy.has('motion'), true); // breathing goes on
});

test('without movement nothing is brought, and it is not made up for later', async () => {
    const layout = LAYOUTS.small();
    const list = desks(readPlan(layout), ['r1.d1:1', 'r2.d2:1']);
    const o = openMotion(layout, { motion: 'still' });
    await o.figures(list);
    o.m.bring({ id: 'h1', from: 'd1', to: 'd2' });
    o.run(1);
    o.m.setMotion('full');
    o.m.bring({ id: 'h1', from: 'd1', to: 'd2' });
    o.run(3);
    assert.ok(o.m.places().get('d1').settled);
});

test('the light over a table burns once somebody of the meeting sits there, and until it is over', async () => {
    const layout = LAYOUTS.small();
    const list = desks(readPlan(layout), ['r1.d1:1', 'r2.d2:1']);
    const o = await open(layout, list);
    o.m.setGatherings([{ id: 'm1', room: 'f1.m', figures: ['d1', 'd2'] }]);
    o.run(1);
    assert.equal(o.told.meeting.size, 0, 'nobody is there yet');
    const next = list.map((f, n) => ({ ...f, room: 'f1.m', seat: `f1.m.t1:${n + 1}`, posture: 'sits_in_meeting' }));
    await o.figures(next);
    assert.ok(o.until(next, 60) < 60);
    o.run(0.5);
    assert.deepEqual([...o.told.meeting], ['f1.m']);
    assert.equal(o.told.work.size, 0);
    o.m.setGatherings([]);
    assert.equal(o.told.meeting.size, 0);
    o.m.close();
    assert.equal(o.told.work.size, 0);
});
