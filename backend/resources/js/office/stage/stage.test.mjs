/** What of the rooms can be reckoned without graphics. `node --test "resources/js/office/**\/*.test.mjs"` */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import test from 'node:test';
import { FURNITURE, readPlan } from '../plan.js';
import { LAYOUTS } from '../samples.js';
import { createRig, onPicture, TILT, whole } from './camera.js';
import { BUILT, dressed } from './dress.js';
import { createWatch, firstStep } from './quality.js';
import { joined } from './solid.js';
import { accentSide, gaps, HIGH, LOW, openEdges, standing, wallBoxes, windowsOf } from './walls.js';

const worlds = Object.values(LAYOUTS).map((make) => readPlan(make()));
const floors = worlds.flatMap((w) => w.floors);
const rooms = new URL('../../../office/rooms/', import.meta.url);
const eye = (turn) => ({ x: Math.sin((turn * Math.PI) / 180), z: Math.cos((turn * Math.PI) / 180) });

function shapesOf(file) {
    const raw = readFileSync(new URL(file, rooms));
    const head = JSON.parse(raw.subarray(20, 20 + raw.readUInt32LE(12)).toString());
    return new Map(head.meshes.map((m) => {
        const all = m.primitives.map((p) => head.accessors[p.attributes.POSITION]);
        const side = (key, pick) => [0, 1, 2].map((i) => (pick(...all.map((a) => a[key][i])) / 32767) * 4);
        return [m.name, { low: side('min', Math.min), high: side('max', Math.max) }];
    }));
}

const near = (a, b, why) => assert.ok(Math.abs(a - b) < 1e-9, why ?? `${a} instead of ${b}`);
test('a wall sinks where it hides a room from the one who looks, and stands where it does not', () => {
    const north = [0, 0, 1]; // runs along x, floor only before it
    const south = [0, 1, 0];
    const between = [0, 1, 1];
    near(standing(north, eye(0)), HIGH);
    near(standing(south, eye(0)), LOW);
    near(standing(north, eye(180)), LOW);
    near(standing(south, eye(180)), HIGH);
    near(standing(between, eye(0)), LOW);
    near(standing(between, eye(180)), LOW);
    near(standing(between, eye(90)), HIGH, 'seen along its length it hides nothing');
});

test('a wall never jumps while the camera turns', () => {
    for (const wall of [[0, 1, 1], [1, 1, 0], [1, 0, 1]]) for (let turn = 0; turn < 360; turn += 0.5) {
        assert.ok(Math.abs(standing(wall, eye(turn)) - standing(wall, eye(turn + 0.5))) < 0.08, `${wall} at ${turn}`);
    }
});

test('what is left of a line keeps clear of what is taken', () => {
    assert.deepEqual(gaps(0, 10, [[2, 3], [2.5, 4], [9, 12]]), [[0, 2], [4, 9]]);
    assert.deepEqual(gaps(0, 3, [[-1, 5]]), []);
});

test('a window is in an outer wall and never behind a shelf', () => {
    let seen = 0;
    for (const floor of floors) {
        for (const w of wallBoxes(floor).windows) {
            seen++;
            assert.ok(w.at === 0 || w.at === (w.axis === 'x' ? floor.depth : floor.width), `${floor.id}: a window at ${w.at}`);
            for (const p of floor.pieces.filter((o) => o.kind === 'bookshelf' && w.axis === 'x' && Math.abs(o.z - w.at) < 0.6)) assert.ok(p.x + p.w / 2 <= w.from || p.x - p.w / 2 >= w.to, `${p.id} before a window`);
        }
    }
    assert.ok(seen > 5);
    assert.deepEqual(windowsOf(floors[0], floors[0].walls[0], false), []);
});

test('the open edge of a floor is glazed all around, but for the way in', () => {
    const floor = worlds[0].floors[0];
    const west = openEdges(floor).filter((e) => e.axis === 'z' && e.x1 === 0).map((e) => [e.z1, e.z2]);
    const door = floor.pieces.find((p) => p.kind === 'entrance');
    assert.ok(west.length > 0);
    assert.ok(west.every(([a, b]) => b <= door.z - 0.89 || a >= door.z + 0.89), JSON.stringify(west));
});

