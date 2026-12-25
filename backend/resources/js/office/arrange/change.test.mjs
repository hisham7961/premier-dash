/** What can be done to a layout by hand: each tool with what it gives back, the floors it leaves alone, and where a piece clings. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createReader, problemsOfLayout, readPlan, settled } from '../plan.js';
import { LAYOUTS } from '../samples.js';
import { addDoor, addFloor, addPieces, addRoom, alongTheShaft, asSet, changeDoor, changeHouse, changePieces, changeRoom, find, idsOf, moveFloor, moveRoom, moveWall, placeForRoom, removeFloor, removePieces, removeRoom } from './change.js';
import { cling } from './cling.js';
import { freePlace } from './places.js';

/** Two rooms side by side and one before them, by hand: 10 by 8 metres. */
const house = () => ({
    id: 'o', version: 1,
    floors: [{
        id: 'f', label: 'f', width: 10, depth: 8, cut: 0,
        rooms: [
            { id: 'a', label: 'A', kind: 'open', x: 0, z: 0, w: 5, d: 4, walls: { n: 'solid', e: 'solid', s: 'glass', w: 'glass' }, doors: [{ side: 's', at: 4, width: 1 }], pieces: [{ id: 'a.d', kind: 'desk', x: 2, z: 2 }, { id: 'a.b', kind: 'bookshelf', x: 4.8, z: 1.5, turn: 270 }, { id: 'a.h', kind: 'picture', x: 2, z: 0.09 }] },
            { id: 'b', label: 'B', kind: 'open', x: 5, z: 0, w: 5, d: 4, walls: { n: 'solid', e: 'glass', s: 'glass', w: 'glass' }, doors: [{ side: 's', at: 1, width: 1 }], pieces: [{ id: 'b.d', kind: 'desk', x: 8, z: 2 }] },
        ],
        pieces: [{ id: 'in', kind: 'entrance', x: 5, z: 7.9, turn: 180 }, { id: 'up', kind: 'lift', x: 1.2, z: 6.5, turn: 90 }],
    }, { id: 'g', label: 'g', width: 10, depth: 8, cut: 0, rooms: [], pieces: [{ id: 'up2', kind: 'lift', x: 1.2, z: 6.5, turn: 90 }] }],
});

test('the house of these tests can be built', () => assert.deepEqual(problemsOfLayout(house()), []));

test('a piece goes to another place and leaves everything else the very same object', () => {
    const before = house();
    const kept = structuredClone(before);
    const after = changePieces(before, 'f', (p) => (p.id === 'a.d' ? { x: 2.5, z: 2.1 } : null));
    assert.deepEqual(before, kept, 'the one before is as it was');
    assert.deepEqual(find(after, 'a.d').piece, { id: 'a.d', kind: 'desk', x: 2.5, z: 2.1 });
    assert.equal(after.floors[1], before.floors[1]);
    assert.equal(after.floors[0].rooms[1], before.floors[0].rooms[1]);
    assert.equal(after.floors[0].pieces, before.floors[0].pieces);
});

test('a desk that is carried into another room belongs to it, and keeps its number, so its place keeps its own', () => {
    const after = changePieces(house(), 'f', (p) => (p.id === 'a.d' ? { x: 6.4, z: 2 } : null));
    assert.equal(find(after, 'a.d').room.id, 'b');
    assert.equal(find(after, 'a.d').room.pieces.length, 2);
    assert.equal(readPlan(after).seats.get('a.d:1').room, 'b');
    const outside = changePieces(house(), 'f', (p) => (p.id === 'a.d' ? { x: 6.4, z: 6 } : null));
    assert.equal(find(outside, 'a.d').room, null, 'in the open space it belongs to the floor');
});

test('a turn of nothing is not written down, and one round is nothing', () => {
    const turned = changePieces(house(), 'f', (p) => (p.id === 'a.d' ? { turn: 450 } : null));
    assert.equal(find(turned, 'a.d').piece.turn, 90);
    assert.equal('turn' in find(changePieces(turned, 'f', (p) => (p.id === 'a.d' ? { turn: 360 } : null)), 'a.d').piece, false);
});

