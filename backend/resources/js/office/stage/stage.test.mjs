/** What of the rooms can be reckoned without graphics. `node --test "resources/js/office/**\/*.test.mjs"` */
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import test from 'node:test';
import { FURNITURE, isFree, problemsOfLayout, readPlan, within } from '../plan.js';
import { layHouse, LAYOUTS } from '../samples.js';
import { createRig, NEAREST, onPicture, overWalls, TILT, towards, whole } from './camera.js';
import { BUILT, dressed, FULL } from './dress.js';
import { lampsOf, planOf, reckon } from './lamps.js';
import { sunAt } from './light.js';
import { createWatch, drawsByItself, firstStep, lastWish, restAfter, SIGN, signSize } from './quality.js';
import { joined } from './solid.js';
import { accentSide, gaps, HIGH, LOW, openEdges, SHELF, standing, wallBoxes, windowsOf } from './walls.js';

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
            if (w.axis === 'd') { for (const [x, z] of [[w.x1, w.z1], [w.x2, w.z2]]) assert.ok(Math.abs(Math.min(x, floor.width - x) + Math.min(z, floor.depth - z) - floor.cut) < 0.02, `${floor.id}: a window off the cut corner`); continue; }
            assert.ok(w.at === 0 || w.at === (w.axis === 'x' ? floor.depth : floor.width), `${floor.id}: a window at ${w.at}`);
            for (const p of floor.pieces.filter((o) => w.framed && o.kind.endsWith('shelf') && o.h > 1.2 && w.axis === 'x' && Math.abs(o.z - w.at) < 0.6)) assert.ok(p.x + p.w / 2 <= w.from || p.x - p.w / 2 >= w.to, `${p.id} before a window`);
        }
    }
    assert.ok(seen > 5);
    assert.deepEqual(windowsOf(floors[0], floors[0].walls[0], false), []);
});