test('every door of the plan has its leaf in a wall, and every closed room a wall in its colour', () => {
    for (const floor of floors) {
        const { doors } = wallBoxes(floor);
        assert.equal(doors.length, floor.doors.length);
        assert.ok(doors.every((d) => d.kind !== 'none'));
        for (const r of floor.rooms.filter((o) => ['executive', 'board', 'meeting'].includes(o.kind))) assert.ok(accentSide(floor, r), r.id);
    }
});

test('the walls of a floor are joined into few shapes, and none of their faces is lost', () => {
    for (const floor of floors) {
        const { boxes } = wallBoxes(floor);
        const shapes = joined(boxes);
        assert.ok(shapes.size <= 4, [...shapes.keys()].join());
        const faces = boxes.reduce((n, b) => n + 6 - (b.bare?.length ?? 0), 0);
        assert.equal([...shapes.values()].reduce((n, g) => n + g.index.count / 6, 0), faces);
        for (const g of shapes.values()) assert.ok(g.attributes.position.array.every(Number.isFinite));
    }
});

test('the whole of every floor is in the first picture, on a wide screen and on a phone', () => {
    for (const floor of floors) for (const aspect of [0.55, 1, 1.78, 2.6]) {
        const look = whole(floor, aspect);
        for (const x of [0, floor.width]) for (const z of [0, floor.depth]) {
            const p = onPicture({ x, y: 0, z }, look, look.far, look.turn, look.tilt, aspect);
            assert.ok(Math.abs(p.x) <= 1 && Math.abs(p.y) <= 1, `${floor.id} at ${aspect}: ${p.x} ${p.y}`);
        }
    }
});

test('nobody loses the building, whatever is pressed', () => {
    const rig = createRig();
    rig.over(floors[0], 1.6);
    const far = rig.want.far;
    for (let n = 0; n < 200; n++) { rig.moveBy(9, -7); rig.zoomBy(0.7); rig.turnBy(31, 9); }
    assert.ok(rig.want.far <= far * 1.26);
    assert.ok(rig.want.tilt <= TILT.most);
    for (let n = 0; n < 200; n++) { rig.zoomBy(1.4); rig.moveBy(-9, 5); rig.turnBy(0, -9); }
    assert.ok(rig.want.far >= 5 && rig.want.tilt >= TILT.least);
    assert.ok(rig.want.x >= -1 && rig.want.x <= floors[0].width + 1 && rig.want.z >= -1 && rig.want.z <= floors[0].depth + 1);
    rig.home();
    assert.ok(Math.abs(rig.want.far - far) < 1e-6);
});

test('what lies under the pointer stays there while one goes nearer', () => {
    const rig = createRig();
    rig.over({ width: 60, depth: 40 }, 1.6);
    rig.zoomBy(2.2); rig.jump();
    const point = { x: rig.want.x + 2, y: 0, z: rig.want.z - 1.5 };
    const before = onPicture(point, rig.want, rig.want.far, rig.want.turn, rig.want.tilt, 1.6);
    rig.zoomBy(1.3, point);
    const after = onPicture(point, rig.want, rig.want.far, rig.want.turn, rig.want.tilt, 1.6);
    assert.ok(Math.hypot(before.x - after.x, before.y - after.y) < 0.02);
});

test('to the right is to the right as it is seen, from every side', () => {
    for (const turn of [0, 75, 160, 290]) {
        const rig = createRig();
        rig.over({ width: 60, depth: 60 }, 1.6);
        rig.zoomBy(4); rig.turnBy(turn - rig.want.turn);
        const was = { ...rig.want };
        rig.moveBy(3, 0);
        const p = onPicture({ x: rig.want.x, y: 0, z: rig.want.z }, was, was.far, was.turn, was.tilt, 1.6);
        assert.ok(p.x > 0.05 && Math.abs(p.y) < 1e-6, `${turn}: ${p.x} ${p.y}`);
    }
});

test('the camera comes to rest, and is there at once when nothing may move', () => {
    const rig = createRig();
    rig.over(floors[0], 1.6); rig.jump();
    rig.turnBy(90);
    let steps = 0;
    while (rig.step(1 / 60)) assert.ok((steps += 1) < 240, 'four seconds and still under way');
    assert.ok(steps > 20);
    assert.deepEqual({ ...rig.now }, { ...rig.want });
    rig.turnBy(90); rig.pace(0);
    rig.step(1 / 60);
    assert.equal(rig.now.turn, rig.want.turn);
});