test('a wall between two rooms gives to one what it takes from the other, with what stands at it, and doors stay where they are', () => {
    const { layout, by } = moveWall(house(), 'a', 'e', 0.5);
    assert.equal(by, 0.5);
    const [a, b] = layout.floors[0].rooms;
    assert.deepEqual([a.x, a.w, b.x, b.w], [0, 5.5, 5.5, 4.5]);
    assert.equal(find(layout, 'a.b').piece.x, 5.3, 'the shelf at that wall goes with it');
    assert.equal(find(layout, 'a.d').piece.x, 2, 'the desk in the middle of the room does not');
    assert.equal(find(layout, 'b.d').piece.x, 8);
    assert.equal(a.doors[0].at, 4);
    assert.equal(b.doors[0].at + b.x, 6, 'the door of the other room is where it was in the house');
});

test('a wall goes no further than the outline of the house and leaves the other room a metre and a half', () => {
    assert.equal(moveWall(house(), 'a', 'e', 9).by, 3.5);
    assert.equal(moveWall(house(), 'a', 'e', -9).by, -3.5);
    assert.equal(moveWall(house(), 'a', 'w', -1).by, 0);
    assert.equal(moveWall(house(), 'a', 's', 9).by, 4);
    const alone = moveWall(house(), 'a', 'e', 0.5, { alone: true }).layout;
    assert.equal(alone.floors[0].rooms[1].x, 5);
    assert.match(problemsOfLayout(alone)[0], /rooms a and b: one on the other/);
});

test('a room goes with all that is in it, and not out of the house', () => {
    const after = moveRoom(house(), 'a', 1.2, 3);
    assert.deepEqual([after.floors[0].rooms[0].x, after.floors[0].rooms[0].z], [1.2, 3]);
    assert.deepEqual([find(after, 'a.d').piece.x, find(after, 'a.d').piece.z], [3.2, 5]);
    assert.equal(moveRoom(house(), 'a', 0, 20).floors[0].rooms[0].z, 4);
    const same = house();
    assert.equal(moveRoom(same, 'a', -3, 0), same, 'nothing has changed where it cannot go');
});

test('a door goes along its wall, to its end and no further; another is added and taken away', () => {
    assert.equal(find(changeDoor(house(), 'a/1', { at: 9 }), 'a/1').door.at, 4.5);
    assert.deepEqual(find(changeDoor(house(), 'a/1', { side: 'w', at: 2 }), 'a/1').door, { side: 'w', at: 2, width: 1 });
    const { id, layout } = addDoor(house(), 'b', { side: 'e', at: 2 });
    assert.equal(id, 'b/2');
    assert.equal(find(layout, 'b/2').door.side, 'e');
});

test('fields of a room: one wall at a time, and what is taken away is gone', () => {
    const after = changeRoom(house(), 'a', { finish: 'walnut', walls: { s: 'open' }, names: { en: 'Law', ar: 'القانون' } });
    assert.deepEqual(after.floors[0].rooms[0].walls, { n: 'solid', e: 'solid', s: 'open', w: 'glass' });
    assert.equal('finish' in changeRoom(after, 'a', { finish: null }).floors[0].rooms[0], false);
    assert.equal(after.floors[0].rooms[1], find(after, 'b').room);
});

test('what is added has a name nobody has, that the office does not keep for itself', () => {
    let layout = house();
    for (let n = 0; n < 40; n++) { const { id, layout: next } = addRoom(layout, 'g', { kind: 'open', w: 2, d: 2, pieces: [{ key: 'k1', kind: 'desk', x: 1, z: 1 }] }); assert.match(id, /^p-[a-z0-9]{7}$/); layout = next; }
    assert.equal(idsOf(layout).size, 2 + 2 + 7 + 80);
});

test('a room becomes a set and a set becomes a room: the same furniture, no name, no department, new numbers', () => {
    const from = changeRoom(house(), 'b', { department: 7 });
    const set = asSet(find(from, 'b').room);
    assert.deepEqual(set.pieces, [{ key: 'k1', kind: 'desk', x: 3, z: 2 }]);
    assert.ok(!('department' in set) && !('id' in set) && !('label' in set));
    const { id, layout } = addRoom(house(), 'g', set, { x: 2, z: 1 });
    const { room } = find(layout, id);
    assert.deepEqual([room.x, room.z, room.pieces[0].x, room.pieces[0].z], [2, 1, 5, 3]);
    assert.notEqual(room.pieces[0].id, 'b.d');
});

