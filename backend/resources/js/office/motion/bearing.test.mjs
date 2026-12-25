/** How people carry themselves: their feet, what they have in the hand, who goes beside whom, and everybody in a house seen from outside. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { LAYOUTS, sampleFigures } from '../samples.js';
import { readPlan, tableOf } from '../plan.js';
import { feet, peopleOf } from './bodies.mjs';
import { openMotion, settle, watch } from './stand-in.mjs';

const desk = (world, seat, n) => ({ id: `d${n + 1}`, being: 'ai', look: { cast: n % 2 ? 'm01' : 'w01' }, room: world.seats.get(seat).room, seat, posture: 'works_at_desk', mark: 'busy' });
const meets = (list, seats) => list.map((f, n) => (seats[n] ? { ...f, room: seats[n].room, seat: seats[n].id, posture: 'sits_in_meeting' } : f));
const until = async (o, list, most, each) => { let took = 0; while (took < most) { took += o.until(list, 1, each) === Infinity ? 1 : 0; await new Promise((r) => { setTimeout(r, 0); }); if (list.every((f) => o.m.places().get(f.id)?.settled)) return took; } return Infinity; };

test('with real bodies: from the desk to the table and back again, one foot always stands still on the floor', async () => {
    const people = peopleOf();
    await people.ready();
    for (let n = 0; n < 200 && !['women', 'men'].every((k) => k); n++) await settle();
    await new Promise((r) => { setTimeout(r, 1200); }); // the second file of the movements
    const o = openMotion(LAYOUTS.small(), { people, px: 90 });
    const list = ['r1.d1:1', 'r1.d2:1', 'r2.d1:1', 'r3.d1:1'].map((s, n) => desk(o.world, s, n));
    await o.m.setFigures(list);
    const dt = 1 / 30;
    o.run(1, null, dt);
    const stand = feet(o.m.crowd, dt);
    const there = meets(list, tableOf(o.world, o.layout.floors[0].rooms.find((r) => r.kind === 'meeting').id));
    for (const next of [there, list]) { o.m.setFigures(next); await settle(); assert.ok(o.until(next, 60, stand.each, dt) < 60); }
    const [walk, sit, up, turn] = ['walk', 'lower', 'rise', 'settle'].map((k) => stand.by.get(k).sort((a, b) => a - b));
    const part = (all, p) => all[Math.floor(all.length * p)];
    assert.ok(walk.length > 600, `${walk.length} pictures of walking`);
    // without it the foot that stands goes along with 0.2 to 0.4 metres a second, and with a whole one where somebody slows down
    assert.ok(part(walk, 0.5) < 0.02 && part(walk, 0.9) < 0.15, `walking: ${part(walk, 0.5)} and ${part(walk, 0.9)}`);
    for (const [what, all] of [['sitting down', sit], ['getting up', up], ['turning', turn]]) assert.ok(part(all, 0.8) < 0.1, `${what}: ${part(all, 0.8)}`);
    o.m.close();
    people.close();
});

test('to a meeting one takes something along, it lies before him there, and back at his desk he puts it away', async () => {
    const o = openMotion(LAYOUTS.company());
    const list = ['r1.d1:1', 'r1.d2:1', 'r1.d3:1', 'r2.d1:1', 'r2.d2:1', 'r2.d3:1'].map((s, n) => desk(o.world, s, n));
    await o.figures(list);
    o.run(2);
    assert.ok(list.every((f) => !o.told.held.get(f.id)), 'nobody at his desk has anything in the hand');
    const there = meets(list, tableOf(o.world, 'f1.m'));
    await o.figures(there);
    assert.ok(o.until(there, 60) < 60);
    const has = list.map((f) => o.told.held.get(f.id) ?? null);
    assert.ok(has.filter(Boolean).length >= 3, String(has));
    assert.ok(has.every((h) => [null, 'folder', 'tablet', 'cup'].includes(h)));
    await o.figures(list);
    let carried = 0;
    assert.ok(o.until(list, 60, (places) => { if ([...places].some(([id, p]) => p.walking && o.told.held.get(id))) carried += 1; }) < 60);
    assert.ok(carried > 100, 'on the way back it is in the hand');
    o.run(4);
    assert.deepEqual(list.map((f) => o.told.held.get(f.id) ?? null), list.map(() => null), 'on a desk lies only what waits there');
});

test('what is brought goes from the hand of the one to the other, who reads in it for a while and puts it away', async () => {
    const o = openMotion(LAYOUTS.small());
    const list = ['r1.d1:1', 'r2.d2:1'].map((s, n) => desk(o.world, s, n));
    await o.figures(list);
    o.run(1);
    o.m.bring({ id: 'h1', from: 'd1', to: 'd2', thing: 'tablet' });
    const seen = [];
    o.run(45, () => { const now = `${o.told.held.get('d1') ?? '-'} ${o.told.held.get('d2') ?? '-'}`; if (seen.at(-1) !== now) seen.push(now); });
    assert.deepEqual(seen, ['tablet -', '- tablet', '- -']);
    assert.deepEqual(o.told.acts.get('d2').map((a) => a.action).filter((a, n, all) => a !== all[n - 1]), ['type', 'sit', 'read', 'type']);
    assert.ok(o.m.places().get('d2').settled, 'he never left his place');
});

test('two who go to the same meeting at the same time go beside each other where there is room, and through the door one after the other', async () => {
    const o = openMotion(LAYOUTS.group());
    // the far wing of the floor: there is a long way to the lantern
    const list = ['r1.d1:1', 'r1.d2:1'].map((s, n) => desk(o.world, s, n));
    await o.figures(list);
    o.run(1);
    const there = meets(list, tableOf(o.world, 'f1.m'));
    const seen = watch(o);
    let [beside, door] = [0, Infinity];
    const way = o.world.floors[0].doors.find((d) => d.rooms.includes('f1.m'));
    await o.figures(there);
    assert.ok(o.until(there, 60, (places, now) => {
        seen.each(places, now);
        const [a, b] = o.m.crowd.people;
        const v = Math.hypot(a.vx, a.vz);
        if (a.walking && b.walking && v > 0.5) {
            const [x, z] = [b.x - a.x, b.z - a.z];
            const [along, across] = [Math.abs(x * a.vx + z * a.vz) / v, Math.abs(x * a.vz - z * a.vx) / v];
            if (along < 0.45 && across > 0.5 && across < 1.1) beside += 1 / 60;
        }
        if (Math.hypot(a.x - way.x, a.z - way.z) < 0.3 || Math.hypot(b.x - way.x, b.z - way.z) < 0.3) door = Math.min(door, Math.hypot(a.x - b.x, a.z - b.z));
    }) < 60);
    assert.ok(beside > 2, `${beside.toFixed(1)} s beside each other`);
    assert.ok(door > 0.55, `${door} m from each other in the door`);
    assert.deepEqual([seen.wall, seen.together, seen.jump].map((l) => l.slice(0, 2)), [[], [], []]);
});

test('seen from outside everybody on every floor is moved at each picture, and whoever walks up there does not go in leaps', async () => {
    const layout = LAYOUTS.group();
    const o = openMotion(layout, { all: () => layout.floors.map((f) => f.id) });
    const { figures } = sampleFigures(layout, 60, { spread: true });
    assert.equal(new Set(figures.map((f) => o.world.rooms.get(f.room).floor)).size, 5, 'people on all five floors');
    await o.figures(figures);
    o.run(1);
    const up = figures.find((f) => o.world.rooms.get(f.room).floor === 'f4' && f.posture === 'works_at_desk');
    const free = [...readPlan(layout).seats.values()].find((s) => s.floor === 'f4' && s.kind === 'work' && s.room !== up.room && !figures.some((f) => f.seat === s.id));
    const next = figures.map((f) => (f === up ? { ...f, room: free.room, seat: free.id } : f));
    await o.figures(next);
    let [most, last, stood] = [0, null, 0];
    assert.ok(o.until(next, 60, (places) => {
        const p = places.get(up.id);
        const far = last ? Math.hypot(p.x - last.x, p.z - last.z) : 0;
        if (last && p.walking && last.walking && far === 0) stood += 1; else stood = Math.min(stood, 60);
        most = Math.max(most, far);
        last = { x: p.x, z: p.z, walking: p.walking };
    }) < 60);
    assert.ok(most < (1.25 * 1.25) / 60 + 0.002, `${most} m in one picture`);
});
