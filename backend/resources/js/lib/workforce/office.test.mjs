/* What a page reads out of the picture of an office, and where the words over it stand. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { STANDINGS, among, asDrawn, asHouse, floorOf, followed, handsOf, hourIn, needsSomebody, pickedIn, roundThrough, signOf, standingsOf } from './office.js';
import { ACCENTS, CLOTHS } from '../../office/cast/dress.js';
import { besideTheHouse, inTheirRoom, namesOver, onTheirBoards, signs, withoutCovering } from './plates.js';
import { standApart } from '../../office/standing.js';
import { FIGURES, after, figure, houses, now } from '../../testing/workforceOffice.mjs';
import { MARKS } from '../../office/contract.js';

const STATES = ['working', 'meeting', 'reviewing', 'waiting_answer', 'waiting_approval', 'queued', 'available', 'paused', 'stopping', 'blocked', 'failed', 'done', 'off', 'unknown'];
const picture = () => now().data;

test('every state a figure can have stands in one count and no more', () => {
    for (const state of STATES) assert.equal(STANDINGS.filter(({ states }) => states.includes(state)).length, 1, state);
    assert.equal(STANDINGS.flatMap(({ states }) => states).length, STATES.length);
    const counted = standingsOf(FIGURES);
    assert.equal(counted.reduce((sum, { count }) => sum + count, 0), FIGURES.length);
    assert.ok(counted.every(({ count, always }) => always || count > 0));
});

test('whoever has nothing in hand has a grey ring and never the sign of work', () => {
    assert.equal(signOf({ state: 'available', mark: 'none' }), 'free');
    assert.equal(signOf({ state: 'off', mark: 'none' }), 'none');
    assert.equal(signOf({ state: 'working', mark: 'busy' }), 'busy');
    for (const { mark } of asDrawn(FIGURES)) assert.ok(MARKS.includes(mark), mark);
    assert.deepEqual(asDrawn([figure('d9', 'Rana')]).map(({ mark, name }) => [mark, name]), [['off', undefined]], 'the engine is given no name');
});

test('nothing in hand is said of an employee who is available, and of nobody whose work is not known', () => {
    for (const [over, told] of [
        [{}, 'nothing'], [{ waiting: 3 }, 'waiting'], [{ state: 'paused', waiting: 3 }, 'waiting'], [{ state: 'paused' }, null], [{ state: 'queued' }, null], [{ state: 'meeting' }, null],
        [{ state: 'working', is_withheld: true }, 'closed'], [{ doing: { order: 1 } }, 'doing'],
    ]) assert.equal(handsOf(figure('d1', 'Layla', over)), told, JSON.stringify(over));
    for (const state of ['available', 'working', 'off', 'unknown']) assert.equal(handsOf(figure('u7', 'Karim', { state })), null, `a person who is ${state}`);
});

test('what needs somebody stands with the most pressing first, and is narrowed like everything', () => {
    assert.deepEqual(needsSomebody(FIGURES).map(({ name }) => name), ['Huda', 'Omar']);
    assert.deepEqual(among(FIGURES, { department: '2' }).map(({ name }) => name), ['Huda', 'Karim']);
    assert.deepEqual(among(FIGURES, { role: 'buyer' }).map(({ name }) => name), ['Omar']);
});

test('a name in the address is somebody, a room or nothing', () => {
    assert.equal(pickedIn(picture(), 'd2').figure.name, 'Omar');
    assert.equal(pickedIn(picture(), 'r8').room.floor, 'f2');
    assert.equal(pickedIn(picture(), 'd999'), null);
    assert.equal(floorOf(picture().layout, FIGURES[3]), 'f2');
});

test('an answer that follows changes who it names, takes away who is gone and leaves the rest', () => {
    const next = followed(picture(), after({ seq: 44, known: 'k2', figures: [figure('d2', 'Omar', { state: 'working', mark: 'busy', is_at_work: true })], gone: ['d3'], counts: { ...picture().counts, at_work: 2 } }).data);
    assert.deepEqual([next.seq, next.known, next.counts.at_work], [44, 'k2', 2]);
    assert.equal(next.figures.find(({ id }) => id === 'd2').state, 'working');
    assert.ok(!next.figures.some(({ id }) => id === 'd3') && next.figures.some(({ id }) => id === 'd1'));
});

test('the round goes to those who work and to nobody else', () => {
    assert.deepEqual(roundThrough(picture()), ['d1']);
    assert.deepEqual(roundThrough({ ...picture(), figures: FIGURES.map((one) => ({ ...one, is_at_work: false })) }), []);
});

test('the hour is that of the office, and nothing where its zone is not known', () => {
    assert.equal(hourIn('Asia/Dubai', new Date('2026-12-25T08:30:00Z')), 12.5);
    assert.equal(hourIn('Nowhere/Here'), null);
});

test('a house is lit by those who work in it: a floor nobody has a desk on stays dark', () => {
    assert.deepEqual(houses().data.map(asHouse).map(({ lit }) => lit.map((one) => Number(one.toFixed(2)))), [[0.33, 0], [0]]);
});

const box = { width: 800, height: 600 };
const size = () => ({ width: 120, height: 36 });
const apart = (plates) => plates.every((a, i) => plates.slice(i + 1).every((b) => a.x + 120 <= b.x || b.x + 120 <= a.x || a.y + 36 <= b.y || b.y + 36 <= a.y));
const inside = (plates) => plates.every(({ x, y }) => x >= 0 && y >= 0 && x + 120 <= box.width && y + 36 <= box.height);

test('the plates of the floors never cover one another or leave the picture, beside the house, over it or before it', () => {
    for (const spots of [
        [{ id: 'f1', x: 500, y: 400, seen: true }, { id: 'f2', x: 500, y: 390, seen: true }, { id: 'f3', x: 500, y: 380, seen: true }],
        [{ id: 'f1', x: 760, y: 420, seen: true }, { id: 'f2', x: 758, y: 360, seen: true }],
        [{ id: 'f1', x: 790, y: 90, seen: true }, { id: 'f2', x: 790, y: 50, seen: true }],
    ]) {
        const plates = besideTheHouse(spots, size, box);
        assert.equal(plates.length, spots.length);
        assert.ok(apart(plates) && inside(plates), JSON.stringify(plates));
        for (const { id, line } of plates) if (line) assert.deepEqual(line[0], [spots.find((one) => one.id === id).x, spots.find((one) => one.id === id).y]);
    }
    assert.deepEqual(besideTheHouse([{ id: 'f1', x: 1, y: 1, seen: false }], size, box), []);
});

test('over the rooms a plate gives way or is left out, and the first has the place', () => {
    const crowd = Array.from({ length: 9 }, (_, index) => ({ id: `r${index}`, x: 300 + index * 12, y: 300, seen: true }));
    const plates = withoutCovering(crowd, size, box);
    assert.ok(plates.length < 9 && plates[0].id === 'r0' && apart(plates) && inside(plates));
});

test('the plate of a room leaves those who sit behind it free, and stays where it went while that is free', () => {
    const last = new Map();
    const room = [{ id: 'r1', x: 400, y: 300, seen: true }];
    const free = signs([{ x: 370, y: 285, seen: true }, { x: 430, y: 290, seen: true }, { x: 400, y: 280, seen: false }]);
    assert.equal(free.length, 2);
    const covers = (plate) => free.some((one) => plate.x < one.x + one.width && one.x < plate.x + 120 && plate.y < one.y + one.height && one.y < plate.y + 36);
    assert.ok(covers(withoutCovering(room, size, box)[0]));

    const [plate] = withoutCovering(room, size, box, [], 44, { free, last });
    assert.ok(!covers(plate) && inside([plate]), JSON.stringify(plate));
    assert.deepEqual(withoutCovering(room, size, box, [], 44, { free: signs([{ x: 10, y: 10, seen: true }]), last }), [plate], 'it does not jump back');

    const crowd = Array.from({ length: 60 }, (_, index) => ({ x: 200 + (index % 12) * 36, y: 220 + Math.floor(index / 12) * 40, seen: true }));
    assert.equal(withoutCovering(room, size, box, [], 44, { free: signs(crowd) }).length, 1, 'a room keeps its name where nothing is free');
});

const meets = (a, b) => a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height && b.y < a.y + a.height;

test('everybody who is to be named is named, no name covers another or a sign, and a line leads back from one that went aside', () => {
    // Six at one group of desks, as close as they sit from afar.
    const people = [[380, 300], [402, 306], [424, 299], [386, 322], [408, 328], [430, 320]].map(([x, y], n) => ({ id: `d${n}`, x, y, seen: true }));
    const small = () => ({ width: 64, height: 24 });
    const names = namesOver([...people, { id: 'd9', x: 0, y: 0, seen: false }], small, box, [], signs(people));
    assert.deepEqual(names.map(({ id }) => id).sort(), people.map(({ id }) => id));
    names.forEach((one, n) => { for (const other of names.slice(n + 1)) assert.ok(!meets(one, other), `${one.id} on ${other.id}`); });
    for (const one of names) for (const { x, y } of people) assert.ok(!meets(one, { x: x - 11, y: y - 11, width: 22, height: 22 }), `${one.id} on a sign`);
    assert.ok(names.some(({ line }) => line !== null) && names.every(({ line, id }) => line === null || Math.abs(line[1][0] - people.find((one) => one.id === id).x) < 1));
    const [alone] = namesOver([people[0]], small, box, [], signs([people[0]]));
    assert.equal(alone.line, null, 'whoever sits alone has the name at the head');
    assert.ok(alone.y + 24 < 300 && Math.abs(alone.x + 32 - 380) < 2);
});

test('the plates of a plan stand in their own rooms and on nobody', () => {
    const rooms = [{ id: 'a', x: 20, y: 20, w: 180, h: 130 }, { id: 'b', x: 20, y: 150, w: 180, h: 130 }, { id: 'c', x: 200, y: 20, w: 200, h: 130 }];
    const faces = [[60, 40], [110, 40], [60, 160], [110, 160], [150, 160], [240, 40], [330, 40]].map(([x, y]) => ({ x, y, width: 40, height: 44 }));
    const plates = inTheirRoom(rooms, () => ({ width: 90, height: 36 }), faces, { width: 420, height: 300 });
    for (const room of rooms) {
        const at = { ...plates.get(room.id), width: 90, height: 36 };
        assert.ok(!faces.some((face) => meets(at, face)), room.id);
        assert.ok(at.x >= room.x - 1 && at.x + 90 <= room.x + room.w + 1 && at.y + 22 >= room.y && at.y + 18 <= room.y + room.h, `${room.id} is in its room`);
    }
});

test('the plate of a house stands on its own board and covers no other', () => {
    const boards = [{ id: 'o1', x: 200, y: 200, seen: true }, { id: 'o2', x: 420, y: 230, seen: true }, { id: 'o3', x: 240, y: 380, seen: true }, { id: 'o4', x: 0, y: 0, seen: false }];
    const plates = onTheirBoards(boards, () => ({ width: 190, height: 60 }), box);
    assert.deepEqual(plates.map(({ id }) => id).sort(), ['o1', 'o2', 'o3']);
    plates.forEach((one, n) => { for (const other of plates.slice(n + 1)) assert.ok(!meets(one, other)); });
    for (const plate of plates) { const { x, y } = boards.find(({ id }) => id === plate.id); assert.ok(plate.y < y && plate.y + 60 >= y - 10 && Math.abs(plate.x + 95 - x) < 140, plate.id); }
});

test('faces at neighbouring desks stand apart, the nearest to where they sit, and nobody leaves the floor', () => {
    const people = [{ id: 1, x: 3, z: 2 }, { id: 2, x: 3.6, z: 2.4 }, { id: 3, x: 4.1, z: 2 }, { id: 4, x: 12, z: 6 }];
    for (const laid of [true, false]) {
        const [lean, deep] = laid ? [-0.27, 0.53] : [0, 1];
        const out = standApart(people, () => ({ w: 1.3, h: 1.3 }), { laid, width: 20, depth: 12 });
        const drawn = out.map(({ x, z }) => [x + lean * z, deep * z]);
        drawn.forEach(([x, y], n) => { for (const [a, b] of drawn.slice(n + 1)) assert.ok(Math.abs(a - x) >= 1.295 || Math.abs(b - y) >= 1.295, String(laid)); });
        assert.deepEqual([out[3].id, Math.round(out[3].x * 100) / 100, Math.round(out[3].z * 100) / 100], [4, 12, 6], 'whoever sits alone stays');
        assert.ok(out.every(({ x, z }, n) => Math.hypot(x - people[n].x, z - people[n].z) < 3.2 && x >= 0 && z >= 0));
    }
});

test('the signs have the colours the model gives them, and the words of the page are read on every ground of it', () => {
    const css = readFileSync(new URL('../../../css/office.css', import.meta.url), 'utf8');
    const read = (from) => Object.fromEntries([...css.slice(css.indexOf(from), css.indexOf('\n}', css.indexOf(from))).matchAll(/--hq-([a-z-]+):\s*(#[0-9a-f]{6})/g)].map(([, name, value]) => [name, value]));
    const [day, evening] = [read(':root {\n    /* The Virtual Office by day'), read(":root[data-theme='dark'] {\n    /* The Virtual Office in the evening")];
    const light = (hex) => [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16) / 255).map((u) => (u <= 0.03928 ? u / 12.92 : ((u + 0.055) / 1.055) ** 2.4)).reduce((sum, one, index) => sum + one * [0.2126, 0.7152, 0.0722][index], 0);
    const ratio = (a, b) => { const [low, high] = [light(a), light(b)].sort((x, y) => x - y); return (high + 0.05) / (low + 0.05); };
    for (const tones of [day, { ...day, ...evening }]) {
        for (const ground of ['paper', 'card', 'plate', 'tint']) for (const ink of ['ink', 'muted', 'lead']) assert.ok(ratio(tones[ink], tones[ground]) >= 4.5, `${ink} on ${ground}`);
        assert.ok(ratio(tones['on-chosen'], tones.chosen) >= 4.5, 'chosen');
        for (const [ground, ink] of [['need-a', 'on-need'], ['need-b', 'on-need'], ['day-a', 'on-day'], ['day-b', 'on-day']]) assert.ok(ratio(tones[ink], tones[ground]) >= 7, `${ink} on ${ground}`);
        for (const ground of ['paper', 'card']) for (const line of ['edge', 'brass']) assert.ok(ratio(tones[line], tones[ground]) >= 3, `${line} on ${ground}`);
    }
    const worn = Object.fromEntries([...css.matchAll(/--hq-((?:cloth|accent)-[a-z]+): (#[0-9a-f]{6})/g)].map(([, name, value]) => [name, value]));
    assert.deepEqual(worn, { ...Object.fromEntries(Object.entries(CLOTHS).map(([key, value]) => [`cloth-${key}`, value])), ...Object.fromEntries(Object.entries(ACCENTS).map(([key, value]) => [`accent-${key}`, value])) }, 'what is chosen has the colour it is worn in');
    for (const name of ['busy', 'waits', 'review', 'stopped', 'failed', 'done', 'old', 'off']) assert.ok(ratio(day[`sign-${name}`], day['sign-paper']) >= 3, name);
});
