/* What a page reads out of the picture of an office, and where the words over it stand. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { STANDINGS, among, asDrawn, asHouse, floorOf, followed, handsOf, hourIn, needsSomebody, pickedIn, roundThrough, signOf, standingsOf } from './office.js';
import { besideTheHouse, signs, withoutCovering } from './plates.js';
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
    for (const name of ['busy', 'waits', 'review', 'stopped', 'failed', 'done', 'old', 'off']) assert.ok(ratio(day[`sign-${name}`], day['sign-paper']) >= 3, name);
});