test('a floor is added with the outline of the house and its lift where the others have it; the ground floor stays below', () => {
    const { id, layout } = addFloor(house(), { at: 0 });
    assert.deepEqual(layout.floors.map((f) => f.id), ['f', id, 'g']);
    const lift = layout.floors[1].pieces.find((p) => p.kind === 'lift');
    assert.deepEqual([lift.x, lift.z, lift.turn], [1.2, 6.5, 90]);
    assert.deepEqual(problemsOfLayout(layout), []);
    const like = addFloor(house(), { like: 'f' });
    assert.equal(like.layout.floors[2].rooms.length, 2);
    assert.ok(!like.layout.floors[2].pieces.some((p) => p.kind === 'entrance'));
    assert.deepEqual(problemsOfLayout(like.layout), []);
    assert.deepEqual(moveFloor(like.layout, like.id, 1).floors.map((f) => f.id), ['f', like.id, 'g']);
    assert.equal(moveFloor(like.layout, 'f', 2), like.layout);
    assert.equal(removeFloor(like.layout, 'g').floors.length, 2);
});

test('a house of one floor gets a lift with its second', () => {
    const one = { ...house(), floors: [{ ...house().floors[0], pieces: house().floors[0].pieces.filter((p) => p.kind !== 'lift') }] };
    const { layout } = addFloor(one);
    assert.ok(layout.floors[1].pieces.some((p) => p.kind === 'lift'));
    assert.match(problemsOfLayout(layout).join(), /floor f: no lift/, 'and the law tells that it is missing below');
});

test('the lift goes on all floors to the same place', () => {
    const was = find(house(), 'up').piece;
    const after = alongTheShaft(changePieces(house(), 'f', (p) => (p.id === 'up' ? { x: 1.2, z: 6 } : null)), 'f', was, { x: 1.2, z: 6, turn: 90 });
    assert.equal(find(after, 'up2').piece.z, 6);
});

test('the outline of the house changes on every floor, and the entrance stays in front', () => {
    const after = changeHouse(house(), { width: 12, depth: 9 });
    assert.ok(after.floors.every((f) => f.width === 12 && f.depth === 9));
    assert.equal(find(after, 'in').piece.z, 8.9);
    assert.equal(find(after, 'up').piece.z, 6.5);
    assert.deepEqual(problemsOfLayout(after), []);
});

test('what is taken away is gone, and floors without it are the same', () => {
    const before = house();
    const after = removePieces(before, ['a.d', 'b.d']);
    assert.equal(find(after, 'a.d'), null);
    assert.equal(after.floors[1], before.floors[1]);
    assert.equal(find(removeRoom(before, 'a'), 'a.b'), null);
});

test('a floor that did not change is not read again; one that comes anew from the server is known again', () => {
    const reader = createReader();
    const before = LAYOUTS.group();
    const first = reader.read(before);
    const after = changePieces(before, before.floors[0].id, (p) => (p.kind === 'desk' ? { x: p.x + 0.1 } : null));
    const second = reader.read(after);
    assert.notEqual(second.floors[0], first.floors[0]);
    for (let n = 1; n < first.floors.length; n++) assert.equal(second.floors[n], first.floors[n]);
    assert.deepEqual([...second.seats.values()], [...readPlan(after).seats.values()]);
    const again = settled(structuredClone(after), after);
    assert.ok(again.floors.every((f, n) => f === after.floors[n]));
});

test('problems are told with what they are about, in the words of the server, and an id is told twice over the whole house', () => {
    const broken = addPieces(house(), 'g', [{ id: 'a.d', kind: 'rug', x: 5, z: 4 }]);
    assert.deepEqual(createReader().problems(broken), [{ code: 'twice', on: 'piece', id: 'a.d', other: null, line: 'piece a.d: twice', floor: 'g' }]);
    const on = changePieces(house(), 'f', (p) => (p.id === 'a.d' ? { x: 4.1, z: 1.5 } : null));
    const [first] = createReader().problems(on);
    assert.deepEqual([first.code, first.on, first.id, first.other], ['one_on_the_other', 'piece', 'a.b', 'a.d']);
});

