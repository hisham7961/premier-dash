/** The light plan arranged by hand, and the sets of rooms a page offers: the same tools as in the picture, with nothing drawn. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { RIM, arrangeFlat } from './flat.js';
import { problemsOfLayout } from './plan.js';
import { ROOM_SETS, asRoomSet, trades } from './roomsets.js';

globalThis.addEventListener ??= () => {};
globalThis.removeEventListener ??= () => {};
globalThis.requestAnimationFrame ??= (then) => setTimeout(then, 0);
globalThis.cancelAnimationFrame ??= (one) => clearTimeout(one);
const PX = 50;

const house = () => ({
    id: 'o', version: 1,
    floors: [{
        id: 'f', label: 'f', width: 12, depth: 10, cut: 0,
        rooms: [{ id: 'a', label: 'A', kind: 'open', x: 0, z: 0, w: 6, d: 5, walls: { n: 'solid', e: 'solid', s: 'glass', w: 'glass' }, doors: [{ side: 's', at: 5, width: 1 }], pieces: [{ id: 'a.d', kind: 'desk', x: 2, z: 2 }] }],
        pieces: [{ id: 'in', kind: 'entrance', x: 6, z: 9.9, turn: 180 }, { id: 'up', kind: 'lift', x: 10.5, z: 0.95 }],
    }, { id: 'g', label: 'g', width: 12, depth: 10, cut: 0, rooms: [], pieces: [{ id: 'up2', kind: 'lift', x: 10.5, z: 0.95 }] }],
});

function open(layout = house()) {
    const host = Object.assign(new EventTarget(), { style: {}, focus() {}, setPointerCapture() {}, getBoundingClientRect: () => ({ left: 100, top: 40, width: (12 + 2 * RIM) * PX, height: (10 + 2 * RIM) * PX }) });
    const log = { drawn: null, told: [], picks: [], places: [], rooms: [] };
    const plan = arrangeFlat(host, {
        layout, still: () => true, whoSits: (piece) => (piece === 'a.d' ? ['d1'] : []), onDraw: (what) => { log.drawn = what; }, onPlace: (id) => log.places.push(id), onRooms: (spots) => { log.rooms = spots; },
        onChange: (next, problems, step) => log.told.push({ next, problems, step }), onPick: (taken) => log.picks.push(taken),
    });
    const point = (type, x, z) => host.dispatchEvent(Object.assign(new Event(type, { cancelable: true }), { button: 0, isPrimary: true, pointerId: 1, pointerType: 'mouse', clientX: 100 + (x + RIM) * PX, clientY: 40 + (z + RIM) * PX }));
    const key = (code, more = {}) => host.dispatchEvent(Object.assign(new Event('keydown', { cancelable: true }), { key: code, code, ctrlKey: false, metaKey: false, shiftKey: false, altKey: false, ...more }));

    return { ...plan, log, point, key };
}

test('a desk is taken on the plan with a hand and put elsewhere, with whoever sits there', () => {
    const { tools, log, point, draw, close } = open();
    draw();
    assert.equal(log.drawn.floor.id, 'f');
    point('pointerdown', 2, 2);
    for (const x of [2.4, 2.8, 3.2]) point('pointermove', x, 2.6);
    draw();
    assert.ok(log.drawn.floor.pieces.find(({ id }) => id === 'a.d').x > 2.2, 'it is drawn in the hand before it is let go');
    assert.equal(log.told.length, 0, 'and nothing is told of it yet');
    point('pointerup', 3.2, 2.6);
    assert.equal(log.told.at(-1).step.what, 'moved');
    assert.deepEqual(tools.find('a.d').figures, ['d1']);
    close();
});

test('a press on the floor of a room chooses it, the arrows go on from there, and undo leads back to the beginning', async () => {
    const start = house();
    const { tools, log, point, key, draw, close } = open(start);
    point('pointerdown', 5, 4);
    point('pointerup', 5, 4);
    assert.equal(log.picks.at(-1).id, 'a');
    draw();
    assert.ok(log.drawn.sheets.some(({ kind }) => kind === 'chosen') && log.drawn.sheets.some(({ kind }) => kind === 'bar'), 'with its edges to pull');
    key('Enter');
    assert.equal(log.picks.at(-1).id, 'a.d');
    key('KeyR');
    tools.set('a.d', { x: 0.1 });
    assert.ok(log.told.at(-1).problems.length > 0, 'and what cannot stand there is said');
    draw();
    assert.ok(log.drawn.wrong.length > 0);
    while (tools.can().undo > 0) tools.undo();
    assert.deepEqual(tools.layout(), start);
    close();
});

test('another floor is gone to by its name, by a new one, and by what is wrong on it', () => {
    const { tools, log, show, draw, close } = open();
    show('g');
    assert.deepEqual(log.places, ['g']);
    const id = tools.addFloor({ names: { en: 'New', ar: 'جديد' } });
    assert.equal(log.places.at(-1), id);
    tools.goTo('a.d');
    assert.equal(log.places.at(-1), 'f');
    draw();
    assert.deepEqual(log.rooms.map((one) => [one.id, one.x, one.y]), [['a', (3 + RIM) * PX, RIM * PX]]);
    close();
});

test('every set of rooms stands on an empty floor with nothing against it, for whatever trade', () => {
    for (const name of ROOM_SETS) for (const trade of [null, ...Object.keys(trades)]) {
        const room = asRoomSet(name, trade);
        const floor = { id: 'f', label: '', width: 24, depth: 20, cut: 0, rooms: [], pieces: [{ id: 'in', kind: 'entrance', x: 12, z: 19.9, turn: 180 }] };
        const { pieces, key, ...rest } = room;
        assert.equal(key, name);
        floor.rooms.push({ ...rest, id: 'r', label: '', x: 8, z: 6, pieces: pieces.map((piece) => ({ ...piece, id: piece.key, x: piece.x + 8, z: piece.z + 6 })) });
        assert.deepEqual(problemsOfLayout({ id: 'o', version: 1, floors: [floor] }), [], `${name} ${trade}`);
    }
});
