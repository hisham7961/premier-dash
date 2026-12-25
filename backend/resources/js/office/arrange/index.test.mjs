/** The office arranged by hand, with a stage that draws nothing: every tool with what it gives back, the pointer, the finger, the keys, and the way back to the beginning. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { Scene } from 'three';
import { createReader, problemsOfLayout, readPlan } from '../plan.js';
import { LAYOUTS } from '../samples.js';
import { dressed } from '../stage/dress.js';
import { createArranging } from './index.js';
import { createDrawing } from './drawing.js';
import { fitted } from './people.js';

const PX = 50; // so many pixels are a metre; the stand-in looks straight down
globalThis.addEventListener ??= () => {};
globalThis.removeEventListener ??= () => {};

function open(layout, more = {}) {
    const canvas = Object.assign(new EventTarget(), { style: {}, focus() {}, setPointerCapture() {}, getBoundingClientRect: () => ({ left: 0, top: 0, right: 2000, bottom: 1500, width: 2000, height: 1500 }) });
    const log = { worlds: [], carried: new Map(), told: [], picks: [], problems: [], motion: null, spots: null };
    let on = layout.floors[0].id;
    let taps = null;
    const stage = {
        scene: new Scene(), invalidate() {}, busy() {}, outside: () => false, measure: () => PX, raises: (yes) => { log.raised = yes; },
        ray: (x, y) => ({ x: x / PX, y: 50, z: y / PX, dx: 0, dy: -1, dz: 0 }), project: (floor, x, y, z) => ({ x: x * PX, y: z * PX, seen: true, far: 50 }),
        setWorld(world) { log.worlds.push(world); }, carry(id, where) { if (where) log.carried.set(id, where); else log.carried.delete(id); }, arranges(t) { taps = t; },
        view: { floor: () => on, look: () => ({ turn: 0 }), goTo(what) { log.went = what; if (what.floor) on = what.floor; } },
    };
    const reader = createReader();
    const it = createArranging({ stage, motion: { carry(where) { log.motion = where; } }, canvas, reader, light: 'light', still: () => Boolean(more.still), settle() {}, drawing: createDrawing({ scene: stage.scene, invalidate: stage.invalidate }) }, {
        layout, onChange: (next, problems, what) => log.told.push({ next, problems, what }), onPick: (pick) => log.picks.push(pick), onProblems: (list) => log.problems.push(list), onSpots: (spots) => { log.spots = spots; }, whoSits: (id) => (id === 'a.d' ? ['sara'] : []), ...more,
    });
    const send = (type, more_) => { const e = Object.assign(new Event(type, { cancelable: true, bubbles: true }), { button: 0, isPrimary: true, pointerId: 1, pointerType: 'mouse', shiftKey: false, ctrlKey: false, metaKey: false, altKey: false }, more_); canvas.dispatchEvent(e); return e; };
    const pointer = (type, x, z, how = {}) => send(type, { clientX: x * PX, clientY: z * PX, ...how });
    const drag = (from, to, how) => { pointer('pointerdown', ...from, how); const n = 4; for (let i = 1; i <= n; i++) { pointer('pointermove', from[0] + ((to[0] - from[0]) * i) / n, from[1] + ((to[1] - from[1]) * i) / n, how); it.frame(0.016); } };
    return { it, log, canvas, send, pointer, drag, tap: (x, z, how = {}) => taps.tap({ clientX: x * PX, clientY: z * PX, pointerType: 'mouse', ...how }), key: (key, how = {}) => send('keydown', { key, code: how.code ?? key, ...how }), pass: (s) => { for (let t = 0; t < s; t += 0.05) it.frame(0.05); } };
}
const house = () => ({
    id: 'o', version: 1,
    floors: [{
        id: 'f', label: 'f', width: 12, depth: 10, cut: 0,
        rooms: [
            { id: 'a', label: 'A', kind: 'open', x: 0, z: 0, w: 6, d: 5, walls: { n: 'solid', e: 'solid', s: 'glass', w: 'glass' }, doors: [{ side: 's', at: 5, width: 1 }], pieces: [{ id: 'a.d', kind: 'desk', x: 2, z: 2 }, { id: 'a.e', kind: 'desk', x: 4.4, z: 2 }, { id: 'a.h', kind: 'picture', x: 2, z: 0.09 }] },
            { id: 'b', label: 'B', kind: 'open', x: 6, z: 0, w: 6, d: 5, walls: { n: 'solid', e: 'glass', s: 'glass', w: 'glass' }, doors: [{ side: 's', at: 1, width: 1 }], pieces: [] },
        ],
        pieces: [{ id: 'in', kind: 'entrance', x: 6, z: 9.9, turn: 180 }, { id: 'up', kind: 'lift', x: 1.2, z: 8.5, turn: 90 }],
    }, { id: 'g', label: 'g', width: 12, depth: 10, cut: 0, rooms: [], pieces: [{ id: 'up2', kind: 'lift', x: 1.2, z: 8.5, turn: 90 }] }],
});
const pieceOf = (layout, id) => { for (const f of layout.floors) for (const p of [...(f.pieces ?? []), ...f.rooms.flatMap((r) => r.pieces ?? [])]) if (p.id === id) return p; return null; };

test('the house of these tests can be built', () => assert.deepEqual(problemsOfLayout(house()), []));

test('every tool gives back a layout and what was done, and undo goes to the beginning and redo forward again', () => {
    const start = house();
    const kept = structuredClone(start);
    const { it, log } = open(start);
    const seen = [start];
    const did = (what, fn) => { const told = log.told.length; const back = fn(); assert.equal(log.told.length, told + 1, what); assert.equal(log.told.at(-1).what.what, what); assert.equal(it.layout(), log.told.at(-1).next); seen.push(it.layout()); return back; };

    const sofa = did('added', () => it.add('sofa', { tint: 'teal' }));
    assert.equal(it.find(sofa).piece.tint, 'teal');
    assert.deepEqual(it.chosen(), [sofa]);
    assert.deepEqual(it.problems(), [], 'it found a place where it may stand');
    did('moved', () => it.move('a.d', { dx: 0.3 }));
    assert.equal(it.find('a.d').piece.x, 2.3);
    did('turned', () => it.turn('a.d', 90));
    assert.equal(it.find('a.d').piece.turn, 90);
    did('exchanged', () => it.exchange('a.e', 'executive_desk'));
    assert.equal(it.find('a.e').piece.kind, 'executive_desk');
    const [copy] = did('copied', () => it.copy('a.d'));
    assert.notEqual(copy, 'a.d');
    assert.equal(it.find(copy).piece.turn, 90);
    did('removed', () => it.remove(copy));
    assert.equal(it.find(copy), null);
    did('set', () => it.set('b', { finish: 'walnut', names: { en: 'Law', ar: 'القانون' } }));
    assert.equal(it.find('b').value.finish, 'walnut');
    did('set', () => it.set('b', { w: 5.5 }));
    did('resized', () => it.wall('a', 's', 0.5));
    assert.equal(it.find('a').value.d, 5.5);
    const door = did('added', () => it.addDoor('b', { side: 's', at: 4 }));
    did('set', () => it.set(door, { width: 1.4 }));
    did('removed', () => it.remove(door));
    const set = it.asSet('a');
    const [room] = did('added', () => it.addRoom(set, { x: 6, z: 5.6 }));
    assert.equal(it.find(room).value.pieces.length, 3);
    did('moved', () => it.move(room, { dx: -0.2 }));
    did('removed', () => it.remove(room));
    const floor = did('added', () => it.addFloor({ like: 'g', names: { en: 'Two', ar: 'اثنان' } }));
    assert.deepEqual(log.went, { floor });
    did('set', () => it.set(floor, { names: { en: 'Three', ar: 'ثلاثة' } }));
    did('moved', () => it.moveFloor(floor, 1));
    did('removed', () => it.remove(floor));
    did('set', () => it.character({ stone: 'grey' }));
    did('resized', () => it.house({ width: 13 }));

    assert.deepEqual(start, kept, 'what was given in is as it was');
    assert.deepEqual(it.can(), { undo: seen.length - 1, redo: 0 });
    for (let n = seen.length - 2; n >= 0; n--) { assert.equal(it.undo(), true); assert.equal(it.layout(), seen[n], `back to ${n}`); }
    assert.equal(it.undo(), false);
    assert.equal(it.layout(), start);
    for (let n = 1; n < seen.length; n++) { it.redo(); assert.equal(it.layout(), seen[n], `forward to ${n}`); }
    assert.equal(it.redo(), false);
    it.undo();
    it.add('rug');
    assert.equal(it.can().redo, 0, 'after another step there is no old way forward');
});

test('a hundred steps are a hundred steps back', () => {
    const { it } = open(house());
    const start = it.layout();
    for (let n = 0; n < 100; n++) it.set('a.d', { x: 2 + (n % 7) / 10, z: 2.1 + (n % 5) / 10 });
    let n = 0;
    while (it.undo()) n += 1;
    assert.equal(n, 100);
    assert.equal(it.layout(), start);
});

test('with the mouse: a desk comes at once, clings to its neighbour, and is one step when it is let go', () => {
    const { it, log, pointer, drag } = open(house());
    drag([2, 2], [2.73, 2.06]);
    assert.equal(log.told.length, 0, 'nothing is told while it is in the hand');
    assert.ok(log.carried.has('a.d') && log.motion('a.d'), 'the picture and whoever sits there come along');
    pointer('pointerup', 2.73, 2.06);
    assert.equal(log.told.length, 1);
    assert.deepEqual([pieceOf(it.layout(), 'a.d').x, pieceOf(it.layout(), 'a.d').z], [2.8, 2]);
    assert.deepEqual(log.told[0].what, { what: 'moved', id: 'a.d', undo: 1, redo: 0 });
    assert.deepEqual(log.picks.at(-1).figures, ['sara']);
});

test('whoever sits at a desk that moves goes with it, by the same turn and the same way', () => {
    const { log, drag } = open(house());
    drag([2, 2], [3, 3.2], { altKey: true });
    const where = log.motion('a.d');
    const seat = readPlan(house()).seats.get('a.d:1');
    const now = where({ x: seat.x, z: seat.z, turn: seat.turn });
    const piece = where({ x: 2, z: 2, turn: 0 });
    assert.ok(Math.abs(now.x - piece.x - (seat.x - 2)) < 1e-9 && Math.abs(now.z - piece.z - (seat.z - 2)) < 1e-9);
    assert.ok(piece.x > 2.2 && piece.z > 2.3, 'on its way already');
});

test('where it cannot stand is told at once in words, and Escape puts it back', () => {
    const { it, log, key, drag, pass } = open(house());
    drag([2, 2], [4.2, 2.2], { altKey: true });
    assert.equal(log.problems.at(-1)[0].line, 'pieces a.d and a.e: one on the other');
    it.spots();
    assert.equal(log.spots.problems[0].code, 'one_on_the_other');
    assert.equal(log.spots.held, true);
    key('Escape');
    assert.equal(log.told.length, 0);
    assert.deepEqual(log.problems.at(-1), []);
    pass(1.5);
    assert.equal(log.carried.size, 0, 'it has glided back');
});

test('a finger moves the picture until it has chosen; then it moves the piece', () => {
    const { log, drag, tap, pointer, pass } = open(house());
    const finger = { pointerType: 'touch' };
    drag([2, 2], [3, 3.4], finger);
    pointer('pointerup', 3, 3.4, finger);
    assert.equal(log.told.length, 0);
    tap(2, 2, finger);
    assert.equal(log.picks.at(-1).id, 'a.d');
    drag([2, 2], [3, 3.4], finger);
    pointer('pointerdown', 6, 4, { ...finger, pointerId: 2, isPrimary: false });
    pointer('pointerup', 3, 3.4, finger);
    assert.equal(log.told.length, 0, 'a second finger lets go of it: the picture is meant');
    pass(1.5);
    drag([2, 2], [3, 3.4], finger);
    pointer('pointerup', 3, 3.4, finger);
    assert.equal(log.told.length, 1);
});

test('where the page asks before something goes, the Delete key hands over what is chosen and removes nothing itself', () => {
    const asked = [];
    const { it, log, key } = open(house(), { onRemove: (ids) => asked.push(ids) });
    it.choose('a.d');
    key('Delete');
    key('Backspace');
    assert.deepEqual([asked, log.told.length], [[['a.d'], ['a.d']], 0]);
    assert.ok(it.find('a.d'));
});

test('the keys: ten centimetres, half a metre with Shift, one step however long they are held; R turns, Delete removes, Ctrl Z brings back', () => {
    const { it, log, key, send } = open(house());
    it.choose('a.d');
    for (let n = 0; n < 5; n++) key('ArrowDown');
    key('ArrowRight', { shiftKey: true });
    assert.equal(log.told.length, 0);
    send('blur', {});
    assert.equal(log.told.length, 1);
    assert.deepEqual([it.find('a.d').piece.x, it.find('a.d').piece.z], [2.5, 2.5]);
    key('r', { code: 'KeyR' });
    assert.equal(it.find('a.d').piece.turn, 90);
    key('قاف', { code: 'KeyR', shiftKey: true });
    assert.equal(it.find('a.d').piece.turn, undefined, 'on an Arabic keyboard too');
    key('Delete');
    assert.equal(it.find('a.d'), null);
    assert.deepEqual(it.chosen(), ['a']);
    for (let n = 0; n < 4; n++) key('z', { code: 'KeyZ', ctrlKey: true });
    assert.equal(it.find('a.d').piece.x, 2);
    key('z', { code: 'KeyZ', ctrlKey: true, shiftKey: true });
    assert.equal(it.find('a.d').piece.x, 2.5);
    key('n', { code: 'KeyN' });
    assert.equal(it.chosen().length, 1);
    assert.equal(key('k', { code: 'KeyK' }).defaultPrevented, false, 'other keys are the page’s');
});

test('a room is taken by its edge and the one beside it gives way; its door goes along its wall', () => {
    const { it, log, pointer, drag } = open(house());
    it.choose('a');
    drag([6, 2.5], [6.52, 2.5]);
    pointer('pointerup', 6.52, 2.5);
    assert.deepEqual([it.find('a').value.w, it.find('b').value.x, it.find('b').value.w], [6.5, 6.5, 5.5]);
    assert.equal(log.told.at(-1).what.what, 'resized');
    drag([5, 5], [1.8, 5.2]);
    pointer('pointerup', 1.8, 5.2);
    assert.deepEqual(it.find('a/1').door, { side: 's', at: 1.8, width: 1 });
});

test('several are taken together and keep their distance', () => {
    const { it, pointer, tap, drag } = open(house());
    tap(2, 2);
    tap(4.4, 2, { shiftKey: true });
    assert.deepEqual(it.chosen(), ['a.d', 'a.e']);
    drag([2, 2], [2, 3.4]);
    pointer('pointerup', 2, 3.4);
    assert.deepEqual([it.find('a.e').piece.x, it.find('a.e').piece.z], [4.4, 3.4]);
    it.turn(undefined, 180);
    assert.equal(it.find('a.e').piece.x, -0.4);
});

test('a floor that nothing happened to is the same object for the stage, whatever was done to another', () => {
    const { it, log } = open(LAYOUTS.group());
    const first = log.worlds[0];
    it.add('plant_low');
    const last = log.worlds.at(-1);
    assert.notEqual(last.floors[0], first.floors[0]);
    for (let n = 1; n < first.floors.length; n++) assert.equal(last.floors[n], first.floors[n]);
});

test('what is drawn stands exactly where the layout has it, and so exactly where a plan of it is drawn', () => {
    const { it, log } = open(LAYOUTS.company());
    const desks = [...log.worlds[0].pieces.values()].filter((p) => p.kind === 'desk').slice(0, 3);
    for (const d of desks) it.move(d.id, { dx: 0.1, dz: -0.2 });
    it.add('armchair');
    const drawn = new Map(dressed(log.worlds.at(-1)).map((t) => [t.is, t]));
    let n = 0;
    for (const f of it.layout().floors) for (const p of [...(f.pieces ?? []), ...f.rooms.flatMap((r) => r.pieces ?? [])]) {
        if (p.kind === 'lift' || p.kind === 'entrance') continue;
        const t = drawn.get(p.id);
        assert.deepEqual([t.x, t.z, t.turn, t.floor], [p.x, p.z, p.turn ?? 0, f.id], p.id);
        n += 1;
    }
    assert.ok(n > 40);
});

test('the answer of the server holds without being a step; another draft begins anew', () => {
    const { it, log } = open(house());
    it.add('rug');
    const told = log.told.length;
    it.take(structuredClone(it.layout()));
    assert.equal(log.told.length, told);
    assert.equal(it.can().undo, 1);
    it.take(house(), { anew: true });
    assert.deepEqual(it.can(), { undo: 0, redo: 0 });
});

test('only looking: the walls stand and nothing can be taken', () => {
    const { it, log, drag, pointer, key } = open(house());
    it.look();
    assert.equal(log.raised, true);
    drag([2, 2], [3, 3]);
    pointer('pointerup', 3, 3);
    it.choose('a.d');
    key('Delete');
    assert.equal(log.told.length, 0);
    it.look(false);
    key('Delete');
    assert.equal(log.told.length, 1);
});

test('the lift, the entrance and the ground floor are not removed; the entrance stays in front', () => {
    const { it } = open(house());
    for (const id of ['up', 'in', 'f']) assert.equal(it.remove(id), false, id);
    it.move('up', { dz: -0.5 });
    assert.equal(it.find('up2').piece.z, 8);
});

test('after the end nothing listens any more', () => {
    const { it, log, drag, pointer, key } = open(house());
    it.choose('a.d');
    it.close();
    drag([2, 2], [3, 3]);
    pointer('pointerup', 3, 3);
    key('Delete');
    assert.equal(log.told.length, 0);
});

test('people while somebody arranges: at their desk wherever it stands, and without one nobody works', () => {
    const world = readPlan({ ...house(), floors: [{ ...house().floors[0], rooms: [{ ...house().floors[0].rooms[0], pieces: [house().floors[0].rooms[0].pieces[1]] }, { ...house().floors[0].rooms[1], pieces: [{ ...house().floors[0].rooms[0].pieces[0], x: 9 }] }] }, house().floors[1]] });
    const works = { id: 'x', being: 'ai', room: 'a', seat: 'a.d:1', posture: 'works_at_desk' };
    assert.deepEqual(fitted([works], world), [{ ...works, room: 'b' }]);
    assert.deepEqual(fitted([{ ...works, seat: 'gone:1' }], world), [{ ...works, seat: null, posture: 'stands_idle' }]);
    assert.deepEqual(fitted([{ ...works, seat: 'gone:1', room: 'gone' }], world)[0].room, 'a');
    const away = { ...works, seat: null, room: null, posture: 'away' };
    assert.equal(fitted([away], world)[0], away);
});
