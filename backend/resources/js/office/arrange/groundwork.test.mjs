/** What is not built anew must be what would have been built: the law, the light and the people after a change, against the same from nothing. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createReader, FURNITURE, problemsOfLayout, readPlan } from '../plan.js';
import { LAYOUTS, sampleFigures } from '../samples.js';
import { openMotion } from '../motion/stand-in.mjs';
import { seeded } from '../motion/random.js';
import { reckon } from '../stage/lamps.js';
import { wallBoxes } from '../stage/walls.js';
import { addPieces, changePieces, find, moveWall, newId, removePieces } from './change.js';

/** Something at random, right or wrong. */
function other(layout, random) {
    const floor = layout.floors[Math.floor(random() * layout.floors.length)];
    const pieces = [...floor.rooms.flatMap((r) => r.pieces ?? []), ...(floor.pieces ?? [])];
    const one = pieces[Math.floor(random() * pieces.length)];
    const kinds = Object.keys(FURNITURE);
    const dice = random();
    if (dice < 0.5) return changePieces(layout, floor.id, (p) => (p.id === one.id ? { x: p.x + (random() - 0.5) * 3, z: p.z + (random() - 0.5) * 3, turn: Math.floor(random() * 4) * 90 } : null));
    if (dice < 0.65) return removePieces(layout, [one.id]);
    if (dice < 0.8) return addPieces(layout, floor.id, [{ id: newId(layout), kind: kinds[Math.floor(random() * kinds.length)], x: random() * floor.width, z: random() * floor.depth }]);
    const room = floor.rooms[Math.floor(random() * floor.rooms.length)];
    return room ? moveWall(layout, room.id, 'nesw'[Math.floor(random() * 4)], (random() - 0.5) * 2).layout : layout;
}

test('after sixty changes the law says the same as if it had never seen the house, and reads the same places', () => {
    const random = seeded('sixty changes');
    for (const start of [LAYOUTS.company(), LAYOUTS.group()]) {
        const reader = createReader();
        let layout = start;
        let wrong = 0;
        for (let n = 0; n < 60; n++) {
            layout = n % 12 === 11 ? start : other(layout, random);
            const lines = reader.problems(layout).map((p) => p.line);
            assert.deepEqual(lines, problemsOfLayout(structuredClone(layout)));
            wrong += lines.length;
        }
        assert.ok(wrong > 20, 'and it was not always silent');
        assert.deepEqual(reader.read(layout).seats, readPlan(structuredClone(layout)).seats);
        assert.deepEqual(reader.read(layout).pieces, readPlan(structuredClone(layout)).pieces);
    }
});

test('the light of a changed floor is to the last number the light from nothing', () => {
    const before = readPlan(LAYOUTS.company()).floors[0];
    const lamp = before.pieces.find((p) => p.kind === 'floor_lamp');
    const known = reckon(before, wallBoxes(before).windows);
    for (const layout of [changePieces(LAYOUTS.company(), before.id, (p) => (p.id === lamp.id ? { x: p.x + 0.4 } : null)), moveWall(LAYOUTS.company(), before.rooms[1].id, 'e', -0.3).layout, removePieces(LAYOUTS.company(), [lamp.id])]) {
        const floor = readPlan(layout).floors[0];
        const [quick, plain] = [reckon(floor, wallBoxes(floor).windows, known), reckon(floor, wallBoxes(floor).windows)];
        assert.deepEqual([quick.wide, quick.deep], [plain.wide, plain.deep]);
        let far = 0;
        for (let n = 0; n < plain.base.length; n++) far = Math.max(far, Math.abs(plain.base[n] - quick.base[n]));
        assert.ok(far < 1e-6, String(far));
    }
});

test('somebody arranges: whoever sits is taken along with the desk and does not get up, and all others go on as if nothing had happened', async () => {
    const start = LAYOUTS.company();
    const { figures } = sampleFigures(start, 14);
    const o = openMotion(start);
    await o.figures(figures);
    assert.ok(o.until(figures, 60) < 60);
    const who = figures.find((f) => f.posture === 'works_at_desk');
    const desk = who.seat.split(':')[0];
    const reader = createReader();
    reader.read(start);
    const before = new Map([...o.m.places()].map(([id, p]) => [id, { ...p }]));
    const at = find(start, desk);
    // the picture alone, while the desk is in the hand
    o.m.carry((id) => (id === desk ? (p) => ({ ...p, z: p.z + 0.4 }) : null));
    o.run(0.1);
    assert.ok(Math.abs(o.m.places().get(who.id).z - before.get(who.id).z - 0.4) < 0.02);
    o.m.carry(null);
    const after = changePieces(start, at.floor.id, (p) => (p.id === desk ? { z: p.z + 0.4 } : null));
    const acts = new Map([...o.told.acts].map(([id, list]) => [id, list.length]));
    o.m.changeWorld(reader.read(after));
    await o.figures(figures);
    o.run(0.2, (places) => { for (const f of figures) assert.ok(!places.get(f.id).walking, `${f.id} walks`); });
    for (const f of figures) {
        const [was, now] = [before.get(f.id), o.m.places().get(f.id)];
        assert.ok(now.sitting === was.sitting, f.id);
        assert.ok(Math.abs(now.x - was.x) < 0.01 && Math.abs(now.z - was.z - (f.id === who.id ? 0.4 : 0)) < 0.01, `${f.id} ${now.z - was.z}`);
    }
    assert.ok(acts.size > 0);
    // and his desk is taken away: he gets up and does not work any more
    const without = removePieces(after, [desk]);
    o.m.changeWorld(reader.read(without));
    const list = figures.map((f) => (f.id === who.id ? { ...f, seat: null, posture: 'stands_idle' } : f));
    await o.figures(list);
    assert.ok(o.until(list, 40) < 40);
    assert.equal(o.m.places().get(who.id).sitting, false);
});

test('on another floor nobody notices', async () => {
    const start = LAYOUTS.group();
    const { figures } = sampleFigures(start, 24, { spread: true });
    const o = openMotion(start);
    await o.figures(figures);
    o.until(figures, 90);
    const world = readPlan(start);
    const reader = createReader();
    reader.read(start);
    const [ground, above] = world.floors;
    const piece = ground.pieces.find((p) => p.kind === 'desk');
    const before = new Map([...o.m.places()].map(([id, p]) => [id, { ...p }]));
    o.m.changeWorld(reader.read(changePieces(start, ground.id, (p) => (p.id === piece.id ? { x: p.x + 0.1 } : null))));
    await o.figures(figures);
    for (const [id, p] of o.m.places()) if (p.floor === above.id) assert.deepEqual([p.x, p.z, p.turn], [before.get(id).x, before.get(id).z, before.get(id).turn]);
});

test('another person chosen for somebody stands in the same place, and the one before is given back', async () => {
    const start = LAYOUTS.small();
    const { figures } = sampleFigures(start, 3);
    const o = openMotion(start);
    await o.figures(figures);
    o.until(figures, 60);
    const before = { ...o.m.places().get(figures[0].id) };
    const freed = o.told.freed;
    await o.figures(figures.map((f, n) => (n ? f : { ...f, look: { ...f.look, cast: f.look?.cast === 'w03' ? 'w04' : 'w03' } })));
    o.run(0.1);
    assert.equal(o.told.freed, freed + 1);
    assert.deepEqual([o.m.places().get(figures[0].id).x, o.m.places().get(figures[0].id).z, o.m.places().get(figures[0].id).sitting], [before.x, before.z, before.sitting]);
});
