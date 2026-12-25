import test from 'node:test';
import assert from 'node:assert/strict';
import { problemsOfFigures } from './contract.js';
import { FURNITURE, isFree, problemsOfLayout, readPlan, tableOf, turned } from './plan.js';
import { LAYOUTS, sampleFigures } from './samples.js';

const room = (id, x, z, w, d, more = {}) => ({ id, label: id, kind: 'meeting', x, z, w, d, ...more });
const floor = (rooms, more = {}) => ({ id: 'f1', label: '', width: 10, depth: 8, rooms, pieces: [{ id: 'in', kind: 'entrance', x: 9, z: 7.5, turn: 180 }], ...more });
const of = (...floors) => ({ id: 'x', version: 1, floors });

test('a turn of ninety faces to the right', () => {
    const at = turned(0, 1, 90);
    assert.ok(Math.abs(at.x - 1) < 1e-9 && Math.abs(at.z) < 1e-9);
});

test('two rooms that touch share one wall, the stronger of the two, and a door cuts it for both', () => {
    const world = readPlan(of(floor([
        room('a', 0, 0, 4, 4, { walls: { e: 'glass' }, doors: [{ side: 'e', at: 2, width: 1 }] }),
        room('b', 4, 0, 4, 4, { walls: { w: 'solid' } }),
    ])));
    const between = world.floors[0].walls.filter((w) => w.axis === 'z' && w.x1 === 4);
    assert.deepEqual(between.map((w) => [w.kind, w.z1, w.z2, w.rooms]), [['solid', 0, 1.5, ['a', 'b']], ['solid', 2.5, 4, ['a', 'b']]]);
    assert.deepEqual(world.floors[0].doors.map((d) => [d.x, d.z, d.axis, d.rooms]), [[4, 2, 'z', ['a', 'b']]]);
});

test('a place turns with its furniture, and the spots to sit down from are free', () => {
    const world = readPlan(of(floor([room('a', 0, 0, 6, 6, { doors: [{ side: 's', at: 3, width: 1 }], pieces: [{ id: 'd1', kind: 'desk', x: 3, z: 3, turn: 90 }] })])));
    const seat = world.seats.get('d1:1');
    assert.deepEqual([seat.x, seat.z, seat.turn, seat.room, seat.kind], [2.28, 3, 90, 'a', 'work']);
    assert.ok(seat.approach.length > 0);
    for (const p of seat.approach) assert.ok(isFree(world.floors[0], p.x, p.z));
    assert.equal(isFree(world.floors[0], 3, 3), false);
});

test('a table is filled from its head, then on both sides in turn: never six on one side and nobody opposite', () => {
    for (const [name, kind] of Object.entries(FURNITURE).filter(([, k]) => k.seats.some((s) => s.kind === 'meet'))) {
        const by = new Map(kind.seats.map((s) => [s.key, s]));
        assert.deepEqual([...kind.order].sort(), [...by.keys()].sort(), `${name}: every place once`);
        const taken = kind.order.map((key) => by.get(key));
        assert.ok(Math.abs(taken[0].x) === Math.max(...kind.seats.map((s) => Math.abs(s.x))) && Math.abs(taken[0].z) < 0.01, `${name}: whoever leads sits at the head`);
        for (let n = 2; n <= taken.length; n++) {
            const of = (side) => taken.slice(0, n).filter((s) => Math.sign(Math.round(s.z * 10)) === side).length;
            assert.ok(Math.abs(of(1) - of(-1)) <= 1, `${name}: ${n} sit ${of(-1)} behind and ${of(1)} in front`);
        }
    }
    const world = readPlan(LAYOUTS.group());
    // By hand, the long table of fourteen: its west end, then the second place of each side.
    assert.deepEqual(tableOf(world, 'f1.m').slice(0, 3).map((s) => s.id), ['f1.m.t1:14', 'f1.m.t1:2', 'f1.m.t1:12']);
    assert.deepEqual(tableOf(world, 'r7'), [], 'nobody meets where there is no table for it');
});

test('what cannot be built is named', () => {
    const said = problemsOfLayout(of(floor([
        room('a', 0, 0, 4, 4, { pieces: [{ id: 'd1', kind: 'desk', x: 0.2, z: 2 }, { id: 'd2', kind: 'throne', x: 1, z: 1 }] }),
        room('b', 3, 0, 4, 4, { doors: [{ side: 's', at: 3.9, width: 1 }] }),
        room('c', 8, 5, 4, 4, { walls: { n: 'open' }, pieces: [{ id: 't1', kind: 'table_round_4', x: 9, z: 6.5 }, { id: 't2', kind: 'table_round_4', x: 9.5, z: 6.5 }] }),
    ])));
    for (const words of ['room a: no way in', 'piece d1: through a wall', 'piece d2: kind throne', 'rooms a and b: one on the other', 'room b: a door beside its wall', 'room c: outside its floor', 'pieces t1 and t2: one on the other']) {
        assert.ok(said.includes(words), `${words} in ${said.join('; ')}`);
    }
});

test('a door with a board before it is no way in, and the places behind it are named', () => {
    const behind = (z, turn) => of(floor([room('a', 0, 0, 6, 6, { doors: [{ side: 's', at: 3, width: 1 }], pieces: [{ id: 't1', kind: 'table_round_4', x: 3, z: 2.9 }, { id: 'b1', kind: 'review_wall', x: 3, z, turn }] })]));
    assert.deepEqual(problemsOfLayout(behind(0.2, 0)), []);
    const said = problemsOfLayout(behind(5.8, 180));
    assert.ok(said.includes('seat t1:1: no way to it from the entrance or the lift'), said.join('; '));
});

for (const [name, count] of [['small', 8], ['company', 30], ['group', 60]]) {
    test(`the invented office "${name}" can be built and peopled`, () => {
        const layout = LAYOUTS[name]();
        assert.deepEqual(problemsOfLayout(layout), []);
        const world = readPlan(layout);
        const { figures, gatherings } = sampleFigures(layout, count);
        assert.deepEqual(problemsOfFigures(figures, world.seats, world.rooms), []);
        assert.ok(figures.length >= Math.min(count, 21), String(figures.length));
        for (const g of gatherings) for (const id of g.figures) assert.equal(figures.find((f) => f.id === id).room, g.room);
    });
}