// ------------------------------------------------------------------------------------------------------------- clinging

const floor = () => readPlan(house()).floors[0];

test('ten centimetres at a time, and only those without clinging', () => {
    assert.deepEqual((({ x, z }) => [x, z])(cling(floor(), { id: 'n', kind: 'plant_low', x: 3.34, z: 2.96 }, { snap: false })), [3.3, 3]);
});

test('a desk comes to stand edge at edge with its neighbour, in line with it, and says along which line', () => {
    const at = cling(floor(), { id: 'n', kind: 'desk', x: 3.55, z: 2.07 });
    assert.deepEqual([at.x, at.z], [3.6, 2], '1.6 m wide, beside the one at 2.0');
    assert.ok(at.guides.some((g) => g.z1 === g.z2));
});

test('a shelf that comes to a wall turns its back to it and stands at it; turned by hand it stays turned', () => {
    const west = cling(floor(), { id: 'n', kind: 'bookshelf', x: 0.4, z: 3 });
    assert.deepEqual([west.x, west.turn, west.wall], [0.21, 90, 'w']); // half of 0.35 and three centimetres
    const back = cling(floor(), { id: 'n', kind: 'bookshelf', x: 3.4, z: 0.3 });
    assert.deepEqual([back.z, back.turn], [0.21, 0]);
    assert.equal(cling(floor(), { id: 'n', kind: 'bookshelf', x: 0.4, z: 3 }, { mayTurn: false }).turn, 0);
});

test('a picture hangs on a wall wherever the hand is, looks into the room, and does not leave the wall at its end', () => {
    const north = cling(floor(), { id: 'n', kind: 'picture', x: 3.8, z: 0.9 });
    assert.deepEqual([north.z, north.turn, north.wall], [0.09, 0, 'n']);
    const east = cling(floor(), { id: 'n', kind: 'picture', x: 4.7, z: 2.4 });
    assert.deepEqual([east.x, east.turn], [4.92, 270]);
    assert.equal(cling(floor(), { id: 'n', kind: 'picture', x: 0.1, z: 0.2 }).x, 0.86);
    const beside = cling(floor(), { id: 'n', kind: 'picture', x: 3.65, z: 0.3 });
    assert.equal(beside.x, 3.72, 'a hand between it and the one that hangs at 2.0');
});

test('the entrance stays in the front, and finds the middle', () => {
    const at = cling(floor(), { id: 'in', kind: 'entrance', x: 5.08, z: 3 });
    assert.deepEqual([at.x, at.z, at.turn], [5, 7.9, 180]);
});

test('a free place is one the law has nothing against, in the room that was meant', () => {
    const layout = house();
    const reader = createReader();
    const read = reader.read(layout).floors[0];
    for (const kind of ['desk', 'bookshelf', 'picture', 'sofa', 'plant_tall', 'rug', 'table_round_4']) {
        const make = (p) => addPieces(layout, 'f', [{ id: 'n', kind, ...p }]);
        const at = freePlace(read, kind, { x: 7.5, z: 2 }, (p) => !reader.problems(make(p)).length, { room: read.rooms[1] });
        assert.ok(at, kind);
        assert.equal(find(make(at), 'n').room?.id, 'b', kind);
        assert.deepEqual(problemsOfLayout(make(at)), [], kind);
    }
    assert.equal(freePlace(read, 'table_oval_14', { x: 7.5, z: 2 }, () => true, { room: read.rooms[1] }), null);
});

test('a place for a room is free of rooms, of the lift and of the entrance', () => {
    const spot = placeForRoom(house().floors[0], 3, 2, { x: 5, z: 6 });
    const { layout, id } = addRoom(house(), 'f', { kind: 'open', w: 3, d: 2, walls: { n: 'open' }, pieces: [] }, spot);
    assert.ok(find(layout, id));
    assert.ok(!problemsOfLayout(layout).some((p) => p.startsWith('rooms') || p.startsWith('room')));
    assert.equal(placeForRoom(house().floors[0], 9, 5), null);
});