test('the picture gets plainer when most pictures come late, and not for one that does', () => {
    const told = [];
    const watch = createWatch('high', (s) => told.push(s));
    for (let n = 0; n < 200; n++) watch.saw(n % 10 === 0 ? 300 : 16);
    assert.deepEqual(told, []);
    watch.saw(5000); // the page was away
    for (let n = 0; n < 45; n++) watch.saw(60);
    for (let n = 0; n < 45; n++) watch.saw(60);
    assert.deepEqual(told, ['middle', 'low']);
    for (let n = 0; n < 200; n++) watch.saw(90);
    for (let n = 0; n < 200; n++) watch.saw(5);
    assert.deepEqual(told, ['middle', 'low'], 'it stays where it is');
    assert.equal(firstStep({ small: true }), 'middle');
    assert.equal(firstStep({ cores: 12, memory: 16 }), 'high');
});

test('every kind of furniture has its shape, near and far, as large as the plan takes it for', () => {
    const [plain, fine] = [shapesOf('plain.glb'), shapesOf('fine.glb')];
    assert.deepEqual([...plain.keys()], [...fine.keys()]);
    const names = { desk: ['desk_oak', 'desk_walnut', 'desk_white'], bookshelf: ['bookshelf', 'bookshelf_oak'], plant_tall: ['plant_tall', 'plant_tall_two', 'plant_tall_three'] };
    for (const [kind, measure] of Object.entries(FURNITURE)) {
        if (BUILT.has(kind)) continue;
        for (const name of names[kind] ?? [kind]) for (const shapes of [plain, fine]) {
            const s = shapes.get(name);
            assert.ok(s, name);
            const green = kind.startsWith('plant') ? 0.12 : 0.03; // leaves hang over
            assert.ok(s.high[0] <= measure.w / 2 + green && s.low[0] >= -measure.w / 2 - green, `${name}: ${s.low[0]} to ${s.high[0]} wide`);
            assert.ok(s.high[2] <= measure.d / 2 + green && s.low[2] >= -measure.d / 2 - green, `${name}: ${s.low[2]} to ${s.high[2]} deep`);
            assert.ok(s.low[1] > -0.02, `${name} goes into the floor`);
        }
    }
});

test('there is a chair at every place one sits at, not every desk is the same, and all is so again tomorrow', () => {
    for (const world of worlds) {
        const things = dressed(world);
        const chairs = new Set(things.filter((t) => t.seat).map((t) => t.seat));
        for (const seat of world.seats.values()) assert.equal(chairs.has(seat.id), ['work', 'meet', 'visit'].includes(seat.kind), seat.id);
        assert.ok(new Set(things.filter((t) => t.shape.startsWith('set_')).map((t) => t.shape)).size > 1);
        assert.deepEqual(dressed(world), things);
        const known = shapesOf('plain.glb');
        for (const t of things) assert.ok(known.has(t.shape), t.shape);
    }
});

test('the files of the rooms stay within their weight: 2 MB before the first picture, 4 MB in all', () => {
    const sizes = readdirSync(rooms).filter((f) => /\.(glb|webp|jpg|png)$/.test(f)).map((f) => [f, statSync(new URL(f, rooms)).size]);
    const all = sizes.reduce((n, [, s]) => n + s, 0);
    assert.ok(all <= 4 * 1024 * 1024, `${all}`);
    assert.ok(all - sizes.find(([f]) => f === 'fine.glb')[1] <= 2 * 1024 * 1024);
});

test('the engine stands by itself: it takes in three.js and its own files, and nothing of the product', () => {
    const office = new URL('../', import.meta.url);
    const files = readdirSync(office, { recursive: true }).filter((f) => /\.js$/.test(f));
    assert.ok(files.length > 15);
    for (const file of files) {
        const text = readFileSync(new URL(file, office), 'utf8');
        for (const [, from] of text.matchAll(/^(?:import|export)\s[^;]*?from\s+'([^']+)'/gm)) {
            if (/^three(\/addons\/|$)/.test(from)) continue;
            const there = new URL(from, new URL(file, office)).pathname;
            assert.ok(there.startsWith(office.pathname) || there.includes('/resources/office/'), `${file} takes in ${from}`);
        }
        assert.doesNotMatch(text, /\b(?:axios|WebSocket|EventSource|XMLHttpRequest|eval)\b|\bfetch\(|new Function/, file);
    }
});