test('the open edge of a floor is glazed all around, but for the way in', () => {
    const floor = worlds[0].floors[0];
    const front = openEdges(floor).filter((e) => e.axis === 'x' && e.z1 === floor.depth).map((e) => [e.x1, e.x2]);
    const door = floor.pieces.find((p) => p.kind === 'entrance');
    assert.ok(front.length > 0);
    assert.ok(front.every(([a, b]) => b <= door.x - 0.89 || a >= door.x + 0.89), JSON.stringify(front));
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

test('whoever stands is at least 70 pixels tall wherever there is a place, on a picture of 1600 by 900', () => {
    for (const make of Object.values(LAYOUTS)) {
        const world = readPlan(make());
        for (const floor of world.floors) {
            const look = whole(floor, 16 / 9);
            const at = (s, y) => onPicture({ x: s.x, y, z: s.z }, look, look.far, look.turn, look.tilt, 16 / 9).y * 450;
            for (const s of world.seats.values()) if (s.floor === floor.id) assert.ok(at(s, 1.75) - at(s, 0) >= 70, `${s.id}: ${(at(s, 1.75) - at(s, 0)).toFixed(1)}`);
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
    assert.ok(rig.want.far >= NEAREST && rig.want.tilt >= TILT.least);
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

test('whoever is chosen or followed is never behind the wall of a room: one looks over it, and as before once he has come out', () => {
    for (const layout of Object.values(LAYOUTS)) {
        const world = readPlan(layout());
        let behind = 0;
        for (const turn of [12, 0, -40, 90, 180]) for (const seat of world.seats.values()) {
            const floor = world.floors.find((f) => f.id === seat.floor);
            const tilt = Math.max(TILT.usual, overWalls(floor, seat, turn, SHELF));
            assert.ok(tilt <= TILT.most);
            if (tilt === TILT.usual) continue;
            behind += 1;
            // the line from his chest to the eye passes above every wall between two rooms, unless he stands right at it
            const eye = towards(turn, tilt);
            for (const w of floor.walls.filter((o) => o.kind === 'solid' && o.rooms.length > 1)) {
                const s = w.axis === 'x' ? (w.z1 - seat.z) / eye.z : (w.x1 - seat.x) / eye.x;
                const at = w.axis === 'x' ? seat.x + eye.x * s : seat.z + eye.z * s;
                const [from, to] = w.axis === 'x' ? [w.x1, w.x2] : [w.z1, w.z2];
                if (s > 0 && at > from && at < to && tilt < TILT.most) assert.ok(1 + eye.y * s >= SHELF, `${seat.id} from ${turn}`);
            }
        }
        assert.ok(behind > 0, 'there was somebody to look over a wall for');
    }
    const rig = createRig();
    rig.over({ width: 28, depth: 18 }, 1.6);
    rig.near({ x: 5, z: 5 }, 11);
    rig.over_(60); rig.jump();
    assert.equal(rig.now.tilt, 60);
    rig.over_(0); rig.jump();
    assert.equal(rig.now.tilt, TILT.usual, 'as before');
    rig.over_(60); rig.jump(); rig.turnBy(10); rig.jump();
    assert.equal(rig.now.tilt, 60, 'a hand that turns the picture does not let it drop');
    rig.over_(0); rig.jump();
    assert.equal(rig.now.tilt, TILT.usual, 'turned to a side where no wall stands before him, it is as before');
    rig.over_(60); rig.moveBy(1, 0); rig.jump();
    assert.equal(rig.now.tilt, 60, 'whoever goes away from him takes the look over as it is');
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
    const slow = createWatch('middle', (s) => told.push(s)); // where the processor paints, a picture takes seconds, and nobody waits for forty-five of them
    for (let n = 0; n < 5; n++) slow.saw(1800);
    assert.equal(slow.step(), 'middle');
    slow.saw(1800);
    assert.equal(slow.step(), 'low');
    const gl = (name) => ({ RENDERER: 1, getExtension: () => ({ UNMASKED_RENDERER_WEBGL: 2 }), getParameter: (n) => (n === 2 ? name : 'WebKit WebGL') });
    assert.equal(drawsByItself(gl('ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (Subzero)), SwiftShader driver)')), true);
    assert.equal(drawsByItself(gl('ANGLE (Apple, ANGLE Metal Renderer: Apple M2, Unspecified Version)')), false);
    assert.equal(drawsByItself(null), false);
    assert.equal(firstStep({ cores: 12, memory: 16, processor: true }), 'low');
    assert.equal(firstStep({ small: true }), 'middle');
    assert.equal(firstStep({ cores: 12, memory: 16 }), 'high');
});

test('a machine that cannot follow at the lowest step rests between two pictures of people who only breathe, and no other does', () => {
    assert.equal(restAfter('low', 16), 0);
    assert.equal(restAfter('high', 400), 0);
    assert.equal(restAfter('middle', 400), 0);
    assert.equal(restAfter('low', 100), 600);
    assert.equal(restAfter('low', 5000), 3000);
});

test('every kind of furniture has its shape, near and far, as large as the plan takes it for', () => {
    const [plain, fine] = [shapesOf('plain.glb'), shapesOf('fine.glb')];
    assert.deepEqual([...plain.keys()], [...fine.keys()]);
    const names = { desk: ['desk_walnut', 'desk_panel', 'desk_slim'], picture: ['picture_one', 'picture_two', 'picture_three'], plant_tall: ['plant_tall', 'plant_tall_two', 'plant_tall_three'] };
    for (const [kind, measure] of Object.entries(FURNITURE)) {
        if (BUILT.has(kind)) continue;
        for (const name of names[kind] ?? [kind]) for (const shapes of [plain, fine]) {
            const s = shapes.get(name);
            assert.ok(s, name);
            const green = measure.crown ? (measure.crown - measure.d) / 2 + 0.05 : 0.03; // leaves hang over, as far as the plan says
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

test('the files of the rooms stay within their weight: 2 MB before the first picture, 5 MB in all', () => {
    const sizes = readdirSync(rooms).filter((f) => /\.(glb|webp|jpg|png)$/.test(f)).map((f) => [f, statSync(new URL(f, rooms)).size]);
    const all = sizes.reduce((n, [, s]) => n + s, 0);
    assert.ok(all <= 5 * 1024 * 1024, `${all}`);
    assert.ok(all - sizes.find(([f]) => f === 'fine.glb')[1] <= 2 * 1024 * 1024);
});

test('all files of the office stay within 12 MB, and what is asked for before the first picture within 5', () => {
    const office = new URL('../../../office/', import.meta.url);
    const files = ['people', 'rooms', 'faces'].flatMap((folder) => readdirSync(new URL(`${folder}/`, office)).map((name) => ({ name: `${folder}/${name}`, size: statSync(new URL(`${folder}/${name}`, office)).size })));
    const sum = (list) => list.reduce((n, f) => n + f.size, 0);
    assert.ok(sum(files) <= 12e6, `${sum(files)}`);
    // later: the fine shapes, whoever is seen from near, the second half of the movements; a portrait belongs to the page
    const first = files.filter(({ name }) => !/^faces\/|\/fine\.glb$|\.(near\.glb|normal\.webp|more\.glb)$|\/\w\d\d\.webp$/.test(name));
    assert.ok(sum(first) <= 5e6, `${sum(first)}`);
});

test('of every point of every shape it is told once how it answers light', () => {
    for (const file of ['plain.glb', 'fine.glb']) {
        const raw = readFileSync(new URL(file, rooms));
        const head = JSON.parse(raw.subarray(20, 20 + raw.readUInt32LE(12)).toString());
        for (const m of head.meshes) for (const p of m.primitives) {
            const runs = p.extras.surf.filter((_, n) => n % 5 === 0);
            assert.equal(runs.reduce((n, one) => n + one, 0), head.accessors[p.attributes.POSITION].count, m.name);
            assert.ok(p.extras.surf.length % 5 === 0 && p.extras.surf.every((v) => Number.isInteger(v) && v >= 0), m.name);
        }
    }
});

test('no floor of the samples has a fault, and what stands in a cut corner stands nowhere', () => {
    for (const make of Object.values(LAYOUTS)) assert.deepEqual(problemsOfLayout(make()), []);
    const floor = worlds[1].floors[0];
    assert.ok(floor.cut > 0);
    assert.ok(!within(floor.outline, 0.4, 0.4) && within(floor.outline, floor.width / 2, floor.depth / 2));
    assert.ok(!isFree(floor, 0.4, floor.depth - 0.4) && isFree(floor, floor.width / 2, floor.depth - 2));
});

test('every set of a room can be laid in a house, on each floor with the meeting room at the same place', () => {
    const { sets, trades, house } = JSON.parse(readFileSync(new URL('../../../office/roomsets.json', import.meta.url)));
    const names = Object.keys(sets).filter((n) => !n.startsWith('lantern'));
    const deep = names.filter((n) => sets[n].d <= house.back + 0.3);
    const kinds = Object.keys(trades);
    for (const lantern of Object.keys(sets).filter((n) => n.startsWith('lantern'))) for (const [n, name] of deep.entries()) {
        const trade = kinds[n % kinds.length];
        const room = (id) => ({ id, label: id, set: name, trade });
        const wing = (id) => ({ ...room(id), set: sets[lantern].w + 2 * (house.way + sets[name].w) <= house.widest ? name : 'dept_4' }); // a wide room goes to the back
        const layout = layHouse({ id: 'h', lantern, floors: [1, 2].map((f) => ({ id: `f${f}`, label: 'x', back: [room(`a${f}`), room(`b${f}`)], west: wing(`c${f}`), east: wing(`d${f}`), left: { id: `e${f}`, label: 'x', set: 'executive' }, right: { id: `l${f}`, label: 'x', set: f === 1 ? 'reception' : 'lounge' } })) });
        assert.deepEqual(problemsOfLayout(layout), [], `${lantern} ${name}`);
        assert.ok(layout.floors[0].width <= house.widest, `${lantern} ${name}: ${layout.floors[0].width} m`);
        const [one, two] = layout.floors.map((f) => f.rooms.find((r) => r.kind === 'meeting'));
        assert.deepEqual([one.x, one.z, one.w, one.d], [two.x, two.z, two.w, two.d]);
    }
});

test('a floor of three rooms is laid by the same rule as one of nine', () => {
    const room = (id, set, trade = 'law') => ({ id, label: id, set, trade });
    const floor = (n, back, more = {}) => ({ id: `f${n}`, label: 'x', back: back.map((set, k) => room(`f${n}b${k}`, set)), ...more });
    const layout = layHouse({ id: 'h', lantern: 'lantern_10', floors: [
        floor(1, ['dept_2'], { right: room('r', 'reception') }),
        floor(2, ['dept_3', 'dept_2', 'dept_3'], { west: room('w', 'dept_4'), east: room('e', 'dept_4'), left: room('l', 'executive'), right: room('o', 'lounge') }),
    ] });
    assert.deepEqual(layout.floors.map((f) => f.rooms.length), [3, 8]);
    assert.deepEqual(problemsOfLayout(layout), []);
});

test('the light of a lamp falls off, ends at a wall, and burns only for whom it burns', () => {
    const floor = worlds[1].floors[0];
    const lamps = lampsOf(floor);
    assert.ok(lamps.some((l) => l.when === 'work') && lamps.some((l) => l.when === 'meeting') && lamps.some((l) => l.when === 'always' && l.halo > 0));
    for (const l of lamps) assert.ok(within(floor.outline, l.x, l.z), `${l.x} ${l.z}`);
    for (const l of lamps.filter((o) => o.when === 'work')) assert.ok(worlds[1].seats.has(l.key), l.key);
    for (const l of lamps.filter((o) => o.when === 'meeting')) assert.equal(worlds[1].rooms.get(l.key).kind, 'meeting');
    const plan = planOf(floor);
    assert.ok(plan.w >= floor.width && plan.d >= floor.depth);
    assert.ok(reckon(floor, wallBoxes(floor).windows));
});

test('at the reception the lamp and the screen burn for who sits there, and the light under its edge for the house', () => {
    for (const world of worlds.slice(0, 2)) {
        const [desk] = [...world.pieces.values()].filter((p) => p.kind === 'reception_desk');
        const near_ = world.floors.flatMap(lampsOf).filter((l) => Math.hypot(l.x - desk.x, l.z - desk.z) < 1 && l.y < 1.5);
        assert.deepEqual(near_.map((l) => [l.when, l.key, l.halo > 0]), [['always', null, false], ['work', `${desk.id}:1`, true]]);
        const here = dressed(world).filter((t) => t.x === desk.x && t.z === desk.z);
        assert.deepEqual(here.map((t) => [t.shape, t.when, t.key]), [['reception_desk', undefined, undefined], ['reception_set', 'work', `${desk.id}:1`]]);
    }
});

test('the sign over a head is as large as a head, never too small to read and from near never larger than it has to be', () => {
    assert.equal(signSize(80), 0.115, 'in the middle it has its own size');
    near(signSize(20) * 20, 6.5); // far away: 0.115 m would be 2.3 pixels
    near(signSize(700) * 700, 11); // before a face: 0.115 m would be 80 pixels
    near(signSize(1400, false, 2) * 1400, 22, 'a screen with two pixels for one of the page');
    assert.ok(signSize(700, true) > signSize(700) && signSize(700, true) * 700 < 14);
    const shader = readFileSync(new URL('./marks.js', import.meta.url), 'utf8');
    assert.ok(Object.keys(SIGN).every((key) => shader.includes(`SIGN.${key}`)), 'the shader takes the same numbers');
});

test('who asked to go out and then to a floor before the files of the house had come is on the floor', async () => {
    const wish = lastWish();
    const been = [];
    const out = async () => { const mine = wish(); await null; if (mine()) been.push('building'); };
    const to = (floor) => { wish(); been.push(floor); };
    const first = out(); to('f2'); await first;
    assert.deepEqual(been, ['f2']);
    const second = out(); const third = out(); await Promise.all([second, third]);
    assert.deepEqual(been, ['f2', 'building'], 'asked twice it goes once');
    const stage = readFileSync(new URL('./index.js', import.meta.url), 'utf8');
    assert.equal(stage.match(/\bwish\(\)/g).length, 4, 'the way out, goTo, follow and home each say it');
});

test('the sun goes from east to west and is highest at noon', () => {
    const [morning, noon, evening] = [8, 12, 17].map(sunAt);
    assert.ok(morning[0] * evening[0] < 0);
    assert.ok(noon[1] > morning[1] && noon[1] > evening[1]);
});

test('what waits is counted, not told: folders and cards by number, and more than nine as nine', () => {
    const known = shapesOf('plain.glb');
    for (const many of ['folders', 'cards']) for (let n = 1; n <= FULL; n++) assert.ok(known.has(`${many}_${n}`));
    assert.ok(!known.has(`folders_${FULL + 1}`));
    for (const t of dressed(worlds[1]).filter((o) => o.many)) assert.ok(worlds[1].pieces.has(t.of));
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

test('the door of the stage says every name once: the last of two would silently win', () => {
    const source = readFileSync(new URL('./index.js', import.meta.url), 'utf8');
    const door = source.slice(source.lastIndexOf('    return {\n'));
    const names = [...door.matchAll(/^ {8}(?:async |get )?(\w+)(?=[:(,])/gm)].map((m) => m[1]);
    assert.ok(names.includes('shown') && names.length > 15);
    assert.deepEqual(names.filter((n, i) => names.indexOf(n) !== i), []);
});
